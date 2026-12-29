import tempfile
import unittest
from pathlib import Path

from openpyxl import Workbook

from check import check, DESIGN, REPLACE


class Preflight(unittest.TestCase):
    def setUp(self):
        folder = tempfile.TemporaryDirectory()
        self.addCleanup(folder.cleanup)
        self.path = Path(folder.name) / 'anonymous.xlsx'

    def run_book(self, name, rows):
        book = Workbook()
        book.active.title = name
        for row in rows:
            book.active.append(row)
        book.save(self.path)
        before = self.path.read_bytes()
        result = check(self.path)
        self.assertEqual(self.path.read_bytes(), before)
        self.assertNotIn('PRIVATE', str(result))
        return result

    def test_finance(self):
        header = ['№', 'Вид работы', 'Рег. номер лифта', 'Период договора', 'Номер договора',
                  'Факт. дата окончания работ', 'Факт. дата начала работ']
        prefix = [['Периоды договоров:', 'Договор 2035'], ['Виды работ:', 'Выбраны все']]
        table = [header, list(range(1, 8)), ['1', DESIGN, 'PRIVATE'], [2, REPLACE], [3], ['Итого']]
        report = self.run_book('reestr', prefix + table)
        self.assertEqual(report['формат'], '05')
        self.assertIsNone(report['отказ'])
        self.assertEqual(report['период'], 'Договор 2035')
        self.assertEqual(report['фильтр работ'], 'Выбраны все')
        self.assertEqual(report['работы'], {DESIGN: 1, REPLACE: 1})
        self.assertEqual(report['строк'], 4)
        self.assertEqual(report['принято'], 2)
        reversed_table = [(row + [''] * (7 - len(row)))[::-1] for row in table]
        self.assertEqual(report, self.run_book('reestr', prefix + reversed_table))
        self.assertEqual(self.run_book('reestr', prefix + [header, [1, REPLACE]])['отказ'], 'нет строк ПСД')
        self.assertTrue(self.run_book('reestr', [header + ['№']])['отказ'])
        self.assertTrue(self.run_book('reestr', [header[:-1], [1, DESIGN]])['отказ'])
        self.assertTrue(self.run_book('Page 1', table)['отказ'])

    def test_contracts(self):
        header = ['УНОМ', '№', 'Наименование работы', 'Номер договора', 'Период договора',
                  'Рег.номер_Лифт', 'Адрес по программе']
        result = self.run_book('Page 1', [header, ['PRIVATE', 1, DESIGN]])
        self.assertEqual(result['формат'], '08')
        self.assertIsNone(result['фильтр работ'])
        self.assertIsNone(result['отказ'])
        self.assertTrue(self.run_book('Page 1', [header, ['', 1, REPLACE]])['отказ'])

    def test_materials(self):
        header = ['№ п/п', 'Вид работы', 'Номер договора', 'Рег. номер лифта', 'Статус ПСД',
                  'Статус ТЗК', 'Дата изменения статуса ПСД', 'Дата изменения статуса ТЗК',
                  'Номер заявки ТМЦ на изготовление']
        report = self.run_book('reestr', [header, [1, REPLACE]])
        self.assertEqual(report['формат'], 'ТМЦ')
        self.assertIsNone(report['период'])
        self.assertIsNone(report['отказ'])

    def test_plan(self):
        header = ['№ п/п', 'Год замены', 'Рег №', 'UNOM', 'Адрес многоквартирного дома',
                  'Сроки начала и окончания работ по разработке проектной документации']
        result = self.run_book('Адресный перечень', [header, ['', '', 'стоимость проектной документации'],
                                                    [1, 2034], [2, 2035], ['PRIVATE']])
        self.assertEqual(result['период'], ['2034', '2035'])
        self.assertEqual(result['строк'], 3)
        self.assertEqual(result['принято'], 2)

    def test_unreadable(self):
        self.assertEqual(check(self.path)['отказ'], 'файл не найден')
        self.path.write_bytes(b'PRIVATE')
        self.assertEqual(check(self.path), {'отказ': 'ошибка чтения книги'})


if __name__ == '__main__':
    unittest.main()
