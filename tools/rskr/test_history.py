import hashlib
import json
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

from openpyxl import Workbook

from check import DESIGN, PLAN, REPLACE, SCHEMAS
from history import Refusal, prepare


class HistoryTest(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.root = Path(folder.name)
        self.files = [self.root / (name + '.xlsx') for name in (PLAN, '08', '05')]
        self.book(PLAN, [[1, 2035, '007', '10', 'PRIVATE']])
        self.book('08', [[1, DESIGN, 'TEST', '', '10', '007'], [2, REPLACE, 'TEST', '', '10', '007']])
        self.book('05', [[1, DESIGN, 'TEST', '', '007', '', '', '101']])

    def book(self, source, rows):
        sheet, columns = SCHEMAS[source]
        book = Workbook()
        book.active.title = sheet
        book.active.append([*columns, 'ID РСКР'])
        for row in rows:
            book.active.append(row)
        book.save(self.root / (source + '.xlsx'))

    def test_transport(self):
        payload = prepare('TEST', '2035', '2025-01-02T03:00:00+03:00', *self.files)
        self.assertNotIn('PRIVATE', json.dumps(payload))
        self.assertEqual(payload['sources']['05'], hashlib.sha256(self.files[2].read_bytes()).hexdigest())
        self.assertEqual(payload['rows'][0]['workId'], '101')
        self.assertEqual(payload['rows'][1]['status'], 'missing')
        self.assertNotIn('workId', payload['rows'][1])
        self.assertCountEqual(self.files, self.root.iterdir())

    def test_private_pipe(self):
        command = [sys.executable, '-B', Path(__file__).with_name('history.py'), '--contract', 'TEST',
                   '--year', '2035', '--snapshot', '2025-01-02T00:00:00Z', *self.files]
        result = subprocess.run(command, capture_output=True, check=True)
        self.assertEqual(json.loads(result.stdout)['rows'][0]['reg'], '007')
        with (self.root / 'out').open('wb') as output:
            self.assertNotEqual(subprocess.run(command, stdout=output, stderr=subprocess.PIPE).returncode, 0)
        self.assertEqual((self.root / 'out').stat().st_size, 0)

    def test_rejected_file(self):
        self.book('05', [])
        with self.assertRaises(Refusal):
            prepare('TEST', '2035', '2025-01-01T00:00:00Z', *self.files)
