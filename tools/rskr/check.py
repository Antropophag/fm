"""Офлайн-проверка структуры и состава одной выгрузки РСКР."""

import argparse
import json
import re
from collections import Counter
from contextlib import nullcontext
from itertools import islice

from python_calamine import CalamineError, CalamineWorkbook


PLAN = 'Адресный перечень'
DESIGN = 'разработка проектной документации по лифтам'
REPLACE = 'замена лифтового оборудования'
# Первые две роли: порядковый номер и год (перечень) либо вид работы.
SCHEMAS = {
    PLAN: (PLAN, ('№ п/п', 'Год замены', 'Рег №', 'UNOM', 'Адрес многоквартирного дома',
                  'Сроки начала и окончания работ по разработке проектной документации')),
    '05': ('reestr', ('№', 'Вид работы', 'Номер договора', 'Период договора',
                      'Рег. номер лифта', 'Факт. дата начала работ', 'Факт. дата окончания работ')),
    '08': ('Page 1', ('№', 'Наименование работы', 'Номер договора', 'Период договора',
                      'УНОМ', 'Рег.номер_Лифт', 'Адрес по программе')),
    'ТМЦ': ('reestr', ('№ п/п', 'Вид работы', 'Номер договора', 'Рег. номер лифта',
                       'Номер заявки ТМЦ на изготовление', 'Статус ПСД',
                       'Дата изменения статуса ПСД', 'Статус ТЗК', 'Дата изменения статуса ТЗК')),
}


def text(value):
    if isinstance(value, float) and value.is_integer():
        return str(int(value))
    return ' '.join(str(value).split())


def filters(rows):
    period = selected = None
    for row in rows:
        cells = [cell for cell in row if cell]
        if len(cells) < 2:
            continue
        label, value = cells[:2]
        if label == 'Периоды договоров:':
            period = value if re.fullmatch(r'(?:Договор )?\d{4}(?:[,; -]+(?:Договор )?\d{4})*|Выбраны все', value) else 'не распознан'
        if label in ('Виды работ:', 'Вид работы:'):
            choices = re.split(r'\s*[,;]\s*', value.lower())
            selected = value if all(x in (DESIGN, REPLACE, 'выбраны все') for x in choices) else 'не распознаны'
    return period, selected


def summarize(kind, columns, prefix, rows, accept=None):
    period, selected = filters(prefix)
    excluded, works = Counter(), Counter()
    years = set()
    number, category = columns[:2]
    count = 0
    for index, row in enumerate(rows):
        serial, value = text(row[number]), text(row[category])
        if not any(row):
            continue
        if kind == PLAN and index == 0 and 'стоимость проектной документации' in map(text, row):
            continue  # второй уровень заголовка
        if index == 0 and serial.isdigit() and value.isdigit() and kind != PLAN:
            labels = [text(x) for x in row if x != '']
            if sorted(labels) == sorted(map(str, range(1, len(labels) + 1))):
                continue  # служебная нумерация столбцов
        if not re.fullmatch('[1-9][0-9]*', serial):
            excluded['без порядкового номера'] += 1
            continue
        if kind == PLAN:
            if not re.fullmatch(r'20\d\d', value):
                excluded['нет корректного года замены'] += 1
                continue
            years.add(value)
        elif kind != 'КР':
            work = value.lower()
            if work not in (DESIGN, REPLACE):
                excluded['другой вид работ' if work else 'нет вида работ'] += 1
                continue
            works[work] += 1
        if accept:
            accept(len(prefix) + 2 + index, row)
        count += 1

    reason = None
    if not count:
        reason = 'нет подходящих строк'
    elif kind in ('05', '08'):
        if not works[DESIGN]:
            reason = 'нет строк ПСД'
        elif selected and selected.lower() == REPLACE:
            reason = 'фильтр исключает ПСД'
    return {'формат': kind, 'период': sorted(years) if kind == PLAN else period,
            'фильтр работ': selected, 'работы': works, 'строк': count + excluded.total(),
            'принято': count, 'исключения': excluded, 'отказ': reason}


def inspect_book(book, reader=None, schemas=SCHEMAS):
    result = None
    for name in book.sheet_names:
        candidates = [(kind, fields) for kind, (sheet, fields) in schemas.items() if sheet == name]
        if not candidates:
            continue
        sheet = book.get_sheet_by_name(name)
        if not sheet.start:
            continue
        rows = sheet.iter_rows()
        prefix = []
        for row in islice(rows, 32):
            header = list(map(text, row))
            matches = [(kind, fields) for kind, fields in candidates if set(fields) <= set(header)]
            if not matches:
                prefix.append(header)
                continue
            kind, fields = matches[0]
            if result or len(matches) != 1 or any(header.count(f) != 1 for f in fields):
                return {'отказ': 'неоднозначная схема'}
            accept = reader(kind, header) if reader else None
            result = summarize(kind, [header.index(f) for f in fields], prefix, rows, accept)
            break
    return result or {'отказ': 'неизвестная схема'}


def check(path, reader=None, schemas=SCHEMAS):
    try:
        stream = nullcontext(path) if hasattr(path, 'read') else open(path, 'rb')
        with stream as source, CalamineWorkbook.from_filelike(source) as book:
            return inspect_book(book, reader, schemas)
    except FileNotFoundError:
        return {'отказ': 'файл не найден'}
    except PermissionError:
        return {'отказ': 'нет доступа'}
    except (OSError, CalamineError, ValueError):
        return {'отказ': 'ошибка чтения книги'}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('xlsx')
    report = check(parser.parse_args().xlsx)
    print(json.dumps(report, ensure_ascii=False, indent=2))
    raise SystemExit(int(bool(report['отказ'])))
