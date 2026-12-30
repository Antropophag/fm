"""Последовательный сбор общего среза. Публикация в ФМ выполняется отдельно."""
import fcntl
import hashlib
import json
import os
import subprocess
import sys
import tempfile
import zipfile
from datetime import datetime, timezone
from itertools import islice
from pathlib import Path

from python_calamine import CalamineWorkbook
from check import check, SCHEMAS, text
from inbox import private, require, digest

KEYS = {'05': '05', '08': '08', 'tmc': 'ТМЦ'}


def parameters(root):
    require(root.is_absolute() and root.resolve() == root)
    private(root, True)
    config = json.loads(private(root / 'parameters.json').read_bytes())
    for key in KEYS:
        require(type(config['minimum'][key]) is int and config['minimum'][key] > 0)
        require(isinstance(config['contractor'][key], str) and config['contractor'][key].strip())
    return config


def validate(root, key, file):
    config = parameters(root)
    require(key in KEYS and file in (root / (key + '.xlsx'), root / (key + '.xlsx.new')))
    with zipfile.ZipFile(private(file)) as archive:
        require(sum(x.file_size for x in archive.infolist()) <= 1024**3)
        require(not any(x.filename.lower().endswith(('.pdf', '.bin')) for x in archive.infolist()))
        require(archive.testzip() is None)
    kind = KEYS[key]
    result = check(file)
    require(not result['отказ'] and result['формат'] == kind)
    require(result['принято'] >= config['minimum'][key] and not result['исключения'])
    if key != 'tmc':
        require(result['период'] == config['period'])
    if key != '08':
        require(result['фильтр работ'] == 'Выбраны все')
    # В форме ТМЦ полное наименование, в книге — сокращённое, как в №05.
    expected = config['contractor']['08' if key == '08' else '05']
    with file.open('rb') as stream, CalamineWorkbook.from_filelike(stream) as book:
        sheet = book.get_sheet_by_name(SCHEMAS[kind][0])
        rows = ([text(v) for v in row if v] for row in islice(sheet.iter_rows(), 32))
        require([row[1:] for row in rows if row and row[0] == 'Подрядчик:'] == [[expected]])
    return result['работы']


def save(path, data):
    with tempfile.NamedTemporaryFile(dir=path.parent, mode='w', delete=False) as tmp:
        json.dump(data, tmp)
        tmp.flush()
        os.fsync(tmp.fileno())
    os.replace(tmp.name, path)


def collect(root):
    parameters(root)
    lock = os.open(root, os.O_DIRECTORY | os.O_RDONLY | os.O_NOFOLLOW)
    try:
        fcntl.flock(lock, fcntl.LOCK_EX | fcntl.LOCK_NB)
        config = digest(root / 'parameters.json')
        marker = root / '.parameters'
        if not marker.exists():
            save(marker, config)
        require(json.loads(private(marker).read_bytes()) == config)
        receipt = root / 'complete.json'
        if receipt.exists():
            known = json.loads(private(receipt).read_bytes())
            require(known['sources'] == {key: digest(root / (key + '.xlsx')) for key in KEYS})
            return 'unchanged'
        for key in KEYS:
            job = root / (key + '.job')
            if os.path.lexists(job):
                task = json.loads(private(job).read_bytes())
                require(task.get('taskId'))
                age = datetime.now(timezone.utc) - datetime.fromisoformat(task['time'])
                require(0 <= age.total_seconds() <= 7200)
        subprocess.run(['node', str(Path(__file__).with_suffix('.cjs')), sys.executable, str(root)], check=True)
        require(digest(root / 'parameters.json') == config)
        totals, stamps, sources = {}, [], {}
        for key in KEYS:
            file = root / (key + '.xlsx')
            totals[key] = validate(root, key, file)
            sources[key] = digest(file)
            job = json.loads(private(root / (key + '.job')).read_bytes())
            stamps.append(datetime.fromisoformat(job['time']))
        require(totals['05'] == totals['08'])
        now = datetime.now(timezone.utc)
        require(stamps == sorted(stamps) and stamps[-1] <= now and (now - stamps[0]).total_seconds() <= 7200)
        # Консервативная дата наблюдения — начало самого раннего задания, не время повторного чтения.
        save(receipt, {'snapshot': stamps[0].isoformat(timespec='seconds'), 'sources': sources,
                       'completed': now.isoformat(timespec='seconds')})
        return 'collected'
    finally:
        os.close(lock)


if __name__ == '__main__':
    try:
        if len(sys.argv) == 5 and sys.argv[1] == '--check':
            validate(Path(sys.argv[2]), sys.argv[3], Path(sys.argv[4]))
        else:
            require(len(sys.argv) == 2)
            print(collect(Path(sys.argv[1])))
    except BlockingIOError:
        sys.exit('RSKR_BUSY')
    except Exception:
        sys.exit('RSKR_COLLECTION_FAILED')
