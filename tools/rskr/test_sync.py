import fcntl
import json
import os
import subprocess
import sys
import tempfile
import unittest
from datetime import datetime, timedelta, timezone
from pathlib import Path
from unittest.mock import patch

from openpyxl import Workbook

from check import DESIGN, PLAN, REPLACE, SCHEMAS
from collect import KEYS, collect, save
from design import COLUMNS
from inbox import digest
from preview import Refusal
from sync import run


def reply(code=0, **body):
    return subprocess.CompletedProcess([], code, json.dumps(body).encode())


def card(i, reg=None):
    return dict(objectId=50000+i, reg=reg or f'PRIVATE-{i}', unom='10')


class SyncTest(unittest.TestCase):
    def setUp(self):
        tmp = tempfile.TemporaryDirectory()
        self.addCleanup(tmp.cleanup)
        self.root = Path(tmp.name).resolve()
        self.plan = self.root / 'plan.xlsx'
        self.enterContext(patch.dict(os.environ, FMONITOR_RSKR_CONTRACT='TEST', FMONITOR_RSKR_YEAR='2035',
                                     FMONITOR_RSKR_MAX_AGE_SECONDS='3600'))
        self.start = datetime.now(timezone.utc) - timedelta(minutes=5)
        self.config = dict(period='Договор 2034', contractor={k: 'Example' for k in KEYS},
                           minimum={k: 1 for k in KEYS})
        save(self.root / 'parameters.json', self.config)
        for i, key in enumerate(KEYS):
            save(self.root / (key + '.job'), dict(taskId='test', time=(self.start + timedelta(minutes=i)).isoformat()))
        self.reports = {key: [] for key in KEYS}
        self.cards = [card(1), card(2)]
        self.add(1)
        self.add(2)
        self.reports['tmc'].append([REPLACE, 'TEST', 'PRIVATE-1', '', 'A', '', '', '', '10', 12])

    def add(self, i):
        for n, kind in enumerate((DESIGN, REPLACE), 1):
            self.reports['08'].append([kind, 'TEST', '', '10', f'PRIVATE-{i}', '', '01.03.2034'])
            self.reports['05'].append([kind, 'TEST', '', f'PRIVATE-{i}', '', '', '', '', '', '', '',
                                       i*10+n, '42', 'Работы'])

    def book(self, key, rows):
        kind = KEYS.get(key, PLAN)
        name, fields = SCHEMAS[kind]
        book = Workbook()
        sheet = book.active
        sheet.title = name
        for row in [['Подрядчик:', 'Example'], ['Периоды договоров:', self.config['period']],
                    ['Виды работ:', 'Выбраны все']]:
            sheet.append(row)
        columns = list(dict.fromkeys([*fields, *COLUMNS[kind]]))
        if key == '05':
            columns.extend(['ID рскр', 'Фактический процент выполнения', 'Статус работы (аналитический)'])
        sheet.append(columns)
        for i, row in enumerate(rows, 1):
            sheet.append([i, *row])
        path = self.root / (key + '.xlsx')
        book.save(path)
        path.chmod(0o600)

    def collect(self):
        for key in KEYS:
            self.book(key, self.reports[key])
        with patch('collect.subprocess.run'):
            self.assertEqual('collected', collect(self.root))

    def keys(self, **overrides):
        return reply(**(dict(status='ok', contract='TEST', year='2035', rows=self.cards) | overrides))

    def deliver(self, count, plan=None, status='applied', invalid=0):
        with patch('sync.subprocess.run', side_effect=[self.keys(review=invalid),
                                                     reply(status=status, bindings={'auto': count})]) as call:
            result = run(self.root, ['php', 'import'], plan)
        keys, sync = call.call_args_list
        self.assertEqual(keys.args[0], ['php', 'import', '--keys'])
        self.assertEqual(keys.kwargs['stdin'], subprocess.DEVNULL)
        self.assertEqual(sync.args[0], ['php', 'import', '--sync'])
        return result, json.loads(sync.kwargs['input'])

    def test_repeat_fingerprint_and_optional_plan(self):
        self.collect()
        result, batch = self.deliver(2)
        self.assertEqual((result['status'], result['auto'], result['matched']), ('applied', 2, 2))
        self.assertEqual(batch['snapshot'], self.start.isoformat(timespec='seconds'))
        self.assertEqual(batch['format'], 'rskr-plan-08-05-tmc/v3')
        self.assertEqual(set(batch['sources']), {*KEYS, 'plan'})
        for key in KEYS:
            self.assertEqual(batch['sources'][key], digest(self.root / (key + '.xlsx')))
        self.assertEqual([r['workId'] for r in batch['rows']], ['11','12','21','22'])
        self.assertIsNone(batch['rows'][0]['facts']['contractStart'])
        self.assertEqual(batch['rows'][0]['facts']['plan08Start'], '2034-03-01')
        self.assertEqual(batch['rows'][3]['facts']['result'], 'missing')
        self.cards.reverse()
        again, repeated = self.deliver(2, status='replayed')
        self.assertEqual(again['status'], 'replayed')
        self.assertEqual(batch, repeated)
        self.book('plan', [[2034, 'PRIVATE-2', '10', '', 'invalid'],
                           [2035, 'PRIVATE-1', '10', '', 'Март 2034 г. — 5 мая 2034 г.']])
        _, planned = self.deliver(2, self.plan)
        self.assertEqual(planned['rows'][0]['facts']['contractStart'], '2034-03')
        self.assertIsNone(planned['rows'][2]['facts']['contractEnd'])
        self.assertNotEqual(batch['sources']['plan'], planned['sources']['plan'])
        self.cards.pop()
        _, subset = self.deliver(1, self.plan)
        self.assertNotEqual(subset['sources']['plan'], planned['sources']['plan'])

    def test_only_complete_unambiguous_pairs_and_private_review(self):
        for i in range(3, 10):
            self.add(i)
            self.cards.append(card(i))
        self.cards.extend([card(10), card(11, 'PRIVATE-2')])
        self.reports['08'][4][3] = '99'
        self.reports['05'][7][3] = 'foreign'
        self.reports['08'][8][4] = 'PRIVATE-6'
        self.reports['tmc'].extend([[REPLACE, 'TEST', 'PRIVATE-7', '', status, '', '', '', '10', 72]
                                    for status in ('A', 'B')])
        self.reports['tmc'].append([REPLACE, 'TEST', 'PRIVATE-8', '', 'A', '', '', '', '10', 81])
        self.book('plan', [[2035, 'PRIVATE-9', '99']])
        self.collect()
        result, batch = self.deliver(1, self.plan, invalid=3)
        self.assertEqual(result['status'], 'review')
        self.assertEqual(result['delivery'], 'applied')
        self.assertEqual([r['workId'] for r in batch['rows']], ['11','12'])
        path = self.root / result['file']
        self.assertEqual(path.stat().st_mode & 0o777, 0o600)
        reasons = {'duplicate_fm':[50002,50011], 'unom_conflict':[50003], 'missing_05':[50004],
                   'missing_08':[50005,50010], 'ambiguous':[50006], 'tmc_conflict':[50007,50008],
                   'plan_conflict':[50009]}
        self.assertEqual(json.loads(path.read_bytes()), reasons)
        self.assertEqual(result['review'], {k:len(v) for k,v in reasons.items()} | {'invalid':3})
        self.assertNotIn('PRIVATE', str(result))
        os.environ['FMONITOR_RSKR_YEAR'] = '2036'
        with patch('sync.subprocess.run', return_value=self.keys(year='2036', rows=[])) as call:
            other = run(self.root, ['php'])
            self.assertEqual(call.call_count, 1)
            self.assertNotEqual(result['file'], other['file'])
            self.assertEqual(json.loads(path.read_bytes()), reasons)

    def test_empty_keys_no_matches_wrong_scope_and_invalid_transport(self):
        self.collect()
        for rows in ([], [card(3)]):
            with patch('sync.subprocess.run', return_value=self.keys(rows=rows)) as call:
                result = run(self.root, ['php'])
                self.assertEqual(call.call_count, 1)
                self.assertEqual(result['status'], 'review')
                self.assertIsNone(result['delivery'])
        for bad in (self.keys(contract='OTHER'), self.keys(rows=[card(1),card(1)]), self.keys(review=-1),
                    self.keys(rows=[dict(card(1), unom=10)]), reply(1, status='forbidden')):
            with patch('sync.subprocess.run', return_value=bad) as call:
                with self.assertRaises(ValueError):
                    run(self.root, ['php'])
                self.assertEqual(call.call_count, 1)
        for bad in (reply(1, status='review'), reply(status='replayed', bindings={'existing':1, 'stale':1})):
            with patch('sync.subprocess.run', side_effect=[self.keys(), bad]):
                self.assertEqual(run(self.root, ['php'])['status'], 'review')
        for bad in (reply(1, status='applied'), reply(status='applied', bindings={'auto':1}),
                    reply(status='ok'), reply(status='applied', bindings={'auto':True})):
            with patch('sync.subprocess.run', side_effect=[self.keys(), bad]):
                with self.assertRaises(ValueError):
                    run(self.root, ['php'])

    def test_repeated_tmc_rows_and_duplicate_plan_do_not_invent_dates(self):
        self.reports['tmc'] *= 2
        self.book('plan', [[2035, 'PRIVATE-2', '10'], [2035, 'PRIVATE-2', '10']])
        self.collect()
        result, batch = self.deliver(1, self.plan)
        self.assertEqual(result['review'], {'plan_conflict': 1})
        self.assertIsNone(batch['rows'][0]['facts']['contractStart'])
        self.assertEqual(batch['rows'][1]['facts']['lines'], [5, 6])

    def test_corrupt_facts_in_second_pair_block_entire_delivery(self):
        self.reports['05'][3][-2] = 'not a percentage'
        self.collect()
        with patch('sync.subprocess.run', return_value=self.keys()) as call:
            with self.assertRaises(Refusal):
                run(self.root, ['php'])
            self.assertEqual([c.args[0][-1] for c in call.call_args_list], ['--keys'])

    def test_busy_expired_incomplete_or_corrupt_never_sync(self):
        self.collect()
        with patch('sync.subprocess.run', return_value=self.keys()) as call:
            lock = os.open(self.root, os.O_RDONLY | os.O_DIRECTORY)
            try:
                fcntl.flock(lock, fcntl.LOCK_EX)
                with self.assertRaises(BlockingIOError):
                    run(self.root, ['php'])
            finally:
                os.close(lock)
            call.assert_not_called()
            with patch.dict(os.environ, FMONITOR_RSKR_MAX_AGE_SECONDS='1'):
                with self.assertRaises(ValueError):
                    run(self.root, ['php'])
            for name in ('complete.json', 'parameters.json', '.parameters', '05.job', 'tmc.xlsx'):
                path = self.root / name
                path.chmod(0o644)
                with self.assertRaises(ValueError):
                    run(self.root, ['php'])
                path.chmod(0o600)
            partial = self.root / '05.xlsx.new'
            partial.touch()
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            partial.unlink()
            save(self.root / 'parameters.json', self.config | {'period': 'Договор 2035'})
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            save(self.root / 'parameters.json', self.config)
            self.book('plan', [[2035, 'PRIVATE-1', '10']])
            self.plan.chmod(0o644)
            with self.assertRaises(ValueError):
                run(self.root, ['php'], self.plan)
            self.reports['08'].pop()
            self.book('08', self.reports['08'])
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            receipt = self.root / 'complete.json'
            meta = json.loads(receipt.read_bytes())
            meta['sources']['08'] = digest(self.root / '08.xlsx')
            save(receipt, meta)
            with self.assertRaises(ValueError):
                run(self.root, ['php'])
            receipt.unlink()
            with self.assertRaises(FileNotFoundError):
                run(self.root, ['php'])
            self.assertTrue(all(c.args[0][-1] == '--keys' for c in call.call_args_list))

    def test_cli_php_contract_review_exit_and_redaction(self):
        self.collect()
        autoload = Path(__file__).resolve().parents[2] / 'app' / 'autoload.php'
        code = r'''
            require $argv[1];
            fwrite(STDERR, 'PRIVATE-1');
            if ($argv[2] === '--keys' && stream_get_contents(STDIN) === '') {
                echo json_encode(['status'=>'ok','contract'=>'TEST','year'=>'2035','rows'=>[
                    ['objectId'=>50001,'reg'=>'PRIVATE-1','unom'=>'10'],
                    ['objectId'=>50003,'reg'=>'PRIVATE-3','unom'=>'10']]]);
                exit(0);
            }
            if ($argv[2] !== '--sync') exit(1);
            $input = json_decode(stream_get_contents(STDIN), true, 16, JSON_THROW_ON_ERROR);
            $batch = FMonitor2\InstallationProcess\RskrHistoryInput::validate($input,gmdate('Y-m-d\TH:i:s\Z'));
            if (count($batch['rows']) !== 2 || $batch['rows'][1]['facts']['operations']['progress'] !== 42.0) exit(1);
            echo json_encode(['status'=>'applied','bindings'=>['auto'=>1]]);
        '''
        command = [sys.executable, '-B', Path(__file__).with_name('sync.py'), self.root, 'php', '-r', code, '--', autoload]
        result = subprocess.run(command, input=b'not for keys', capture_output=True)
        self.assertEqual(result.returncode, 65, result.stderr)
        self.assertEqual(json.loads(result.stdout)['auto'], 1)
        self.assertNotIn(b'PRIVATE', result.stdout + result.stderr)
        self.assertNotIn(b'50003', result.stdout + result.stderr)
        (self.root / '05.xlsx').write_bytes(b'partial')
        result = subprocess.run(command, capture_output=True)
        self.assertEqual((result.returncode, result.stdout, result.stderr), (1, b'', b'RSKR_SYNC_FAILED\n'))
