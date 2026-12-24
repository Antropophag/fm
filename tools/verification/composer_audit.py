"""Compare Composer advisories without loading project plugins or audit exclusions."""
import json
from pathlib import Path
import subprocess
import sys
import tempfile


def findings(report):
    result = set()
    for package, rows in report['advisories'].items() if report['advisories'] else []:
        # Composer preserves numeric indices after filtering, sometimes yielding objects.
        for row in rows.values() if isinstance(rows, dict) else rows:
            result.add((package, row['advisoryId']))
    return result


def audit(lock):
    with tempfile.TemporaryDirectory() as directory:
        root = Path(directory)
        (root / 'composer.json').write_text('{}')
        (root / 'composer.lock').write_bytes(lock)
        process = subprocess.run([
            'composer', '--no-plugins', '--no-scripts', '--no-interaction', 'audit',
            '--locked', '--format=json', '--abandoned=ignore',
        ], cwd=root, stdout=subprocess.PIPE)
        result = findings(json.loads(process.stdout))
        if process.returncode != int(bool(result)):
            raise RuntimeError(f'Unexpected Composer audit exit: {process.returncode}')
        return result


def main(base):
    lock = Path('composer.lock').read_bytes()
    current = audit(lock)
    previous = set()
    if base and current:
        old = subprocess.check_output(['git', 'show', f'{base}:composer.lock'])
        previous = current if old == lock else audit(old)
    for package, advisory in sorted(current):
        print(package, advisory, 'existing' if (package, advisory) in previous else 'detected')
    if current and not base:
        print(f'::warning::{len(current)} Composer advisories on default branch; see audit log')
    return int(bool(base and current - previous))


if __name__ == '__main__':
    sys.exit(main(sys.argv[1]))
