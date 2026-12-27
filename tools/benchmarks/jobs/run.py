"""Disposable FMonitor jobs benchmark. Each stdout line is a complete JSON sample."""
import argparse
import concurrent.futures
import datetime as dt
import json
import os
from pathlib import Path
import secrets
import subprocess
import time

ROOT = Path(__file__).resolve().parent
PROJECT = 'fm-bench-' + secrets.token_hex(6)
COMPOSE = ['docker', 'compose', '--env-file', '/dev/null', '-p', PROJECT, '-f', str(ROOT / 'compose.yaml')]


def run(*args, timeout=120):
    return subprocess.check_output(args, timeout=timeout, text=True).strip()


def timings(events, original):
    jobs = {}
    for e in events:
        key = e['job_id']
        kind = e['event_type']
        if kind == 'created':
            jobs[key] = {'type': e['job_type'], 'attempts': [], 'created': e['created_at_utc'],
                         'due': original.get(key, e['available_at_utc'])}
        job = jobs[key]
        if kind == 'claimed':
            started = dt.datetime.fromisoformat(e['occurred_at_utc'])
            ready = max(dt.datetime.fromisoformat(job['created']), dt.datetime.fromisoformat(job['due']))
            if not job['attempts']:
                job['first_wait_s'] = (started - ready).total_seconds()
                if job['first_wait_s'] < 0:
                    raise ValueError('claim before availability')
            job['attempts'].append({'attempt': int(e['attempt']), 'claim': e['occurred_at_utc'], 'worker': e['worker_id']})
        elif kind in ('retry_scheduled', 'completed', 'dead', 'expired'):
            if kind == 'retry_scheduled' and key not in original:
                raise ValueError('missing initial availability for retry')
            attempt = job['attempts'][-1]
            end = dt.datetime.fromisoformat(e['occurred_at_utc'])
            attempt.update(outcome=kind, elapsed_s=(end - dt.datetime.fromisoformat(attempt['claim'])).total_seconds())
            if kind == 'completed':
                job['first_claim_to_completion_s'] = (end - dt.datetime.fromisoformat(job['attempts'][0]['claim'])).total_seconds()
    return list(jobs.values())


def sample(containers):
    def counters(item):
        role, cid = item
        cmd = 'cat /sys/fs/cgroup/cpu.stat /sys/fs/cgroup/memory.current'
        if role == 'db':
            cmd += '''; mariadb -ubench -psynthetic -BN -e "SHOW GLOBAL STATUS WHERE Variable_name IN ('Questions','Com_select','Com_commit','Com_rollback','Handler_read_next')"'''
        lines = run('docker', 'exec', cid, 'sh', '-ec', cmd).splitlines()
        values = dict(line.split() for line in lines if len(line.split()) == 2)
        ram, = [int(line) for line in lines if line.isdigit()]
        sql = {k: int(v) for k, v in values.items() if k[0].isupper()}
        return role, (int(values['usage_usec']), ram, sql, time.monotonic())
    with concurrent.futures.ThreadPoolExecutor(3) as pool:
        return dict(pool.map(counters, containers.items()))


def measure(containers, case, hours, seconds):
    prefix = 'b' + secrets.token_hex(4) + '_'
    split = case in ('split', 'dual-idle', 'latency')

    def php(role, start=0, last=0):
        target = 'worker' if role in ('worker', 'mail') else 'scheduler'
        env = []
        if split and target == 'worker':
            claim_role = 'mail' if role == 'mail' else 'non-mail'
            env = ['-e', 'FMONITOR_JOBS_MODE=split', '-e', f'FMONITOR_JOBS_WORKER_ROLE={claim_role}']
        return run('docker', 'exec', *env, containers[target], 'php',
                   'tools/benchmarks/jobs/scenario.php', role, prefix, case, str(hours), str(seconds),
                   str(start), str(last), timeout=seconds + 120)

    slots, last = json.loads(php('seed'))
    start = int(time.time()) + 4
    roles = ['scheduler', 'worker'] + (['mail'] if split else [])
    with concurrent.futures.ThreadPoolExecutor(len(roles)) as pool:
        processes = [pool.submit(php, role, start) for role in roles]
        # Allow three concurrent docker exec calls to finish before the first poll.
        time.sleep(max(0, start - time.time() - 1))
        before = sample(containers)
        if time.time() >= start:
            raise RuntimeError('late baseline; repeat on a quieter host')
        outputs = [process.result() for process in processes]
        original = json.loads(outputs[1]) or {}
        after = sample(containers)
    results = timings(json.loads(php('report', last=last)), original)
    if case == 'hour' and [job['type'] for job in results] != ['erp.equipment-facts.sync']:
        raise RuntimeError(f'unexpected hourly jobs: {results}')
    expected = {'idle': [], 'dual-idle': [], 'hour': [1], 'long': [1, 1, 2],
                'blocked': [1, 1], 'split': [1, 1], 'latency': [1] * 40}[case]
    if sorted(len(j['attempts']) for j in results) != expected or any('first_claim_to_completion_s' not in j for j in results):
        raise RuntimeError(f'incomplete scenario: {results}')
    if case in ('blocked', 'split'):
        erp, mail = results
        erp_attempt, mail_attempt = erp['attempts'][0], mail['attempts'][0]
        owners = (erp_attempt['worker'], mail_attempt['worker'])
        expected_owners = ('non-mail:bench', 'mail:bench') if case == 'split' else ('worker:bench', 'worker:bench')
        deliveries = run('docker', 'exec', containers['worker'], 'cat', f'/tmp/{prefix}deliveries')
        if owners != expected_owners or deliveries != 'sent':
            raise RuntimeError(f'unexpected ownership or delivery count: {owners}, {deliveries!r}')
        started = dt.datetime.fromisoformat(erp_attempt['claim'])
        finished = started + dt.timedelta(seconds=erp_attempt['elapsed_s'])
        ready = dt.datetime.fromisoformat(mail['due'])
        claimed = dt.datetime.fromisoformat(mail_attempt['claim'])
        if not started < ready < finished or (claimed < finished) != (case == 'split'):
            raise RuntimeError(f'unexpected queue timeline: {results}')
        if case == 'split' and mail['first_wait_s'] >= 10:
            raise RuntimeError('mail waited at least ten seconds')
    report = {'scenario': case, 'prior_hours': hours, 'slots_after_warmup': slots,
              'run_s': seconds, 'jobs': results, 'containers': {}}
    if case == 'latency':
        report['first_wait_p95_s'] = {}
        for kind, owner in [('outbox.dispatch', 'mail:bench'), ('erp.equipment-facts.sync', 'non-mail:bench')]:
            waits = sorted(j['first_wait_s'] for j in results if j['type'] == kind and j['attempts'][0]['worker'] == owner)
            if len(waits) != 20:
                raise RuntimeError(f'unexpected job count or worker for {kind}')
            report['first_wait_p95_s'][kind] = waits[18]  # nearest rank, 19th of 20
    for role, (cpu, ram, sql, timestamp) in after.items():
        old_cpu, old_ram, old_sql, old_timestamp = before[role]
        elapsed = timestamp - old_timestamp
        report['containers'][role] = {'window_s': elapsed, 'cpu_core_pct': (cpu - old_cpu) / elapsed / 10000,
                                      'memory_bytes': ram, 'memory_delta_bytes': ram - old_ram}
        if role == 'db':
            report['db_delta'] = {k: v - old_sql[k] for k, v in sql.items()}
            report['db_per_s'] = {k: n / elapsed for k, n in report['db_delta'].items()}
    print(json.dumps(report), flush=True)


def main():
    parser = argparse.ArgumentParser()
    parser.add_argument('--hours', nargs='+', type=int, default=[0, 24])
    parser.add_argument('--cases', nargs='+', choices=['idle', 'dual-idle', 'hour', 'long', 'blocked', 'split', 'latency'],
                        default=['idle', 'hour', 'long'])
    parser.add_argument('--seconds', type=int, default=15)
    args = parser.parse_args()
    if not 6 <= args.seconds <= 300 or not all(0 <= n <= 8760 for n in args.hours):
        parser.error('seconds: 6..300; history hours: 0..8760')
    try:
        if not os.getenv('BENCH_PHP_IMAGE'):
            run(*COMPOSE, 'build', 'scheduler', timeout=600)
        run(*COMPOSE, 'up', '--no-build', '-d')
        containers = {r: run(*COMPOSE, 'ps', '-q', r) for r in ('db', 'scheduler', 'worker')}
        run('docker', 'exec', containers['db'], 'sh', '-c',
            'until mariadb -h127.0.0.1 -ubench -psynthetic bench -e "SELECT 1" 2>/dev/null; do sleep 1; done', timeout=60)
        for hours in args.hours:
            for case in args.cases:
                minimum = {'long': 75, 'blocked': 17, 'split': 17, 'latency': 72}.get(case, 0)
                measure(containers, case, hours, max(minimum, args.seconds))
    finally:
        run(*COMPOSE, 'down', '-v')


if __name__ == '__main__':
    main()
