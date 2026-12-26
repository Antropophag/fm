"""Compare two disposable MariaDB instances; no host ports, credentials or bind mounts."""
import json
import subprocess
import time
import uuid

IMAGE = 'mariadb:11.4.7-noble'
SEED = """
CREATE TABLE snapshots (
    id INT PRIMARY KEY, payload VARBINARY(1536) NOT NULL
) ENGINE=InnoDB;
INSERT INTO snapshots SELECT seq, REPEAT(SHA2(seq,256),24) FROM seq_1_to_120000;
CREATE TABLE incoming (id INT PRIMARY KEY, expected CHAR(64) NOT NULL) ENGINE=InnoDB;
INSERT INTO incoming SELECT id, SHA2(IF(id % 100 = 0, 'changed', payload),256) FROM snapshots;
"""
CHECK = """
SELECT COUNT(*), SUM(i.expected <> SHA2(s.payload,256)), SUM(OCTET_LENGTH(s.payload))
FROM incoming i STRAIGHT_JOIN snapshots s ON s.id=i.id;
"""
STATUS = """SHOW GLOBAL STATUS WHERE Variable_name IN
('Innodb_buffer_pool_reads','Innodb_buffer_pool_read_requests','Innodb_data_read');"""


def docker(*args):
    return subprocess.check_output(['docker', *args], text=True, timeout=120).strip()


def measure(size):
    name = 'fm-pool-' + uuid.uuid4().hex[:12]
    container = docker('run', '-d', '--name', name, '--network', 'none', '--memory', '1536m',
                       '-e', 'MARIADB_RANDOM_ROOT_PASSWORD=1', '-e', 'MARIADB_DATABASE=bench',
                       '-e', 'MARIADB_USER=bench', '-e', 'MARIADB_PASSWORD=synthetic', IMAGE,
                       f'--innodb-buffer-pool-size={size}M', '--innodb-buffer-pool-dump-at-shutdown=0',
                       '--innodb-buffer-pool-load-at-startup=0', '--query-cache-type=0')
    try:
        def sql(query):
            return docker('exec', container, 'mariadb', '-h127.0.0.1', '-ubench', '-psynthetic', '-BN', 'bench', '-e', query)

        def counters():
            return {k: int(v) for k, v in (line.split() for line in sql(STATUS).splitlines())}

        for _ in range(60):
            if subprocess.run(['docker', 'exec', container, 'healthcheck.sh', '--connect', '--innodb_initialized'],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL, timeout=10).returncode == 0:
                break
            time.sleep(1)
        else:
            raise RuntimeError('MariaDB not ready')
        if int(sql('SELECT @@innodb_buffer_pool_size')) != size * 1024**2:
            raise RuntimeError('Unexpected pool size')
        sql(SEED)
        for n in range(5):
            before = counters()
            start = time.monotonic()
            result = sql(CHECK)
            elapsed = time.monotonic() - start
            after = counters()
            if result.split() != ['120000', '1200', '184320000']:
                raise RuntimeError(result)
            delta = {key: after[key] - before[key] for key in before}
            print(json.dumps(dict(pool_mib=size, warmup=n < 2, seconds=round(elapsed, 3), **delta)), flush=True)
    finally:
        docker('rm', '-fv', container)


if __name__ == '__main__':
    for pool in (128, 512):
        measure(pool)
