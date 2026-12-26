import json
import os
from pathlib import Path
import sys
import tempfile
import unittest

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
        for nightly, limit in [(False, 3), (True, 7)]:
            failed = self.backup(0, nightly)
            paths = [self.backup(i, nightly) for i in range(1, limit + 2)]
            self.run_rotation(paths[-1], [p.name for p in paths])
            self.assertTrue(paths[0].exists())
            self.run_rotation(paths[-1], apply=False)
            self.assertTrue(paths[0].exists())
            self.run_rotation(paths[-1])
            self.assertFalse(paths[0].exists())
            self.assertTrue(all(p.exists() for p in [manual, failed, *paths[1:]]))

    def test_changed_retained_copy_blocks_deletion(self):
        paths = [self.backup(i) for i in range(4)]
        self.run_rotation(paths[-1], [p.name for p in paths])
        data = paths[1] / 'runtime/database.sql'
        data.unlink()
        data.symlink_to(paths[0] / 'runtime/database.sql')
        with self.assertRaises(ValueError):
            self.run_rotation(paths[-1])
        self.assertTrue(paths[0].exists())

    def test_bad_checksum_not_registered(self):
        path = self.backup(1)
        (path / 'runtime/state.tar').write_bytes(b'broken')
        with self.assertRaises(ValueError):
            self.run_rotation(path)
        self.assertFalse((self.state / 'rotation-v1' / path.name).exists())


if __name__ == '__main__':
    unittest.main()
