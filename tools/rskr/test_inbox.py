import fcntl
import json
import os
import shutil
import tempfile
import unittest
from pathlib import Path
from unittest.mock import patch

from inbox import NAMES, digest, run


class InboxTest(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name).resolve()
        self.meta = {'contract': 'DEMO', 'year': '2035', 'snapshot': '2025-01-02T03:04:05Z', 'sources': {}}
        for key, name in NAMES.items():
            path = self.root / name
            path.write_bytes(b'private fixture')
            path.chmod(0o600)
            self.meta['sources'][key] = digest(path)
        self.ready = self.root / 'ready.json'
        self.ready.write_text(json.dumps(self.meta))
        self.ready.chmod(0o600)
        env = patch.dict(os.environ, FMONITOR_RSKR_CONTRACT='DEMO', FMONITOR_RSKR_YEAR='2035')
        env.start()
        self.addCleanup(env.stop)

    def test_delivery(self):
        payload = dict(self.meta, rows=[{'status': 'exact'}])
        with patch('history.prepare', return_value=payload) as prepare, patch('inbox.subprocess.run') as send:
            send.return_value.stdout = b'{"status":"invalid"}'
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            self.assertFalse((self.root / '.accepted').exists())
            send.return_value.stdout = b'{"status":"applied"}'
            self.assertEqual('applied', run(self.root, ['php']))
            self.assertEqual(payload, json.loads(send.call_args.kwargs['input']))
            self.assertEqual('unchanged', run(self.root, ['php']))
            self.assertEqual(2, send.call_count)
            self.assertEqual(2, prepare.call_count)
            self.assertNotIn('DEMO', (self.root / '.accepted').read_text())
            (self.root / '05.xlsx').write_bytes(b'partial')
            with self.assertRaises(ValueError):
                run(self.root, ['php'])

    def test_prepared_books_reach_php_contract(self):
        from test_design import DesignTest
        books = DesignTest()
        books.setUp()
        self.addCleanup(books.doCleanups)
        books.operations_book()
        self.meta.update(contract='TEST', year='2034', sources={})
        for key, source in zip(('plan','08','05','tmc'), books.files):
            target = self.root / NAMES[key]
            shutil.copyfile(source, target)
            self.meta['sources'][key] = digest(target)
        self.ready.write_text(json.dumps(self.meta))
        autoload = Path(__file__).resolve().parents[2] / 'app' / 'autoload.php'
        code = r'''
            require $argv[1];
            $input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
            $batch = FMonitor2\InstallationProcess\RskrHistoryInput::validate($input,'2035-01-01T00:00:00Z');
            if ($batch['rows'][1]['facts']['operations']['progress'] !== 45.5) exit(1);
            echo json_encode(['status'=>'applied']);
        '''
        with patch.dict(os.environ, FMONITOR_RSKR_CONTRACT='TEST', FMONITOR_RSKR_YEAR='2034'):
            self.assertEqual('applied', run(self.root, ['php', '-r', code, str(autoload)]))

    def test_invalid_scope_files_and_lock(self):
        with patch('inbox.subprocess.run') as send:
            lock = os.open(self.root, os.O_DIRECTORY | os.O_RDONLY)
            try:
                fcntl.flock(lock, fcntl.LOCK_EX)
                with self.assertRaises(BlockingIOError):
                    run(self.root, ['php'])
            finally:
                os.close(lock)
            with patch.dict(os.environ, FMONITOR_RSKR_YEAR='2036'):
                with self.assertRaises(ValueError):
                    run(self.root, ['php'])
            self.ready.chmod(0o644)
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            self.ready.chmod(0o600)
            file = self.root / 'tmc.xlsx'
            file.unlink()
            file.symlink_to(self.root / '05.xlsx')
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            self.ready.unlink()
            self.assertEqual('idle', run(self.root, ['php']))
            send.assert_not_called()
