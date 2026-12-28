"""Сведения о проектировании: источники не заменяют друг друга."""

import re
from collections import defaultdict
from datetime import datetime

from check import PLAN, REPLACE, check, text
from preview import Refusal


MONTHS = ('январь января', 'февраль февраля', 'март марта', 'апрель апреля', 'май мая',
          'июнь июня', 'июль июля', 'август августа', 'сентябрь сентября', 'октябрь октября',
          'ноябрь ноября', 'декабрь декабря')
COLUMNS = {
    PLAN: ['Сроки начала и окончания работ по разработке проектной документации'],
    '08': ['Нач.пр.р (с учетом доп. согл.)', 'Оконч.пр.р.(с учетом доп. согл)'],
    '05': ['Дата нач. работ по договору', 'Дата оконч. работ по договору',
           'Факт. дата начала работ', 'Факт. дата окончания работ', 'Наличие акта приемки работ',
           'Дата акта приемки (первого акта)', 'Дата акта приемки (последнего)'],
    'ТМЦ': ['Номер договора', 'Рег. номер лифта', 'УНОМ', 'ID РСКР', 'Вид работы',
            'Статус ПСД', 'Дата изменения статуса ПСД', 'Статус ТЗК', 'Дата изменения статуса ТЗК'],
}


def date(value):
    if not value:
        return None
    for pattern in ('%d.%m.%Y', '%Y-%m-%d', '%d.%m.%Y %H:%M:%S', '%Y-%m-%d %H:%M:%S'):
        try:
            parsed = datetime.strptime(value, pattern)
            return parsed.isoformat() if '%H' in pattern else parsed.date().isoformat()
        except ValueError:
            continue
    match = re.fullmatch(r'(?:(\d{1,2}) )?([а-я]+) (\d{4})(?: г\.?)?', value.lower())
    if match:
        day, name, year = match.groups()
        for month, names in enumerate(MONTHS, 1):
            if name in names.split():
                if not day:
                    return f'{year}-{month:02}'
                try:
                    return datetime(int(year), month, int(day)).date().isoformat()
                except ValueError:
                    break
    raise Refusal('неизвестный формат даты проектирования')


def interval(value):
    if not value:
        return None, None
    parts = re.split(r'\s*[-–—]\s*', value, maxsplit=1)
    if len(parts) != 2:
        raise Refusal('не распознан период проектирования')
    return tuple(map(date, parts))


class DesignFacts:
    def __init__(self):
        self.data = {source: {} for source in (PLAN, '08', '05')}
        self.materials = defaultdict(list)

    def reader(self, source, header):
        fields = COLUMNS[source]
        if any(header.count(name) != 1 for name in fields):
            raise Refusal(source + ': не определены колонки проектирования')
        indices = [header.index(name) for name in fields]

        def accept(line, row):
            values = tuple(text(row[i]) for i in indices)
            if source != 'ТМЦ':
                self.data[source][line] = values
            elif values[4].lower() == REPLACE:
                self.materials[values[:4]].append((line, values[5:]))
        return accept

    def read_materials(self, stream):
        def reader(source, header):
            if source != 'ТМЦ':
                raise Refusal('ожидался отчёт ТМЦ')
            return self.reader(source, header)
        result = check(stream, reader)
        if result['отказ']:
            raise Refusal('ТМЦ: ' + result['отказ'])

    def for_row(self, contract, row):
        if row['kind'] == 'replacement':
            key = contract, row['reg'], row['unom'], row['workId']
            matches = self.materials.get(key, [])
            variants = {values for _, values in matches}
            if len(variants) != 1:
                return {'result': 'conflict' if variants else 'missing'}
            psd, psd_at, tzk, tzk_at = variants.pop()
            return dict(result='matched', lines=[line for line, _ in matches],
                        psdStatus=psd or None, psdChanged=date(psd_at),
                        tzkStatus=tzk or None, tzkChanged=date(tzk_at))
        start, end = interval(self.data[PLAN][row['line']][0])
        start08, end08 = map(date, self.data['08'][row['line08']])
        planned, due, actual, finished, act, first, last = self.data['05'][row['line05']]
        if act.lower() not in ('да', 'нет', ''):
            raise Refusal('неизвестный признак акта ПСД')
        return dict(contractStart=start, contractEnd=end, plan08Start=start08, plan08End=end08,
                    psdPlanStart=date(planned), psdPlanEnd=date(due),
                    psdActualStart=date(actual), psdActualEnd=date(finished),
                    tzkPlanStart=None, tzkPlanEnd=None, tzkActualStart=None, tzkActualEnd=None,
                    act={'да': True, 'нет': False}.get(act.lower()), firstAct=date(first), lastAct=date(last))
