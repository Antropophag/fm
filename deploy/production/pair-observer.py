"""Run the isolated v2 probe. Only hybrid.sh determines scope and admission."""
import os
from pathlib import Path
import re
import secrets
import signal
import subprocess
import sys
import time


PROBE = Path(__file__).with_name('pair-probe.php')
LIMITS = ['--pull=never', '--rm', '--cpus=0.5', '--pids-limit=96', '--read-only',
          '--cap-drop=ALL', '--security-opt=no-new-privileges', '--log-driver=none']


def docker(*args, deadline, data=b''):
    remaining = deadline - time.monotonic()
    if remaining <= 0:
        raise TimeoutError
    return subprocess.run(['docker', *args], input=data, stdout=subprocess.PIPE,
                          stderr=subprocess.DEVNULL, check=True, timeout=remaining).stdout.strip()


def capacity(memory, disk, cpus, load):
    return memory >= 2 * 1024**2 and disk >= 2 * 1024**2 and cpus >= 2 and 0 <= load < cpus * 0.75


def observe(old, new, database, deadline):
    if old == new or not all(re.fullmatch(r'sha256:[0-9a-f]{64}', image) for image in (old, new, database)):
        return 'invalid-images'
    # Measure Docker's host (including the Linux VM on Docker Desktop).
    metrics = docker('run', '--network=none', *LIMITS, '--memory=64m', '--entrypoint=sh', old,
                     '-ec', '''awk '/^MemAvailable:/ {print $2}' /proc/meminfo
                     df -Pk /tmp | awk 'END {print $4}'
                     getconf _NPROCESSORS_ONLN
                     cut -d' ' -f1 /proc/loadavg''', deadline=deadline).split()
    memory, disk, cpus, load = int(metrics[0]), int(metrics[1]), int(metrics[2]), float(metrics[3])
    if hasattr(os, 'sched_getaffinity'):
        cpus = min(cpus, len(os.sched_getaffinity(0)))
    print(f'Pair resources available_mib={memory//1024} disk_mib={disk//1024} cpus={cpus} load1={load:.2f}', flush=True, file=sys.stderr)
    if not capacity(memory, disk, cpus, load):
        return 'capacity'
    return drill(old, new, database, deadline)


def drill(old, new, database, deadline):
    name = 'fm-pair-' + secrets.token_hex(16)
    cli = name + '-cli'
    # The DB has only loopback. Each short-lived PHP process joins that same
    # network namespace, not a production bridge. All writable data is tmpfs.
    try:
        db = docker('run', '-d', '--name', name, *LIMITS, '--network=none', '--user=mysql',
                    '--memory=512m', '--memory-swap=512m', '--tmpfs=/var/lib/mysql:size=320m,mode=1777',
                    '--tmpfs=/run/mysqld:size=1m,mode=1777', '--tmpfs=/tmp:size=16m,mode=1777',
                    '-e', 'MARIADB_RANDOM_ROOT_PASSWORD=1', '-e', 'MARIADB_DATABASE=probe',
                    '-e', 'MARIADB_USER=probe', '-e', 'MARIADB_PASSWORD=synthetic',
                    '--entrypoint=/usr/bin/timeout', database, '-k', '5', '170', 'docker-entrypoint.sh', 'mariadbd',
                    '--innodb-buffer-pool-size=64M', '--max-connections=12', '--bind-address=127.0.0.1',
                    deadline=deadline).decode('ascii')
        if not re.fullmatch('[a-f0-9]{64}', db):
            return 'database'
        for _ in range(45):
            try:
                docker('exec', db, 'healthcheck.sh', '--connect', '--innodb_initialized', deadline=deadline)
                break
            except subprocess.CalledProcessError:
                time.sleep(1)
        else:
            return 'database'
        source = PROBE.read_bytes()
        for phase, image in [('seed', old), ('switch', new), ('return', old)]:
            output = docker('run', '-i', '--name', cli, *LIMITS, '--network=container:' + db,
                            '--memory=256m', '--memory-swap=256m', '--user=10001:10001',
                            '--tmpfs=/tmp:size=8m,mode=1777', '--entrypoint=/usr/bin/timeout', image,
                            '-k', '2', '30', 'php', '--', phase,
                            deadline=deadline, data=source)
            if output != ('probe:' + phase).encode():
                return 'protocol'
        return 'sample-passed'
    finally:
        # Also covers a lost docker CLI response. Only exact random names from this invocation.
        for container in (cli, name):
            try:
                subprocess.run(['docker', 'rm', '-fv', container], stdout=subprocess.DEVNULL,
                               stderr=subprocess.DEVNULL, timeout=6)
            except subprocess.TimeoutExpired:
                continue
        if docker('ps', '-aq', '--filter', 'name=^/' + name + '(-cli)?$', deadline=time.monotonic()+4):
            raise RuntimeError('cleanup')


def interrupt(*_):
    raise SystemExit(1)


if __name__ == '__main__':
    signal.signal(signal.SIGTERM, interrupt)
    start = time.monotonic()
    try:
        result = observe(*sys.argv[1:4], deadline=start + 160)
    except (TimeoutError, subprocess.TimeoutExpired):
        result = 'timeout'
    except subprocess.CalledProcessError as error:
        result = 'report-filter-mismatch' if error.returncode == 22 else 'unverified'
    except (OSError, ValueError, TypeError, IndexError):
        result = 'unverified'
    print(f'Pair contracts v2={result} elapsed={time.monotonic()-start:.1f}s', file=sys.stderr)
    if result != 'sample-passed':
        sys.exit(1)
    print('Pair report-filter: 16 combinations, explicit and omitted flags, invalid input checked', file=sys.stderr)
    print('verified-v2', *sys.argv[1:4])
