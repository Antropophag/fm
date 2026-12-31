"""Сверка одного договора и года по карточкам ФМ и готовому общему комплекту РСКР."""

import argparse
import fcntl
import hashlib
import io
import json
import os
import re
import subprocess
import sys
from collections import Counter, defaultdict
from datetime import datetime, timezone
from pathlib import Path

from collect import KEYS, save, validate
from history import V3, positions
from inbox import digest, fingerprint, private, require, setting
from operations import OperationsFacts
from preview import PLAN, Position, load


def metadata(path):
    require(private(path).stat().st_size <= 4096)
    return json.loads(path.read_bytes())


def fresh(snapshot):
    age = datetime.now(timezone.utc) - snapshot
    require(0 <= age.total_seconds() <= setting('MAX_AGE_SECONDS', 1))


def collection(root, facts):
    receipt = metadata(root / 'complete.json')
    require(set(receipt) == {'sources', 'snapshot', 'completed'} and set(receipt['sources']) == set(KEYS))
    snapshot, completed = (datetime.fromisoformat(receipt[k]) for k in ('snapshot', 'completed'))
    require(snapshot <= completed <= datetime.now(timezone.utc) and (completed - snapshot).total_seconds() <= 7200)
    fresh(snapshot)
    config = metadata(root / '.parameters')
    require(config == digest(root / 'parameters.json'))
    jobs = []
    for key in KEYS:
        require(not any(os.path.lexists(root / (key + suffix)) for suffix in ('.job.new', '.xlsx.new')))
        job = metadata(root / (key + '.job'))
        require(isinstance(job['taskId'], str) and job['taskId'].strip())
        jobs.append(datetime.fromisoformat(job['time']))
    require(jobs == sorted(jobs) and jobs[-1].replace(microsecond=0) <= completed)
    require(jobs[0].isoformat(timespec='seconds') == receipt['snapshot'])
    totals, reports = {}, {}
    for key, kind in KEYS.items():
        path = root / (key + '.xlsx')
        data = private(path).read_bytes()
        require(hashlib.sha256(data).hexdigest() == receipt['sources'][key])
        totals[key] = validate(root, key, path)
        if key == 'tmc':
            facts.read_materials(io.BytesIO(data))
        else:
            reports[key] = load(io.BytesIO(data), kind, facts.reader)
    require(totals['05'] == totals['08'] and config == digest(root / 'parameters.json'))
    return receipt, reports


def cards(command, contract, year):
    result = subprocess.run([*command, '--keys'], stdin=subprocess.DEVNULL, stdout=subprocess.PIPE,
                            stderr=subprocess.DEVNULL, timeout=600)
    require(result.returncode == 0)
    answer = json.loads(result.stdout)
    require(answer['status'] == 'ok' and answer['contract'] == contract and answer['year'] == year)
    rows, invalid = answer['rows'], answer.get('review', 0)
    require(isinstance(rows, list) and type(invalid) is int and invalid >= 0)
    ids = set()
    for row in rows:
        require(set(row) == {'objectId', 'reg', 'unom'})
        object_id = row['objectId']
        require(type(object_id) is int and object_id > 0 and object_id not in ids)
        ids.add(object_id)
        require(isinstance(row['reg'], str) and row['reg'].strip() and len(row['reg'].encode()) <= 128)
        require(isinstance(row['unom'], str) and re.fullmatch('[1-9][0-9]{0,63}', row['unom']))
    return sorted(rows, key=lambda row: row['objectId']), invalid


def match(contract, year, keys, reports, facts, plan_file):
    # Номер строки синтетического перечня — позиция в отсортированном наборе ФМ, не objectId.
    plan = [Position(i, key['reg'], key['unom'], year) for i, key in enumerate(keys, 1)]
    dates = defaultdict(list)
    book_hash = None
    if plan_file:
        require(plan_file.is_absolute() and plan_file.resolve() == plan_file)
        data = private(plan_file).read_bytes()
        book_hash = hashlib.sha256(data).hexdigest()
        for item in load(io.BytesIO(data), PLAN, facts.reader):
            if item.year == year:
                dates[item.reg].append((item.unom, facts.data[PLAN][item.line]))
    facts.data[PLAN] = {}
    registrations = Counter(item.reg for item in plan)
    materials, work_ids = defaultdict(set), defaultdict(set)
    for scope, reg, unom, work_id in facts.materials:
        if scope == contract:
            materials[reg].add((unom, work_id))
            work_ids[work_id].add(reg)

    def problem(item, design, replacement):
        if registrations[item.reg] > 1:
            return 'duplicate_fm'
        intervals = dates[item.reg]
        if intervals and (len(intervals) != 1 or intervals[0][0] != item.unom):
            return 'plan_conflict'
        for row in (design, replacement):
            if row['status'] != 'exact':
                return {'нет строки №08': 'missing_08', 'нет строки №05': 'missing_05',
                        'конфликт УНОМ': 'unom_conflict'}.get(row['reason'], 'ambiguous')
            if not re.fullmatch('[0-9]{1,64}', row['workId']):
                return 'ambiguous'
        code = replacement['workId']
        if materials[item.reg] - {(item.unom, code)} or work_ids[code] - {item.reg}:
            return 'tmc_conflict'
        return None

    rows, review = [], defaultdict(list)
    candidates = positions(plan, reports['08'], reports['05'], contract, year) if plan else []
    for item, key, design, replacement in zip(plan, keys, candidates[::2], candidates[1::2], strict=True):
        require(design['line'] == item.line == replacement['line'] and replacement['kind'] == 'replacement')
        reason = problem(item, design, replacement)
        if not reason:
            replacement['facts'] = facts.for_row(contract, replacement)
            if replacement['facts']['result'] == 'conflict':
                reason = 'tmc_conflict'
        if reason:
            review[reason].append(key['objectId'])
            continue
        intervals = dates[item.reg]
        facts.data[PLAN][item.line] = intervals[0][1] if intervals else ('',)
        design['facts'] = facts.for_row(contract, design)
        rows.extend((design, replacement))
    return rows, review, fingerprint([contract, year, keys, book_hash])


def publish(command, batch, review):
    raw = json.dumps(batch, ensure_ascii=False, separators=(',', ':')).encode()
    require(len(raw) <= 32 * 1024 * 1024)
    fresh(datetime.fromisoformat(batch['snapshot']))
    result = subprocess.run([*command, '--sync'], input=raw, stdout=subprocess.PIPE,
                            stderr=subprocess.DEVNULL, timeout=600)
    answer = json.loads(result.stdout)
    if result.returncode == 1 and answer['status'] == 'review':
        review['keys_rejected'] = 1
        return None, 0
    require(result.returncode == 0 and answer['status'] in ('applied', 'replayed'))
    counts = answer['bindings']
    require(isinstance(counts, dict) and all(type(n) is int and n >= 0 for n in counts.values()))
    require(2 * sum(counts.values()) == len(batch['rows']))
    for name, count in counts.items():
        if name not in ('auto', 'existing', 'protected') and count:
            require(name in ('pending', 'stale', 'key_mismatch', 'forbidden', 'already_bound', 'not_found', 'busy'))
            review[name] = count
    return answer['status'], counts.get('auto', 0)


def run(root, command, plan=None):
    require(root.is_absolute() and root.resolve() == root and command)
    private(root, True)
    contract, year = os.environ['FMONITOR_RSKR_CONTRACT'], os.environ['FMONITOR_RSKR_YEAR']
    require(contract and contract.strip() == contract and re.fullmatch('20[0-9]{2}', year))
    lock = os.open(root, os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        facts = OperationsFacts()
        receipt, reports = collection(root, facts)
        keys, invalid = cards(command, contract, year)
        rows, groups, plan_hash = match(contract, year, keys, reports, facts, plan)
        path = root / ('review-' + fingerprint([contract, year]) + '.json')
        save(path, groups)
        review = {reason: len(ids) for reason, ids in groups.items()}
        if invalid:
            review['invalid'] = invalid
        delivery, auto = None, 0
        if rows:
            batch = dict(format=V3, contract=contract, year=year, snapshot=receipt['snapshot'],
                         sources=dict(receipt['sources'], plan=plan_hash), rows=rows)
            delivery, auto = publish(command, batch, review)
        return dict(status='review' if review or not delivery else delivery, delivery=delivery, auto=auto,
                    matched=len(rows) // 2, review=review, file=path.name)
    finally:
        os.close(lock)


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument('--plan', type=Path)
    parser.add_argument('directory', type=Path)
    parser.add_argument('command', nargs=argparse.REMAINDER)
    args = parser.parse_args()
    try:
        result = run(args.directory, args.command, args.plan)
        print(json.dumps(result))
        if result['status'] == 'review':
            sys.exit(65)
    except BlockingIOError:
        sys.exit('RSKR_BUSY')
    except Exception:
        sys.exit('RSKR_SYNC_FAILED')
