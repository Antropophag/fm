import tempfile
import unittest
from pathlib import Path

from openpyxl import Workbook

from preview import DESIGN, PLAN, REPLACE, Position, Refusal, load, preview


class PreviewTest(unittest.TestCase):
    def setUp(self):
        self.plan = [Position(7, '001', '10', '2035')]
        self.houses = [Position(14, '001', '10', contract='A', work=DESIGN)]
        self.works = [Position(22, '001', contract='A', work=DESIGN, work_id='111')]

    def result(self):
        return preview(self.plan, self.houses, self.works, 'A', '2035')

    def test_two_ids(self):
        self.houses.append(Position(15, '001', '10', contract='A', work=REPLACE))
        self.works.insert(0, Position(23, '001', contract='A', work=REPLACE, work_id='222'))
        result = self.result()
        self.assertEqual(result['работы'], {'точная': 2})
        self.assertEqual([(e['05'], e['08']) for e in result['позиции']], [(22, 14), (23, 15)])
        self.assertNotIn('111', str(result))
        self.works[0] = Position(23, '001', contract='A', work=REPLACE, work_id='111')
        self.assertEqual(self.result()['работы'], {'неоднозначная': 2})

    def test_conflict_and_repeated_number(self):
        self.houses[0] = Position(14, '001', '20', contract='A', work=DESIGN)
        self.assertEqual(self.result()['позиции'][0]['причина'], 'конфликт УНОМ')
        self.plan.append(Position(8, '001', '20', '2035'))
        self.houses.append(Position(15, '001', '10', contract='A', work=DESIGN))
        for entry in self.result()['позиции']:
            self.assertEqual(entry['статус'], 'неоднозначная')
            self.assertNotIn('05', entry)

    def test_foreign_and_missing(self):
        self.plan.append(Position(8, '002', '20', '2036'))
        self.houses.append(Position(15, '002', '20', contract='A', work=DESIGN))
        self.works = [Position(22, '001', contract='B', work=DESIGN, work_id='111'),
                      Position(23, '1', contract='A', work=DESIGN, work_id='222')]
        result = self.result()
        self.assertEqual(result['чужие строки'], {PLAN: 1, '08': 1, '05': 2})
        self.assertEqual(result['работы'], {'отсутствует': 2})
        with self.assertRaises(Refusal):
            preview(self.plan, self.houses, self.works, 'A', '2037')

    def test_workbook_line_numbers(self):
        with tempfile.TemporaryDirectory() as folder:
            path = Path(folder) / 'book.xlsx'
            book = Workbook()
            sheet = book.active
            sheet.title = 'reestr'
            sheet.append([])
            sheet.append(['ID РСКР', '№', 'Вид работы', 'Рег. номер лифта', 'Период договора',
                          'Номер договора', 'Факт. дата окончания работ', 'Факт. дата начала работ'])
            sheet.append(list(range(1, 9)))
            sheet.append([111, 1, DESIGN, '001', '', 'A'])
            book.save(path)
            self.assertEqual(load(path, '05'), [Position(4, '001', contract='A', work=DESIGN, work_id='111')])
            sheet.cell(2, 1).value = 'ID другой сущности'
            book.save(path)
            with self.assertRaises(Refusal):
                load(path, '05')


if __name__ == '__main__':
    unittest.main()
