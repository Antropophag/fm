"""Один запуск для закрытого каталога готовых книг. Не обращается к БАРС."""

import argparse
import fcntl
import hashlib
import json
import os
import re
import stat
import subprocess
import sys
import tempfile
from pathlib import Path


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


def run(root, command):
    require(root.is_absolute() and root.resolve() == root and command)
    private(root, True)
    lock = os.open(root, os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        return deliver(root, command)
    finally:
        os.close(lock)


def deliver(root, command):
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
    receipt = root / '.accepted'
    identity = hashlib.sha256(json.dumps([meta['contract'], meta['year'], sources], sort_keys=True).encode()).hexdigest()
    if receipt.exists() and private(receipt).read_text() == identity:
        return 'unchanged'
    from history import prepare
    payload = prepare(meta['contract'], meta['year'], meta['snapshot'], paths['plan'], paths['08'], paths['05'],
                      paths['tmc'], operations=True, control=paths.get('01'), documents=paths.get('КР'))
    require(payload['sources'] == sources and payload['rows'])
    require(any(r['status'] == 'exact' for r in payload['rows']))
    raw = json.dumps(payload, ensure_ascii=False, separators=(',', ':')).encode()
    require(len(raw) <= 32 * 1024 * 1024)
    result = subprocess.run(command, input=raw, stdout=subprocess.PIPE, stderr=subprocess.DEVNULL, timeout=600, check=True)
    status = json.loads(result.stdout)['status']
    require(status in ('applied', 'replayed'))
    with tempfile.NamedTemporaryFile(dir=root, mode='w', delete=False) as tmp:
        tmp.write(identity)
    os.replace(tmp.name, receipt)
    return status


if __name__ == '__main__':
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('directory', type=Path)
    parser.add_argument('command', nargs=argparse.REMAINDER)
    args = parser.parse_args()
    try:
        print(run(args.directory, args.command))
    except BlockingIOError:
        sys.exit('RSKR_BUSY')
    except Exception:
        sys.exit('RSKR_DELIVERY_FAILED')
