"""Предварительная сверка перечня одного договора с №08 и №05."""

import argparse
import json
from collections import Counter, defaultdict
from dataclasses import dataclass

from check import DESIGN, PLAN, REPLACE, check, text


@dataclass(frozen=True)
class Position:
    line: int
    reg: str
    unom: str = ''
    year: str = ''
    contract: str = ''
    work: str = ''
    work_id: str = ''


FIELDS = {
    PLAN: dict(reg='Рег №', unom='UNOM', year='Год замены'),
    '08': dict(reg='Рег.номер_Лифт', unom='УНОМ', contract='Номер договора', work='Наименование работы'),
    '05': dict(reg='Рег. номер лифта', contract='Номер договора', work='Вид работы', work_id='ID рскр'),
}


class Refusal(Exception):
    pass


def load(path, source, extra_reader=None):
    positions = []

    def reader(kind, header):
        if kind != source:
            raise Refusal('ожидался формат ' + source)
        names = [name.casefold() for name in header]
        indices = {}
        for field, column in FIELDS[source].items():
            if names.count(column.casefold()) != 1:
                raise Refusal(source + ': нет однозначной колонки ' + column)
            indices[field] = names.index(column.casefold())

        extra = extra_reader(source, header) if extra_reader else None

        def accept(line, row):
            if extra:
                extra(line, row)
            values = {key: text(row[i]) for key, i in indices.items()}
            if 'work' in values:
                values['work'] = values['work'].lower()
            positions.append(Position(line, **values))

        return accept

    report = check(path, reader)
    if report['отказ']:
        raise Refusal(source + ': ' + report['отказ'])
    return positions


def classify(item, occurrences, houses, works, ids):
    if not item.reg or not item.unom.isdecimal() or not int(item.unom):
        return 'неоднозначная', 'неполный ключ перечня'
    if occurrences != 1 or len(houses) > 1 or len(works) > 1:
        return 'неоднозначная', 'несколько кандидатов'
    if not houses:
        return 'отсутствует', 'нет строки №08'
    if houses[0].unom != item.unom:
        return 'неоднозначная', 'конфликт УНОМ'
    if not works:
        return 'отсутствует', 'нет строки №05'
    code = works[0].work_id
    if not code.isdecimal() or not int(code) or ids[code] != 1:
        return 'неоднозначная', 'нет уникального ID работы'
    return 'точная', None


def preview(plan, houses, works, contract, year):
    selected = [item for item in plan if item.year == year]
    if not contract or not selected:
        raise Refusal('не указан договор или нет строк выбранной программы')
    occurrences = Counter(item.reg for item in plan)
    ids = Counter(item.work_id for item in works)
    scope = {item.reg for item in selected}
    foreign = Counter({PLAN: len(plan) - len(selected)})

    def index(rows, source):
        result = defaultdict(list)
        for row in rows:
            if row.contract != contract or row.reg not in scope:
                foreign[source] += 1
            else:
                result[row.reg, row.work].append(row)
        return result

    by_house = index(houses, '08')
    by_work = index(works, '05')
    entries = []
    for item in selected:
        for kind in (DESIGN, REPLACE):
            candidates = by_house[item.reg, kind]
            matches = by_work[item.reg, kind]
            status, reason = classify(item, occurrences[item.reg], candidates, matches, ids)
            entry = {'перечень': item.line, 'работа': kind, 'статус': status}
            if reason:
                entry['причина'] = reason
            else:
                entry.update({'08': candidates[0].line, '05': matches[0].line})
            entries.append(entry)
    return {'работы': Counter(e['статус'] for e in entries), 'чужие строки': foreign, 'позиции': entries}


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--contract', required=True)
    parser.add_argument('--year', required=True)
    parser.add_argument('plan')
    parser.add_argument('report08')
    parser.add_argument('report05')
    args = parser.parse_args()
    try:
        result = preview(load(args.plan, PLAN), load(args.report08, '08'), load(args.report05, '05'),
                         args.contract.strip(), args.year)
    except Refusal as error:
        print(json.dumps({'отказ': str(error)}, ensure_ascii=False))
        raise SystemExit(1)
    print(json.dumps(result, ensure_ascii=False, indent=2))
