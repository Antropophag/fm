import tempfile
import unittest
from pathlib import Path

from openpyxl import Workbook

from check import DESIGN, PLAN, REPLACE, SCHEMAS
from design import COLUMNS, Refusal, date
from history import prepare


class DesignTest(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.folder = Path(folder.name)
        self.files = [self.folder / (name + '.xlsx') for name in (PLAN, '08', '05', 'ТМЦ')]
        self.book(PLAN, [[1, 2034, '007', '10', 'PRIVATE', 'Март 2033 г. — 5 мая 2034 г.']])
        self.book('08', [[1, DESIGN, 'TEST', '', '10', '007', '', '01.03.2033', '05.05.2034'],
                         [2, REPLACE, 'TEST', '', '10', '007']])
        self.finance('Да', '11.05.2034')
        self.materials([''])

    def book(self, source, rows):
        name, fields = SCHEMAS[source]
        columns = list(dict.fromkeys([*fields, *COLUMNS[source]]))
        if source == '05':
            columns.append('ID рскр')
        book = Workbook()
        book.active.title = name
        book.active.append(columns)
        for row in rows:
            book.active.append(row)
        book.save(self.folder / (source + '.xlsx'))

    def finance(self, act, stamp):
        self.book('05', [[1, DESIGN, 'TEST', '', '007', '', '', '01.03.2033', '05.05.2034', act, stamp, stamp, 101],
                         [2, REPLACE, 'TEST', '', '007', '10.05.2034', '12.05.2034', '', '', 'Да', '', '', 201]])

    def materials(self, statuses, code=201):
        self.book('ТМЦ', [[i, REPLACE, 'TEST', '007', '', status, '11.05.2034 13:15:00' if status else '',
                           '', '', '10', code] for i, status in enumerate(statuses, 1)])

    def facts(self):
        result = prepare('TEST', '2034', '2034-05-15T00:00:00Z', *self.files)
        self.assertIn('tmc', result['sources'])
        return [r['facts'] for r in result['rows']]

    def test_act_without_status(self):
        design, materials = self.facts()
        self.assertEqual(design['contractStart'], '2033-03')
        self.assertEqual(design['contractEnd'], '2034-05-05')
        self.assertEqual(design['psdPlanStart'], design['plan08Start'])
        self.assertEqual(design['firstAct'], '2034-05-11')
        self.assertTrue(design['act'])
        self.assertIsNone(materials['psdStatus'])
        for key in ('psdActualStart', 'psdActualEnd', 'tzkPlanStart', 'tzkPlanEnd', 'tzkActualStart', 'tzkActualEnd'):
            self.assertIsNone(design[key])

    def test_remarks_and_repeated_requests(self):
        self.finance('Нет', '')
        self.materials(['Замечания', 'Замечания'])
        design, materials = self.facts()
        self.assertFalse(design['act'])
        self.assertIsNone(design['lastAct'])
        self.assertEqual(materials['psdStatus'], 'Замечания')
        self.assertEqual(materials['psdChanged'], '2034-05-11T13:15:00')
        self.assertIsNone(materials['tzkStatus'])
        self.assertEqual(materials['lines'], [2, 3])
        self.materials(['Замечания', 'Новый'])
        self.assertEqual(self.facts()[1], {'result': 'conflict'})
        self.materials(['Новый'], code=101)
        self.assertEqual(self.facts()[1], {'result': 'missing'})

    def test_bad_date(self):
        with self.assertRaises(Refusal):
            date('31.02.2034')
