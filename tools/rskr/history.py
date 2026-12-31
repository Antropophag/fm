"""Адаптер доверенного оператора. На диске не остаются ни копии книг, ни JSON."""

import argparse
import hashlib
import io
import json
import os
import stat
import sys
from pathlib import Path

from preview import DESIGN, PLAN, Refusal, load, preview
from design import DesignFacts
from operations import OperationsFacts


STATUS = {'точная': 'exact', 'неоднозначная': 'ambiguous', 'отсутствует': 'missing'}
V3 = 'rskr-plan-08-05-tmc/v3'


def positions(plan, houses, works, contract, year):
    result = preview(plan, houses, works, contract, year)
    objects = {row.line: row for row in plan}
    ids = {row.line: row.work_id for row in works}
    rows = []
    for entry in result['позиции']:
        obj = objects[entry['перечень']]
        row = dict(line=obj.line, reg=obj.reg, unom=obj.unom,
                   kind='design' if entry['работа'] == DESIGN else 'replacement',
                   status=STATUS[entry['статус']])
        if row['status'] == 'exact':
            row.update(line08=entry['08'], line05=entry['05'], workId=ids[entry['05']])
        else:
            row['reason'] = entry['причина']
        rows.append(row)
    return rows


def prepare(contract, year, snapshot, plan_file, report08, report05, tmc=None,
            operations=False, control=None, documents=None):
    if operations and not tmc:
        raise Refusal('--operations требует --tmc')
    if (control or documents) and not operations:
        raise Refusal('--control и --documents требуют --operations')
    sources = {}
    facts = OperationsFacts() if operations else DesignFacts() if tmc else None

    def read(path, kind, key):
        data = Path(path).read_bytes()
        sources[key] = hashlib.sha256(data).hexdigest()
        if kind == 'ТМЦ':
            return facts.read_materials(io.BytesIO(data))
        if kind in ('01', 'КР'):
            return facts.read_supplement(io.BytesIO(data), kind)
        return load(io.BytesIO(data), kind, facts.reader if facts else None)

    plan = read(plan_file, PLAN, 'plan')
    houses = read(report08, '08', '08')
    works = read(report05, '05', '05')
    rows = positions(plan, houses, works, contract, year)
    if facts:
        read(tmc, 'ТМЦ', 'tmc')
        for row in rows:
            if row['status'] == 'exact':
                row['facts'] = facts.for_row(contract, row)
    version = 'rskr-plan-08-05-tmc/v2' if facts else 'rskr-plan-08-05/v1'
    if operations:
        version = V3
        if control:
            read(control, '01', '01')
        if documents:
            read(documents, 'КР', 'КР')
    return dict(format=version, contract=contract, year=year, snapshot=snapshot,
                sources=sources, rows=rows)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--contract', required=True)
    parser.add_argument('--year', required=True)
    parser.add_argument('--snapshot', required=True)
    parser.add_argument('--tmc')
    parser.add_argument('--operations', action='store_true')
    parser.add_argument('--control')
    parser.add_argument('--documents')
    parser.add_argument('plan')
    parser.add_argument('report08')
    parser.add_argument('report05')
    args = parser.parse_args()
    if not stat.S_ISFIFO(os.fstat(sys.stdout.fileno()).st_mode):
        sys.exit('Требуется передача через канал в команду импорта ФМ')
    try:
        payload = prepare(args.contract.strip(), args.year, args.snapshot, args.plan, args.report08, args.report05,
                          args.tmc, args.operations, args.control, args.documents)
        sys.stdout.write(json.dumps(payload, ensure_ascii=False))
    except Refusal as error:
        sys.exit(str(error))
    except OSError:
        sys.exit('Ошибка чтения источника или передачи в ФМ')
