"""Advisory only. Never return an admission decision or use installation credentials."""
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
    memory = int(re.search(r'^MemAvailable:\s+(\d+) kB$', Path('/proc/meminfo').read_text(), re.M)[1])
    disk = int(docker('run', '--network=none', *LIMITS, '--memory=64m', '--entrypoint=df', old,
                      '-Pk', '/tmp', deadline=deadline).splitlines()[-1].split()[3])
    cpus = len(os.sched_getaffinity(0))
    load = os.getloadavg()[0]
    print(f'Pair resources available_mib={memory//1024} disk_mib={disk//1024} cpus={cpus} load1={load:.2f}', flush=True)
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
    except (OSError, ValueError, TypeError, IndexError, subprocess.CalledProcessError):
        result = 'unverified'
    scope = 'report-filter' if sys.argv[4:] == ['report-filter'] else 'uncovered'
    print(f'Pair observation queue-report-v1={result} scope={scope} elapsed={time.monotonic()-start:.1f}s admission=unchanged')
