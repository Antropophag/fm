"""Один запуск для закрытого каталога готовых книг. Не обращается к БАРС."""

import argparse
import fcntl
import hashlib
import io
import json
import os
import re
import stat
import subprocess
import sys
import tempfile
from datetime import datetime
from pathlib import Path
from time import time


NAMES = {'plan': 'plan.xlsx', '08': '08.xlsx', '05': '05.xlsx', 'tmc': 'tmc.xlsx',
         '01': '01.xlsx', 'КР': 'documents.xlsx'}


def require(condition):
    if not condition:
        raise ValueError('invalid delivery')


def private(path, directory=False):
    info = path.lstat()
    require((stat.S_ISDIR if directory else stat.S_ISREG)(info.st_mode))
    require(info.st_uid == os.geteuid() and not info.st_mode & 0o077)
    if not directory:
        require(info.st_nlink == 1 and 0 < info.st_size <= 128 * 1024 * 1024)
    return path


def digest(path):
    with private(path).open('rb') as stream:
        return hashlib.file_digest(stream, 'sha256').hexdigest()


def fingerprint(values):
    return hashlib.sha256(json.dumps(values, sort_keys=True).encode()).hexdigest()


def setting(name, minimum):
    raw = os.environ.get('FMONITOR_RSKR_' + name, '')
    require(re.fullmatch('0|[1-9][0-9]*', raw))
    value = int(raw)
    require(value >= minimum)
    return value


def approved_positions(meta, path):
    from preview import PLAN, load
    require(meta['contract'] and meta['contract'].strip() == meta['contract'])
    require(re.fullmatch('20[0-9]{2}', meta['year']))
    approved = os.environ.get('FMONITOR_RSKR_PLAN_SHA256')
    require(meta['sources']['plan'] == approved)
    data = private(path).read_bytes()
    require(hashlib.sha256(data).hexdigest() == approved)
    selected = [item for item in load(io.BytesIO(data), PLAN) if item.year == meta['year']]
    require(len(selected) == setting('EXPECTED_OBJECTS', 1))
    require(len({item.reg for item in selected}) == len(selected))  # №05 не различает УНОМ.
    return {(item.line, item.reg, item.unom, kind) for item in selected for kind in ('design', 'replacement')}


def coverage(payload, expected):
    require(payload['format'] == 'rskr-plan-08-05-tmc/v3')
    seen = {key: set() for key in ('line05', 'line08', 'workId')}
    matched = set()
    for row in payload['rows']:
        require(row['status'] == 'exact')
        position = row['line'], row['reg'], row['unom'], row['kind']
        require(position in expected and row['reg'].strip())
        expected.remove(position)
        for key in ('unom', 'workId'):
            require(isinstance(row.get(key), str) and re.fullmatch('[0-9]{1,64}', row[key]) and int(row[key]) > 0)
        for key, values in seen.items():
            require(row[key] not in values)
            values.add(row[key])
        if row['kind'] == 'replacement':
            result = row['facts'].get('result')
            require(result in ('matched', 'missing'))
            if result == 'matched':
                matched.add(fingerprint([row['reg'], row['unom']]))
    require(not expected and len(matched) >= setting('MIN_TMC_MATCHED', 0))
    return matched


def strict_receipt(path, meta, identity, matched):
    stamp = meta['snapshot']
    require(re.fullmatch(r'\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d'
                         r'(Z|[+-](?:(?:0\d|1[0-3]):[0-5]\d|14:00))', stamp, re.ASCII))
    snapshot = int(datetime.fromisoformat(stamp).timestamp())
    require(0 <= int(time()) - snapshot <= setting('MAX_AGE_SECONDS', 1))
    scope = fingerprint([meta['contract'], meta['year']])
    history = []
    if os.path.lexists(path):
        previous = json.loads(private(path).read_bytes())
        require(set(previous) == {'scope', 'snapshot', 'history', 'matched'} and previous['scope'] == scope)
        history = previous['history']
        require(isinstance(history, list) and history and all(re.fullmatch('[0-9a-f]{64}', key) for key in history))
        require(isinstance(previous['matched'], list) and set(previous['matched']) <= matched)
        require(type(previous['snapshot']) is int and snapshot >= previous['snapshot'])
        if history[-1] == identity:
            return None  # Не переносим время прежней загрузки на новую дату манифеста.
        require(snapshot > previous['snapshot'] and identity not in history)
    return json.dumps(dict(scope=scope, snapshot=snapshot, history=[*history, identity], matched=sorted(matched)))


def run(root, command, *, strict=False):
    require(root.is_absolute() and root.resolve() == root and command)
    private(root, True)
    lock = os.open(root, os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return deliver(root, command, strict=strict)
    finally:
        os.close(lock)


def deliver(root, command, *, strict=False):
    ready = root / 'ready.json'
    if not ready.exists():
        return 'idle'
    require(private(ready).stat().st_size <= 4096)
    meta = json.loads(ready.read_bytes())
    require(set(meta) == {'contract', 'year', 'snapshot', 'sources'})
    require(meta['contract'] == os.environ['FMONITOR_RSKR_CONTRACT'] and meta['year'] == os.environ['FMONITOR_RSKR_YEAR'])
    sources = meta['sources']
    require({'plan', '08', '05', 'tmc'} <= set(sources) <= set(NAMES))
    paths = {key: root / NAMES[key] for key in sources}
    for key, path in paths.items():
        require(re.fullmatch('[a-f0-9]{64}', sources[key]) and digest(path) == sources[key])
    receipt = root / ('.accepted-strict' if strict else '.accepted')
    identity = fingerprint([meta['contract'], meta['year'], sources])
    if strict:
        expected = approved_positions(meta, paths['plan'])
    elif receipt.exists() and private(receipt).read_text() == identity:
        return 'unchanged'
    from history import prepare
    payload = prepare(meta['contract'], meta['year'], meta['snapshot'], paths['plan'], paths['08'], paths['05'],
                      paths['tmc'], operations=True, control=paths.get('01'), documents=paths.get('КР'))
    require(payload['sources'] == sources and payload['rows'])
    raw = json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode()
    require(len(raw) <= 32 * 1024 * 1024)
    if strict:
        require(all(payload[key] == value for key, value in meta.items()))
        confirmation = strict_receipt(receipt, meta, identity, coverage(payload, expected))
        if confirmation is None:
            return 'unchanged'
    else:
        require(any(r['status'] == 'exact' for r in payload['rows']))
        confirmation = identity
    result = subprocess.run(command, input=raw, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=600, check=True)
    status = json.loads(result.stdout)['status']
    require(status in ('applied', 'replayed'))
    if strict and status == 'replayed':
        # Импорт возвращает только batchId, не фактическую дату уже принятого среза.
        return 'reconciliation_required'
    with tempfile.NamedTemporaryFile(dir=root, mode='w', delete=False) as tmp:
        tmp.write(confirmation)
    os.replace(tmp.name, receipt)
    return status


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__, allow_abbrev=False)
    parser.add_argument('--strict', action='store_true', help='проверить полный срез перед автоматической публикацией')
    parser.add_argument('directory', type=Path)
    parser.add_argument('command', nargs=argparse.REMAINDER)
    args = parser.parse_args()
    try:
        status = run(args.directory, args.command, strict=args.strict)
        print(status)
        if status == 'reconciliation_required':
            sys.exit(65)
    except BlockingIOError:
        sys.exit('RSKR_BUSY')
    except Exception:
        sys.exit('RSKR_DELIVERY_FAILED')
