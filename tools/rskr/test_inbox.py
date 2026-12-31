import fcntl
import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from datetime import UTC, datetime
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
        payload = dict(self.meta, rows=[{'status': 'exact'}, {'status': 'missing'}])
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


class StrictInboxTest(unittest.TestCase):
    def setUp(self):
        from check import DESIGN, PLAN, REPLACE
        from test_design import DesignTest
        books = self.books = DesignTest()
        books.setUp()
        self.addCleanup(books.doCleanups)
        books.book(PLAN, [[1, 2034, 'PRIVATE-1', '10'], [2, 2034, 'PRIVATE-2', '10'], [3, 2035, 'OTHER', '11']])
        works = [(1, DESIGN), (1, REPLACE), (2, DESIGN), (2, REPLACE)]
        books.book('08', [[i, kind, 'TEST', '', '10', f'PRIVATE-{obj}']
                          for i, (obj, kind) in enumerate(works, 1)])
        books.book('05', [[i, kind, 'TEST', '', f'PRIVATE-{obj}', '', '', '', '', '', '', '', 100 + i]
                          for i, (obj, kind) in enumerate(works, 1)],
                   ['Фактический процент выполнения', 'Статус работы (аналитический)'])
        self.materials((1, 'A'))
        self.root = books.folder.resolve() / 'inbox'
        self.root.mkdir(mode=0o700)
        self.receipt = self.root / '.accepted-strict'
        self.meta = dict(contract='TEST', year='2034', snapshot='2025-01-02T03:00:00+03:00', sources={})
        self.publish()
        self.enterContext(patch.dict(os.environ, FMONITOR_RSKR_CONTRACT='TEST', FMONITOR_RSKR_YEAR='2034',
                                     FMONITOR_RSKR_PLAN_SHA256=self.meta['sources']['plan'],
                                     FMONITOR_RSKR_EXPECTED_OBJECTS='2', FMONITOR_RSKR_MIN_TMC_MATCHED='1',
                                     FMONITOR_RSKR_MAX_AGE_SECONDS='3600'))
        self.enterContext(patch('inbox.time', return_value=1735779600))  # 2025-01-02 01:00 UTC
        self.send = self.enterContext(patch('inbox.subprocess')).run
        self.send.return_value.stdout = b'{"status":"applied"}'

    def materials(self, *entries):
        from check import REPLACE
        self.books.book('ТМЦ', [[i, REPLACE, 'TEST', f'PRIVATE-{obj}', '', status, '', '', '', '10', 100 + 2 * obj]
                                for i, (obj, status) in enumerate(entries, 1)])

    def publish(self, snapshot=None):
        if snapshot:
            self.meta['snapshot'] = snapshot
        for key, source in zip(('plan', '08', '05', 'tmc'), self.books.files):
            target = self.root / NAMES[key]
            shutil.copyfile(source, target)
            target.chmod(0o600)
            self.meta['sources'][key] = digest(target)
        ready = self.root / 'ready.json'
        ready.write_text(json.dumps(self.meta))
        ready.chmod(0o600)

    def deliver(self):
        return run(self.root, ['php'], strict=True)

    def refused(self):
        before = self.receipt.read_bytes() if self.receipt.exists() else None
        calls = self.send.call_count
        with self.assertRaises(ValueError):
            self.deliver()
        self.assertEqual(calls, self.send.call_count)
        self.assertEqual(before, self.receipt.read_bytes() if self.receipt.exists() else None)

    def test_exact_coverage_and_policy_checked_even_on_repeat(self):
        self.assertEqual('applied', self.deliver())
        self.assertEqual(4, len(json.loads(self.send.call_args.kwargs['input'])['rows']))
        receipt = self.receipt.read_text()
        self.assertNotIn('PRIVATE', receipt)
        self.assertNotIn('TEST', receipt)
        self.assertEqual(0o600, self.receipt.stat().st_mode & 0o777)
        self.assertFalse((self.root / '.accepted').exists())
        self.assertEqual('unchanged', self.deliver())
        self.publish('2025-01-02T00:15:00Z')
        self.assertEqual('unchanged', self.deliver())
        self.send.assert_called_once()
        self.publish('2025-01-02T00:00:00Z')
        for name, value in [('PLAN_SHA256', '0' * 64), ('EXPECTED_OBJECTS', '1'), ('EXPECTED_OBJECTS', '3'),
                            ('MIN_TMC_MATCHED', '2'), ('MAX_AGE_SECONDS', '3599')]:
            with self.subTest(name=name, value=value), patch.dict(os.environ, {'FMONITOR_RSKR_' + name: value}):
                self.refused()
        self.assertEqual(receipt, self.receipt.read_text())

    def test_approval_is_independent_of_manifest(self):
        for name in ('PLAN_SHA256', 'EXPECTED_OBJECTS', 'MIN_TMC_MATCHED', 'MAX_AGE_SECONDS'):
            with self.subTest(name=name), patch.dict(os.environ):
                del os.environ['FMONITOR_RSKR_' + name]
                self.refused()
        with self.books.files[0].open('ab') as stream:
            stream.write(b'changed')
        self.publish()
        self.refused()

    def test_duplicate_approved_object_and_incomplete_report(self):
        from check import DESIGN, PLAN
        original = self.books.files[0].read_bytes()
        self.books.book(PLAN, [[1, 2034, 'PRIVATE-1', '10'], [2, 2034, 'PRIVATE-1', '10']])
        self.publish()
        with patch.dict(os.environ, FMONITOR_RSKR_PLAN_SHA256=self.meta['sources']['plan']):
            self.refused()
        self.books.files[0].write_bytes(original)
        self.books.book('08', [[1, DESIGN, 'TEST', '', '10', 'PRIVATE-1']])
        self.publish()
        self.refused()

    def test_invalid_stale_and_future_snapshot(self):
        for stamp in ('2025-01-02T00:00:00', '2025-02-31T00:00:00Z', '2025-01-02T14:01:00+14:01',
                      '2025-01-02T02:59:59+03:00', '2025-01-02T04:00:01+03:00'):
            with self.subTest(stamp=stamp):
                self.publish(stamp)
                self.refused()

    def test_exact_rows_must_match_approved_pairs_and_both_kinds(self):
        from history import prepare
        payload = prepare('TEST', '2034', self.meta['snapshot'], *self.books.files, operations=True)
        rows = payload['rows']
        for change in (dict(status='missing'), dict(status='ambiguous'), dict(kind='replacement'),
                       dict(reg='PRIVATE-2'), dict(unom='99'), dict(workId=rows[-1]['workId']),
                       dict(line05=rows[-1]['line05']), dict(line08=rows[-1]['line08'])):
            with self.subTest(change=change), patch('history.prepare', return_value=dict(
                    payload, rows=[dict(rows[0], **change), *rows[1:]])):
                self.refused()
        with patch('history.prepare', return_value=dict(payload, rows=rows[:2])):
            self.refused()
        other = [dict(row, reg='OTHER') for row in rows[:2]] + rows[2:]
        with patch('history.prepare', return_value=dict(payload, rows=other)):
            self.refused()

    def test_zero_tmc_matches_need_explicit_permission(self):
        self.materials((3, 'A'))
        self.publish()
        self.refused()
        with patch.dict(os.environ, FMONITOR_RSKR_MIN_TMC_MATCHED='0'):
            self.assertEqual('applied', self.deliver())

    def test_tmc_conflict_and_loss_of_previously_matched_pair(self):
        self.materials((1, 'A'), (2, 'A'), (2, 'B'))
        self.publish()
        self.refused()
        self.materials((1, 'A'))
        self.publish()
        self.assertEqual('applied', self.deliver())
        self.materials((2, 'B'))
        self.publish('2025-01-02T00:30:00Z')
        self.refused()

    def test_snapshot_order_and_aba_even_when_redated(self):
        original = self.books.files[-1].read_bytes()
        self.assertEqual('applied', self.deliver())
        self.materials((1, 'B'))
        self.publish('2025-01-02T00:00:00Z')
        self.refused()
        self.publish('2025-01-02T00:30:00Z')
        self.assertEqual('applied', self.deliver())
        self.materials((1, 'C'))
        self.publish('2025-01-02T00:29:59Z')
        self.refused()
        self.books.files[-1].write_bytes(original)
        self.publish('2025-01-02T00:45:00Z')
        self.refused()

    def test_receipt_must_be_private_and_valid(self):
        self.assertEqual('applied', self.deliver())
        self.receipt.chmod(0o644)
        self.refused()
        self.receipt.chmod(0o600)
        self.receipt.write_text('{}')
        self.refused()

    def test_failed_or_unconfirmed_replay_does_not_replace_receipt(self):
        self.assertEqual('applied', self.deliver())
        before = self.receipt.read_bytes()
        self.materials((1, 'B'))
        self.publish('2025-01-02T00:30:00Z')
        self.send.return_value.stdout = b'{"status":"invalid"}'
        with self.assertRaises(ValueError):
            self.deliver()
        self.send.return_value.stdout = b'{"status":"replayed","batchId":1}'
        self.assertEqual('reconciliation_required', self.deliver())
        self.assertEqual(before, self.receipt.read_bytes())

    def test_strict_cli_reports_unconfirmed_replay_without_details(self):
        self.publish(datetime.now(UTC).isoformat(timespec='seconds'))
        command = [sys.executable, '-B', str(Path(__file__).with_name('inbox.py')), '--strict', str(self.root),
                   sys.executable, '-B', '-c', '''import sys
sys.stdin.buffer.read()
print('PRIVATE', file=sys.stderr)
print('{"status":"replayed","batchId":1}')''']
        result = subprocess.run(command, capture_output=True)
        self.assertEqual((65, b'reconciliation_required\n', b''), (result.returncode, result.stdout, result.stderr))
        self.assertFalse(self.receipt.exists())
