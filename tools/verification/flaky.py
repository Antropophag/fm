"""Probe added and modified test files in separate harness processes, never retry to green."""
import argparse
import os
from pathlib import Path
import re
import subprocess
import sys

import ci


def select(base, rows, root):
    paths = subprocess.check_output([
        'git', 'diff', '--name-only', '-z', '--diff-filter=AM', '--no-renames',
        '--end-of-options', f'{base}...HEAD', '--',
    ], cwd=root)
    changed = set(os.fsdecode(paths).split('\0'))
    return [row for row in rows if row[2] in changed]


def attempts(category, path):
    if re.search(r'\b(concurrency|parallel|race)\b', Path(path).stem.replace('_', ' ').lower()):
        return 10
    return 5 if category == 'unit' else 3


def repeat(rows):
    for category, runtime, path in rows:
        count = attempts(category, path)
        history = ''
        for number in range(1, count + 1):
            print(f'STABILITY {path} attempt={number}/{count}', flush=True)
            result = ci.harness_run([runtime, path], os.environ.copy())
            passed = result['outcome'] == 'GREEN' and result['exit_code'] == 0
            history += 'P' if passed else 'F'
            if not passed:
                print(f'REGRESSION_FAILURE: {path} attempt={number}', file=sys.stderr)
        status = 'PASSED' if 'F' not in history else 'FAILED' if 'P' not in history else 'FLAKY'
        yield path, status, history


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('base')
    parser.add_argument('--plan', action='store_true')
    args = parser.parse_args()
    rows = select(args.base, ci.inventory(), ci.ROOT)
    print(f'Added or modified registered test files: {len(rows)}')
    if args.plan:
        db = any(category in ('integration', 'e2e') for category, _, _ in rows)
        with open(os.environ['GITHUB_OUTPUT'], 'a') as out:
            print(f'count={len(rows)}', file=out)
            print(f'db={str(db).lower()}', file=out)
        return 0
    failed = False
    for path, status, history in repeat(rows):
        line = f'{status} `{path}` attempts: `{history}`'
        print(line, flush=True)
        if os.environ.get('GITHUB_STEP_SUMMARY'):
            with open(os.environ['GITHUB_STEP_SUMMARY'], 'a') as out:
                print('- ' + line, file=out)
        failed |= status != 'PASSED'
    return int(failed)


if __name__ == '__main__':
    sys.exit(main())
