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


STATUS = {'точная': 'exact', 'неоднозначная': 'ambiguous', 'отсутствует': 'missing'}


def prepare(contract, year, snapshot, plan_file, report08, report05):
    sources = {}

    def read(path, kind, key):
        data = Path(path).read_bytes()
        sources[key] = hashlib.sha256(data).hexdigest()
        return load(io.BytesIO(data), kind)

    plan = read(plan_file, PLAN, 'plan')
    houses = read(report08, '08', '08')
    works = read(report05, '05', '05')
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
    return dict(format='rskr-plan-08-05/v1', contract=contract, year=year, snapshot=snapshot,
                sources=sources, rows=rows)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--contract', required=True)
    parser.add_argument('--year', required=True)
    parser.add_argument('--snapshot', required=True)
    parser.add_argument('plan')
    parser.add_argument('report08')
    parser.add_argument('report05')
    args = parser.parse_args()
    if not stat.S_ISFIFO(os.fstat(sys.stdout.fileno()).st_mode):
        sys.exit('Требуется передача через канал в команду импорта ФМ')
    try:
        payload = prepare(args.contract.strip(), args.year, args.snapshot, args.plan, args.report08, args.report05)
        sys.stdout.write(json.dumps(payload, ensure_ascii=False))
    except Refusal as error:
        sys.exit(str(error))
    except OSError:
        sys.exit('Ошибка чтения источника или передачи в ФМ')
