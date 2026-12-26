"""Run under manage's project lock, only after a successful update or verified nightly."""
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import sys


LIMITS = {'update': 3, 'nightly': 7}
UPDATE = re.compile(r'update-([a-f0-9]{40})-([0-9]{8}T[0-9]{6}Z)-[0-9]+')
NIGHTLY = re.compile(r'nightly-([0-9]{10})-[0-9]+')
FILES = ('restore.env', 'private-manifest.json', 'runtime/manifest.json',
         'runtime/database.sql', 'runtime/state.tar')


def require(condition):
    if not condition:
        raise ValueError('Unsafe backup inventory; rotation stopped')


def private(path, directory=False):
    s = path.lstat()
    require(s.st_uid == os.getuid() and not s.st_mode & 0o077)
    require(stat.S_ISDIR(s.st_mode) if directory else stat.S_ISREG(s.st_mode) and s.st_nlink == 1)
    return s


def digest(path):
    h = hashlib.sha256()
    with path.open('rb') as stream:
        for block in iter(lambda: stream.read(1024 * 1024), b''):
            h.update(block)
    return h.hexdigest()


def inspect(path, project, verify=False):
    private(path, True)
    private(path / 'runtime', True)
    require({p.name for p in path.iterdir()} == {'runtime', 'restore.env', 'private-manifest.json'})
    require({p.name for p in (path / 'runtime').iterdir()} == {'manifest.json', 'database.sql', 'state.tar'})
    stats = [private(path / name) for name in FILES]
    require(all(s.st_size and s.st_dev == path.parent.stat().st_dev for s in stats))
    manifest = json.loads((path / FILES[1]).read_bytes())
    runtime = json.loads((path / FILES[2]).read_bytes())
    require(manifest['formatVersion'] == 'fmonitor-production-private-v1' and
            manifest['sourceProject'] == project and manifest['configSha256'] == digest(path / FILES[0]) and
            manifest['runtimeManifestSha256'] == digest(path / FILES[2]))
    update = UPDATE.fullmatch(path.name)
    require(runtime['formatVersion'] == 'fmonitor-runtime-backup-v1' and
            (not update or update[1] == runtime['sourceCommit']))
    if verify:
        for key, name in zip(('database', 'state'), FILES[3:]):
            require(runtime[key]['sha256'] == digest(path / name))
    return [[s.st_ino, s.st_ctime_ns, s.st_size, s.st_blocks * 512] for s in stats]


def rotate(root, state, project, current, apply=False, history=()):
    for directory in (root, state):
        require(directory.is_absolute() and directory.resolve() == directory)
        private(directory, True)
    kind = current.split('-')[0]
    pattern = {'update': UPDATE, 'nightly': NIGHTLY}[kind]
    require(pattern.fullmatch(current))
    records = state / 'rotation-v1'
    records.mkdir(mode=0o700, exist_ok=True)
    private(records, True)
    # Never infer success from a directory name: failed migrations use update-* too.
    approved = set(history) | {current}
    inventory = []
    for path in root.iterdir():
        match = pattern.fullmatch(path.name)
        if not match:
            continue
        record = records / path.name
        if not record.exists() and path.name not in approved:
            print('Protected (no success receipt):', path.name)
            continue
        if not record.exists():
            fingerprint = inspect(path, project, verify=True)
            with record.open('x') as out:
                json.dump(fingerprint, out)
        private(record)
        fingerprint = json.loads(record.read_text())
        require(fingerprint == inspect(path, project))
        inventory.append((match[match.lastindex], path, fingerprint))
    inventory.sort(reverse=True)
    keep = inventory[:LIMITS[kind]]
    require(any(path.name == current for _, path, _ in keep))
    expired = inventory[LIMITS[kind]:]
    planned = sum(s[3] for _, _, fp in expired for s in fp)
    preview = records / (kind + '.preview')
    execute = apply and preview.exists()
    print('Rotation', kind, 'apply' if execute else 'dry-run', 'eligible:', len(inventory),
          'allocated bytes:', sum(s[3] for _, _, fp in inventory for s in fp), 'expired bytes:', planned)
    before = shutil.disk_usage(root).free
    for _, path, fp in expired:
        print('Remove:' if execute else 'Would remove:', path.name, sum(s[3] for s in fp))
        if execute:
            require(inspect(path, project) == fp)
            for name in FILES:
                (path / name).unlink()
            (path / 'runtime').rmdir()
            path.rmdir()
            (records / path.name).unlink()
    if not execute:
        preview.touch(mode=0o600)
    free = shutil.disk_usage(root).free
    print('Free bytes:', free, 'change:', free - before)
    if free < 30 * 1024**3:
        print('WARNING: less than 30 GiB free on backup filesystem', file=sys.stderr)


if __name__ == '__main__':
    os.umask(0o077)
    history = os.environ.get('FM2_BACKUP_SUCCESS_FILE')
    rotate(Path(sys.argv[1]), Path(sys.argv[2]), sys.argv[3], sys.argv[4],
           os.environ.get('FM2_BACKUP_ROTATION') == 'apply',
           Path(history).read_text().splitlines() if history else ())
