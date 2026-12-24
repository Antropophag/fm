"""Probe added and modified test files in separate harness processes, never retry to green."""
import argparse
import json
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


def partition(rows):
    if len(rows) < 2:
        return [rows]
    weights = {}
    for category in sorted({row[0] for row in rows}):
        paths = [path for group, _, path in rows if group == category]
        for path, seconds in ci.timing_weights(category, paths).items():
            weights[path] = seconds * attempts(category, path)
    if len(weights) != len(rows):
        raise ValueError('Duplicate stability path')
    # Avoid a second runner for short probes. Never split a file's history.
    if sum(weights.values()) <= 600:
        return [rows]
    groups = ci.weighted_shards(weights, 2)
    # A second DB setup costs minutes. Don't pay it for a trivial tail.
    if min(sum(weights[path] for path in group) for group in groups) < 120:
        return [rows]
    by_path = {row[2]: row for row in rows}
    return [[by_path[path] for path in group] for group in groups]


def matrix(groups):
    return [{'index': index, 'count': len(group),
             'db': any(category in ('integration', 'e2e') for category, _, _ in group)}
            for index, group in enumerate(groups, 1)]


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
    mode = parser.add_mutually_exclusive_group()
    mode.add_argument('--plan', action='store_true')
    mode.add_argument('--shard', type=int, choices=(1, 2))
    args = parser.parse_args()
    rows = select(args.base, ci.inventory(), ci.ROOT)
    print(f'Added or modified registered test files: {len(rows)}')
    if args.plan:
        with open(os.environ['GITHUB_OUTPUT'], 'a') as out:
            print('matrix=' + json.dumps({'include': matrix(partition(rows))}), file=out)
        return 0
    if args.shard:
        groups = partition(rows)
        if args.shard > len(groups):
            parser.error('Shard outside stability plan')
        rows = groups[args.shard - 1]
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
