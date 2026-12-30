import json
import os
from pathlib import Path
import subprocess
import sys
import tempfile
import unittest
from unittest.mock import patch

sys.path.insert(0, str(Path(__file__).resolve().parents[2] / 'deploy/production'))
import rotate


class Rotation(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.addCleanup(os.umask, os.umask(0o077))
        self.root = Path(tmp.name).resolve()
        self.state = self.root / 'state'
        self.state.mkdir()

    def backup(self, i, nightly=False):
        source = 'a' * 40
        name = f'nightly-17000000{i:02}-1' if nightly else f'update-{source}-20261201T1200{i:02}Z-1'
        path = self.root / name
        (path / 'runtime').mkdir(parents=True)
        config, private, manifest, db, state = [path / f for f in rotate.FILES]
        for f in (config, db, state):
            f.write_bytes(b'content')
        manifest.write_text(json.dumps(dict(formatVersion='fmonitor-runtime-backup-v1', sourceCommit=source,
            database=dict(sha256=rotate.digest(db)), state=dict(sha256=rotate.digest(state)))))
        private.write_text(json.dumps(dict(formatVersion='fmonitor-production-private-v1', sourceProject='test',
            runtimeManifestSha256=rotate.digest(manifest), configSha256=rotate.digest(config))))
        return path

    def run_rotation(self, path, history=(), apply=True):
        rotate.rotate(self.root, self.state, 'test', path.name, apply, history)

    def test_separate_limits_and_unknown_history(self):
        manual = self.root / 'backup-manual'
        manual.mkdir()
        for nightly, limit in [(False, 1), (True, 1)]:
            records = self.state / 'rotation-v1'
            records.mkdir(exist_ok=True)
            (records / ('nightly.keep-3.preview' if nightly else 'update.keep-2.preview')).touch()
            failed = self.backup(0, nightly)
            paths = [self.backup(i, nightly) for i in range(1, limit + 2)]
            self.run_rotation(paths[-1], [p.name for p in paths])
            self.assertTrue(paths[0].exists())
            self.run_rotation(paths[-1], apply=False)
            self.assertTrue(paths[0].exists())
            self.run_rotation(paths[-1])
            self.assertFalse(paths[0].exists())
            self.assertTrue(all(p.exists() for p in [manual, failed, *paths[1:]]))

    def test_missing_expired_copy_archived_only_after_verified_replacement(self):
        for nightly in (False, True):
            old, current = [self.backup(i, nightly) for i in range(2)]
            records = self.state / 'rotation-v1'
            self.run_rotation(old, apply=False)
            original = (records / old.name).read_bytes()
            old.rename(self.state / old.name)
            self.run_rotation(current, apply=False)
            self.assertTrue((records / old.name).exists())
            with patch('sys.stderr') as err:
                self.run_rotation(current)
                self.assertIn('WARNING', str(err.write.call_args_list))
            self.assertEqual(original, (records / 'missing' / old.name).read_bytes())
            self.assertTrue(current.exists())
            current.rename(self.state / current.name)
            with self.assertRaises(ValueError):
                self.run_rotation(current)
            self.assertTrue((records / current.name).exists())

    def test_nightly_warning_does_not_change_other_category(self):
        nightly = self.backup(1, True)
        self.run_rotation(nightly)
        update = self.backup(2)
        with patch('sys.stderr') as err:
            self.run_rotation(update)
            self.assertNotIn('latest registered nightly', str(err.write.call_args_list))
        nightly.rename(self.state / 'gone')
        with patch('sys.stderr') as err:
            self.run_rotation(update)
            self.assertIn('latest registered nightly', str(err.write.call_args_list))
        self.assertTrue((self.state / 'rotation-v1' / nightly.name).exists())

    def test_corrupt_new_backup_cannot_archive_missing_receipt(self):
        old, current = self.backup(1), self.backup(2)
        self.run_rotation(old, apply=False)
        old.rename(self.state / 'gone')
        (current / 'runtime/database.sql').write_bytes(b'broken')
        with self.assertRaisesRegex(rotate.RotationError, 'verify-database'):
            self.run_rotation(current)
        self.assertTrue((self.state / 'rotation-v1' / old.name).exists())

    def test_missing_newer_receipt_blocks_older_candidate(self):
        old, newer = self.backup(1), self.backup(2)
        self.run_rotation(newer, [old.name], apply=False)
        newer.rename(self.state / 'gone')
        with self.assertRaises(ValueError):
            self.run_rotation(old)
        self.assertTrue(old.exists())

    def test_missing_registered_copy_during_rotation_stops_rotation(self):
        for kind, limit in rotate.LIMITS.items():
            paths = [self.backup(i, kind == 'nightly') for i in range(limit + 2)]
            current, old = paths[-1], paths[1]
            self.run_rotation(current, [p.name for p in paths], apply=False)
            for stage, apply, occurrence in [('inventory', False, 1), ('inventory', True, 1),
                                             ('compress', True, 2), ('apply', True, 4)]:
                with self.subTest(kind=kind, stage=stage, apply=apply):
                    hidden = self.state / 'moved'
                    calls = 0
                    original = rotate.inspect

                    def disappear(path, *args, **kwargs):
                        nonlocal calls
                        if path == old:
                            calls += 1
                            if calls == occurrence:
                                old.rename(hidden)
                        return original(path, *args, **kwargs)

                    try:
                        with patch.object(rotate, 'inspect', disappear), self.assertRaises(ValueError) as error:
                            self.run_rotation(current, apply=apply)
                        self.assertIn(f'{stage} {kind} {old.name}', str(error.exception))
                        self.assertNotIn(str(self.root), str(error.exception))
                        self.assertTrue(paths[0].exists())
                        self.assertTrue((self.state / 'rotation-v1' / old.name).exists())
                    finally:
                        if hidden.exists():
                            hidden.rename(old)

    def test_changed_retained_copy_blocks_deletion(self):
        paths = [self.backup(i) for i in range(4)]
        self.run_rotation(paths[-1], [p.name for p in paths])
        data = paths[-1] / 'runtime/database.sql'
        data.unlink()
        data.symlink_to(paths[0] / 'runtime/database.sql')
        with self.assertRaises(ValueError):
            self.run_rotation(paths[-1])
        self.assertTrue(paths[0].exists())

    def test_read_only_retry_and_missing_current_cli(self):
        paths = [self.backup(i) for i in range(5)]
        current = paths[-1]
        self.run_rotation(current, [p.name for p in paths[1:]], apply=False)
        records = self.state / 'rotation-v1'
        before = {p.name: p.stat().st_mtime_ns for p in records.iterdir()}
        history = self.state / 'private-history'
        history.write_text(paths[0].name)

        def retry():
            return subprocess.run([sys.executable, rotate.__file__, self.root, self.state,
                                   'test', current.name, '--check-only'], text=True, capture_output=True,
                                  env=dict(os.environ, FM2_BACKUP_ROTATION='apply',
                                           FM2_BACKUP_SUCCESS_FILE=str(history)))

        result = retry()
        self.assertEqual(0, result.returncode, result.stderr)
        self.assertIn('Would remove: ' + paths[1].name, result.stdout)
        self.assertTrue(all(p.exists() for p in paths))
        self.assertEqual(before, {p.name: p.stat().st_mtime_ns for p in records.iterdir()})
        current.rename(self.state / 'missing')
        result = retry()
        self.assertNotEqual(0, result.returncode)
        self.assertEqual(f'Rotation stopped: receipt update {current.name}\n', result.stderr)
        self.assertNotIn(str(self.root), result.stdout)

    def test_interrupted_removal_keeps_receipt_and_blocks_retry(self):
        paths = [self.backup(i) for i in range(4)]
        self.run_rotation(paths[-1], [p.name for p in paths], apply=False)
        with patch.object(Path, 'rmdir', side_effect=OSError('private-path')):
            with self.assertRaisesRegex(ValueError, 'apply update ' + paths[2].name):
                self.run_rotation(paths[-1])
        self.assertTrue((self.state / 'rotation-v1' / paths[2].name).exists())
        with self.assertRaisesRegex(ValueError, 'inventory update ' + paths[2].name):
            self.run_rotation(paths[-1])
        self.assertTrue(paths[0].exists())

    def test_reconcile_archives_only_expired_receipts_and_previews(self):
        paths = [self.backup(i) for i in range(5)]
        self.run_rotation(paths[-1], [p.name for p in paths], apply=False)
        records = self.state / 'rotation-v1'
        original = (records / paths[0].name).read_bytes()
        paths[0].rename(self.state / 'gone')
        paths[-1].rename(self.state / 'recent')
        with self.assertRaises(ValueError):
            rotate.reconcile_updates(self.root, self.state, 'test')
        self.assertTrue((records / paths[0].name).exists())
        (self.state / 'recent').rename(paths[-1])
        rotate.reconcile_updates(self.root, self.state, 'test')
        self.assertEqual(original, (records / 'missing' / paths[0].name).read_bytes())
        self.assertTrue(all(p.exists() for p in paths[1:]))
        self.run_rotation(paths[-1])
        self.assertEqual([p.exists() for p in paths[1:]], [False, False, False, True])

    def test_reconcile_rejects_tampering_and_missing_retained_copy(self):
        paths = [self.backup(i) for i in range(4)]
        self.run_rotation(paths[-1], [p.name for p in paths], apply=False)
        paths[0].rename(self.state / 'gone')
        paths[-1].rename(self.state / 'recent')
        with self.assertRaisesRegex(rotate.RotationError, 'missing-retained update ' + paths[-1].name):
            rotate.reconcile_updates(self.root, self.state, 'test')
        (self.state / 'recent').rename(paths[-1])
        (paths[-1] / 'runtime/state.tar').write_bytes(b'changed')
        with self.assertRaisesRegex(rotate.RotationError, 'verify-state update ' + paths[-1].name):
            rotate.reconcile_updates(self.root, self.state, 'test')
        self.assertTrue((self.state / 'rotation-v1' / paths[0].name).exists())

    def test_reconcile_does_not_replace_archive_or_accept_dangling_link(self):
        paths = [self.backup(i) for i in range(3)]
        self.run_rotation(paths[-1], [p.name for p in paths], apply=False)
        records = self.state / 'rotation-v1'
        paths[0].rename(self.state / 'gone')
        paths[0].symlink_to(self.state / 'missing')
        with self.assertRaises(ValueError):
            rotate.reconcile_updates(self.root, self.state, 'test')
        paths[0].unlink()
        (records / 'missing').mkdir()
        conflict = records / 'missing' / paths[0].name
        conflict.write_text('original')
        with self.assertRaises(ValueError):
            rotate.reconcile_updates(self.root, self.state, 'test')
        self.assertEqual('original', conflict.read_text())
        self.assertTrue((records / paths[0].name).exists())

    def test_compressed_history_round_trip_and_separate_limits(self):
        for nightly, limit in [(False, 1), (True, 2)]:
            paths = [self.backup(i, nightly) for i in range(5)]
            self.run_rotation(paths[1], [paths[0].name])
            self.assertFalse((self.root / 'compressed').exists() and
                             (self.root / 'compressed' / (paths[0].name + '.zip')).exists())
            for path in paths[2:]:
                self.run_rotation(path)
            archives = sorted((self.root / 'compressed').glob(paths[0].name.split('-')[0] + '-*.zip'))
            self.assertEqual([a.stem for a in archives], [p.name for p in paths[-1-limit:-1]])
            self.assertTrue(paths[-1].exists())
            for archive in archives:
                target = self.state / archive.stem
                rotate.unpack(archive, target, 'test')
                rotate.inspect(target, 'test', verify=True)
                self.assertEqual((target / 'runtime/database.sql').read_bytes(), b'content')
                with self.assertRaises(ValueError):
                    rotate.unpack(archive, target, 'test')

    def test_failed_compression_preserves_both_originals(self):
        old, current = self.backup(1), self.backup(2)
        self.run_rotation(old, apply=False)
        with patch.object(rotate, 'verify_zip', side_effect=ValueError('bad archive')):
            with self.assertRaises(rotate.RotationError):
                self.run_rotation(current)
        for path in (old, current):
            rotate.inspect(path, 'test', verify=True)
            self.assertTrue((self.state / 'rotation-v1' / path.name).exists())
        self.assertFalse(list((self.root / 'compressed').glob('*.zip')))

    def test_missing_compressed_history_does_not_block_next_backup(self):
        first, second, current = [self.backup(i) for i in range(3)]
        self.run_rotation(first)
        self.run_rotation(second)
        folder = self.root / 'compressed'
        (folder / (first.name + '.zip')).unlink()
        manual = folder / 'manual.zip'
        manual.write_bytes(b'protected')
        self.run_rotation(current)
        self.assertTrue((folder / (second.name + '.zip')).exists())
        self.assertEqual(manual.read_bytes(), b'protected')
        self.assertTrue((self.state / 'rotation-v1/compressed/missing' / first.name).exists())

    def test_changed_zip_blocks_pruning_and_cannot_be_unpacked(self):
        first, second, current = [self.backup(i) for i in range(3)]
        self.run_rotation(first)
        self.run_rotation(second)
        archive = self.root / 'compressed' / (first.name + '.zip')
        archive.write_bytes(b'broken')
        with self.assertRaisesRegex(rotate.RotationError, 'compressed update'):
            self.run_rotation(current)
        self.assertTrue(second.exists() and current.exists())
        result = subprocess.run([sys.executable, rotate.__file__, '--unpack', archive, self.state,
                                 'test'], text=True, capture_output=True)
        self.assertNotEqual(result.returncode, 0)
        self.assertNotIn(str(self.root), result.stderr)
        self.assertFalse((self.state / first.name).exists())

    def test_bad_checksum_not_registered(self):
        path = self.backup(1)
        (path / 'runtime/state.tar').write_bytes(b'broken')
        with self.assertRaises(ValueError):
            self.run_rotation(path)
        self.assertFalse((self.state / 'rotation-v1' / path.name).exists())


if __name__ == '__main__':
    unittest.main()
