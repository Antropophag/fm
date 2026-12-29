import hashlib
import json
import subprocess
import sys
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

    def book(self, source, rows, extra=()):
        name, fields = SCHEMAS[source]
        columns = list(dict.fromkeys([*fields, *COLUMNS[source]]))
        if source == '05':
            columns.append('ID рскр')
        self.save(source, name, [*columns, *extra], rows)

    def save(self, source, name, columns, rows):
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

    def operations_book(self, progress=45.5, status='Начата', start='03.04.2034', extra=()):
        self.book('05', [[1, DESIGN, 'TEST', '', '007', '', '', '', '', 'Нет', '', '', 101],
                         [2, REPLACE, 'TEST', '', '007', '10.05.2034', '', start, '12.05.2034', 'Да',
                          '11.05.2034', '12.05.2034', 201, progress, status, 'PRIVATE'], *extra],
                  ['Фактический процент выполнения', 'Статус работы (аналитический)', 'Статус работы'])

    def payload(self, **options):
        return prepare('TEST', '2034', '2034-05-15T00:00:00Z', *self.files, **options)

    def test_v3_independent_of_materials(self):
        self.operations_book()
        v2 = self.payload()
        self.assertEqual(v2['format'], 'rskr-plan-08-05-tmc/v2')
        self.assertNotIn('operations', v2['rows'][1]['facts'])
        for statuses, code, result in [(['Новый'], 201, 'matched'), (['Новый'], 101, 'missing'),
                                       (['Новый', 'Другой'], 201, 'conflict')]:
            self.materials(statuses, code)
            payload = self.payload(operations=True)
            self.assertEqual(payload['format'], 'rskr-plan-08-05-tmc/v3')
            self.assertEqual(payload['rows'][0], v2['rows'][0])
            facts = payload['rows'][1]['facts']
            self.assertEqual(facts['result'], result)
            self.assertEqual(facts['operations'], dict(planStart='2034-04-03', planEnd='2034-05-12',
                             actualStart='2034-05-10', actualEnd=None, firstAct='2034-05-11',
                             lastAct='2034-05-12', progress=45.5, status='Начата', events=None, documents=None))

    def control(self, rows):
        self.save('01', 'reestr', ['№', 'Вид работы', 'Номер договора', 'УНОМ', 'Рег. номер лифта',
                                   'Дата приостановки', 'Причина акта приостановки', 'Дата возобновления',
                                   'Даты актов простоя', 'Причина последнего акта простоя', 'ФИО'], rows)
        return self.folder / '01.xlsx'

    def test_v3_control_duplicate(self):
        self.operations_book()
        control = self.control([[1, REPLACE, 'TEST', 10, '007'], [2, REPLACE, 'TEST', '10', '007']])
        with self.assertRaisesRegex(Refusal, 'повторный ключ'):
            self.payload(operations=True, control=control)

    def test_v3_control_only(self):
        self.operations_book(100)
        control = self.control([[1, REPLACE, 'TEST', 10, '007']])
        result = self.payload(operations=True, control=control)
        values = result['rows'][1]['facts']['operations']
        self.assertEqual(values['progress'], 100)
        self.assertEqual(values['events'], [])
        self.assertIsNone(values['documents'])
        self.assertNotIn('КР', result['sources'])
        for reason in ('я' * 301, 'https://PRIVATE'):
            self.control([[1, REPLACE, 'TEST', 10, '007', '10.05.2034', reason]])
            with self.assertRaises(Refusal):
                self.payload(operations=True, control=control)

    def test_v3_control_and_documents(self):
        self.book(PLAN, [[1, 2034, '007', '10'], [2, 2034, '008', '10']])
        self.book('08', [[1, DESIGN, 'TEST', '', '10', '007'], [2, REPLACE, 'TEST', '', '10', '007'],
                         [3, REPLACE, 'TEST', '', '10', '008']])
        self.operations_book(0, '', extra=[[3, REPLACE, 'TEST', '', '008', '', '', '', '', '', '', '', 202]])
        control = self.control([[1, REPLACE, 'TEST', 10, '007', '10.05.2034', 'Причина', '11.05.2034',
                                 '09.05.2034, 08.05.2034', 'Простой', 'PRIVATE'],
                                [2, DESIGN, 'TEST', 10, '007', '01.05.2034'], [3, REPLACE, 'TEST', 11, '007', '01.05.2034'],
                                [4, REPLACE, 'TEST', 10, '7', '01.05.2034'], [5, REPLACE, 'TEST2', 10, '007', '01.05.2034']])
        documents = self.folder / 'КР.xlsx'
        work = 'Замена лифтового оборудования (подъезд № 1, рег.№ 007)'
        other = 'Замена лифтового оборудования (подъезд № 3А, рег. № 008)'
        self.save('КР', 'Реестр', ['№ п/п', 'Тип документа', 'Статус', 'УНОМ', 'Номер договора', 'Номер',
                                  'Дата составления', 'Работы', 'Дата создания', 'Приложения', 'Комментарий'],
                  [[1, 'Акт', 'Согласован', 10, 'TEST', '001', '10.05.2034', work, '12.05.2034', 'https://PRIVATE', 'PRIVATE'],
                   [2, 'Акт', '', 10, 'TEST', '', '', work.replace('№ 1', '№ 3а') + ', ' + other],
                   [3, 'PRIVATE', '', 10, 'TEST, TEST2', '', '', work],
                   [4, 'PRIVATE', '', 10, 'TEST', '', '', work + ', ' + work],
                   [5, 'PRIVATE', '', 11, 'TEST', '', '', work],
                   [6, 'PRIVATE', '', 10, 'TEST', '', '', work.replace('007', '0071')],
                   [7, 'PRIVATE', '', 10, 'TEST', '', '', work + ', ' + other.replace('Замена лифтового оборудования', DESIGN)],
                   [8, 'PRIVATE', '', 10, 'TEST', '', '', work + ', ' + other.replace('008', '009')]])
        command = [sys.executable, '-B', Path(__file__).with_name('history.py'), '--contract', 'TEST',
                   '--year', '2034', '--snapshot', '2034-05-15T00:00:00Z', '--operations', '--tmc', self.files[3],
                   '--control', control, '--documents', documents, *self.files[:3]]
        output = subprocess.run(command, capture_output=True, check=True).stdout
        self.assertNotIn(b'PRIVATE', output)
        payload = json.loads(output)
        for key, path in [('01', control), ('КР', documents)]:
            self.assertEqual(payload['sources'][key], hashlib.sha256(path.read_bytes()).hexdigest())
        values = payload['rows'][1]['facts']['operations']
        self.assertNotIn('facts', payload['rows'][2])
        second = payload['rows'][3]['facts']['operations']
        self.assertEqual(second['events'], [])
        self.assertIsNone(second['progress'])
        self.assertEqual(second['documents'], values['documents'][1:])
        self.assertEqual(values['progress'], 0)
        self.assertIsNone(values['status'])
        self.assertCountEqual(values['events'], [dict(type='pause', date='2034-05-10', reason='Причина'),
                             dict(type='resume', date='2034-05-11', reason=None),
                             dict(type='downtime', date='2034-05-08', reason=None),
                             dict(type='downtime', date='2034-05-09', reason='Простой')])
        self.assertEqual(values['documents'], [dict(type='Акт', date='2034-05-10', number='001',
                                                  status='Согласован', created='2034-05-12'),
                                               dict(type='Акт', date=None, number=None, status=None, created=None)])

    def test_v3_refusals(self):
        with self.assertRaises(Refusal):
            prepare('TEST', '2034', '', *self.files[:3], operations=True)
        with self.assertRaises(Refusal):
            self.payload(control=self.files[2])
        with self.assertRaises(Refusal):
            self.payload(documents=self.files[2])
        with self.assertRaises(Refusal):
            self.payload(operations=True)  # нет колонок процента и статуса
        for options in [dict(progress=-1), dict(progress=101), dict(progress='NaN'), dict(status='я' * 201),
                        dict(start='31.04.2034'), dict(start='май 2034')]:
            self.operations_book(**options)
            with self.assertRaises(Refusal):
                self.payload(operations=True)

    def test_bad_date(self):
        with self.assertRaises(Refusal):
            date('31.02.2034')
