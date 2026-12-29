"""Run under manage's project lock, only after a successful update or verified nightly."""
from contextlib import contextmanager
import hashlib
import json
import os
from pathlib import Path
import re
import shutil
import stat
import sys


LIMITS = {'update': 1, 'nightly': 1}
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
            with checking(f'verify-{key}', path.name.split('-')[0], path.name):
                require(runtime[key]['sha256'] == digest(path / name))
    return [[s.st_ino, s.st_ctime_ns, s.st_size, s.st_blocks * 512] for s in stats]


class RotationError(ValueError):
    pass


@contextmanager
def checking(stage, kind, name):
    # Only pass names validated by the category pattern, never exception text.
    try:
        yield
    except RotationError:
        raise
    except (OSError, ValueError, LookupError, TypeError, RecursionError):
        raise RotationError(f'Rotation stopped: {stage} {kind} {name}') from None


def validate_roots(root, state):
    for directory in (root, state):
        require(directory.is_absolute() and directory.resolve() == directory)
        private(directory, True)


def require_absent(path):
    try:
        path.lstat()
    except FileNotFoundError:
        return
    require(False)  # Includes dangling links.


def archive_missing(root, records, kind, pattern, missing, cutoff, apply):
    archive = records / 'missing'
    for name in missing:
        with checking('missing-retained', kind, name):
            match = pattern.fullmatch(name)
            require(match[match.lastindex] < cutoff)
        with checking('archive', kind, name):
            require_absent(root / name)
            private(records / name)
            fp = json.loads((records / name).read_text())
            require(isinstance(fp, list) and len(fp) == len(FILES) and
                    all(isinstance(row, list) and len(row) == 4 and
                        all(type(n) is int and n >= 0 for n in row) for row in fp))
    if not apply:
        return
    archive.mkdir(mode=0o700, exist_ok=True)
    private(archive, True)
    for name in missing:
        with checking('archive', kind, name):
            require_absent(archive / name)
    for name in missing:
        with checking('archive', kind, name):
            require_absent(root / name)
            private(records / name)
            (records / name).rename(archive / name)
            print('Archived missing', kind, 'receipt:', name)


def reconcile_updates(root, state, project):
    """Explicit operator action under the project lock. Never remove backups."""
    validate_roots(root, state)
    records = state / 'rotation-v1'
    private(records, True)
    names = {p.name for p in records.iterdir() if UPDATE.fullmatch(p.name)}
    present = {p.name for p in root.iterdir() if UPDATE.fullmatch(p.name)}
    ordered = sorted(names, key=lambda name: UPDATE.fullmatch(name)[2], reverse=True)
    limit = LIMITS['update']
    require(len(ordered) >= limit)
    cutoff = UPDATE.fullmatch(ordered[limit - 1])[2]
    missing = []
    for name in ordered:
        with checking('reconcile', 'update', name):
            record = records / name
            private(record)
            fp = json.loads(record.read_text())
            if name in present:
                with checking('verify-inventory', 'update', name):
                    actual = inspect(root / name, project, verify=True)
                with checking('verify-fingerprint', 'update', name):
                    require(actual == fp)
                continue
            missing.append(name)
    if missing:
        archive_missing(root, records, 'update', UPDATE, missing, cutoff, True)
    # Only preview existing receipts. Never approve a backup from its name.
    rotate(root, state, project, ordered[0], check_only=True)
    preview = records / f'update.keep-{limit}.preview'
    try:
        preview.touch(mode=0o600, exist_ok=False)
    except FileExistsError:
        private(preview)


def rotate(root, state, project, current, apply=False, history=(), check_only=False):
    validate_roots(root, state)
    kind = current.split('-')[0]
    pattern = {'update': UPDATE, 'nightly': NIGHTLY}[kind]
    require(pattern.fullmatch(current))
    records = state / 'rotation-v1'
    if not check_only:
        records.mkdir(mode=0o700, exist_ok=True)
    private(records, True)
    if kind == 'update' and not check_only:
        nightly = max((p.name for p in records.iterdir() if NIGHTLY.fullmatch(p.name)),
                      key=lambda name: NIGHTLY.fullmatch(name)[1], default=None)
        if not nightly or not (root / nightly).is_dir() or (root / nightly).is_symlink():
            print('WARNING: latest registered nightly backup unavailable', file=sys.stderr)
    # Never infer success from a directory name: failed migrations use update-* too.
    approved = set() if check_only else set(history) | {current}
    receipts = {p.name for p in records.iterdir() if pattern.fullmatch(p.name)}
    inventory = []
    for path in root.iterdir():
        match = pattern.fullmatch(path.name)
        if not match:
            continue
        record = records / path.name
        registered = path.name in receipts
        if not registered and path.name not in approved:
            print('Protected (no success receipt):', path.name)
            continue
        with checking('inventory', kind, path.name):
            if not registered:
                fingerprint = inspect(path, project, verify=True)
                with record.open('x') as out:
                    json.dump(fingerprint, out)
            private(record)
            fingerprint = json.loads(record.read_text())
            require(fingerprint == inspect(path, project, verify=registered and path.name == current))
        receipts.discard(path.name)
        inventory.append((match[match.lastindex], path, fingerprint))
    if current in receipts or (check_only and receipts):
        name = current if current in receipts else min(receipts)
        raise RotationError(f'Rotation stopped: receipt {kind} {name}')
    inventory.sort(reverse=True)
    keep = inventory[:LIMITS[kind]]
    with checking('current', kind, current):
        retained = {path.name: fp for _, path, fp in keep}
        require(current in retained)
        require(inspect(root / current, project) == retained[current])
    expired = inventory[LIMITS[kind]:]
    planned = sum(s[3] for _, _, fp in expired for s in fp)
    # A preview under the previous retention policy cannot authorize deletion.
    preview = records / f'{kind}.keep-{LIMITS[kind]}.preview'
    execute = not check_only and apply and preview.exists()
    if receipts:
        archive_missing(root, records, kind, pattern, sorted(receipts), keep[-1][0], execute)
        print('WARNING: missing expired', kind, 'backups:', len(receipts), file=sys.stderr)
    print('Rotation', kind, 'apply' if execute else 'dry-run', 'eligible:', len(inventory),
          'allocated bytes:', sum(s[3] for _, _, fp in inventory for s in fp), 'expired bytes:', planned)
    before = shutil.disk_usage(root).free
    for _, path, fp in expired:
        print('Remove:' if execute else 'Would remove:', path.name, sum(s[3] for s in fp))
        if execute:
            with checking('apply', kind, path.name):
                require(inspect(root / current, project) == retained[current])
                require(inspect(path, project) == fp)
                for name in FILES:
                    (path / name).unlink()
                (path / 'runtime').rmdir()
                path.rmdir()
                (records / path.name).unlink()
    if not execute and not check_only:
        preview.touch(mode=0o600)
    free = shutil.disk_usage(root).free
    print('Free bytes:', free, 'change:', free - before)
    if free < 30 * 1024**3:
        print('WARNING: less than 30 GiB free on backup filesystem', file=sys.stderr)


if __name__ == '__main__':
    os.umask(0o077)
    if len(sys.argv) == 5 and sys.argv[4] == '--reconcile-updates':
        try:
            with checking('reconcile', 'update', '-'):
                reconcile_updates(Path(sys.argv[1]), Path(sys.argv[2]), sys.argv[3])
        except RotationError as error:
            sys.exit(str(error))
        sys.exit(0)
    check_only = sys.argv[5:] == ['--check-only']
    history = None if check_only else os.environ.get('FM2_BACKUP_SUCCESS_FILE')
    if len(sys.argv) not in (5, 6) or (len(sys.argv) == 6 and not check_only):
        sys.exit('Rotation stopped: invalid arguments')
    current = sys.argv[4]
    if not (UPDATE.fullmatch(current) or NIGHTLY.fullmatch(current)):
        sys.exit('Rotation stopped: invalid backup identifier')
    try:
        with checking('setup', current.split('-')[0], current):
            approved = Path(history).read_text().splitlines() if history else ()
            rotate(Path(sys.argv[1]), Path(sys.argv[2]), sys.argv[3], current,
                   os.environ.get('FM2_BACKUP_ROTATION') == 'apply', approved, check_only)
    except RotationError as error:
        sys.exit(str(error))
