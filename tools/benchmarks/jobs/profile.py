"""Bounded read-only sampling via Portainer. No container environment or job payloads in the output."""
import argparse
import hashlib
import http.client
import json
import os
from pathlib import Path
import ssl
import time
from urllib.parse import urlsplit


# Read the host counters separately: during backup the application can be stopped.
HOST = ['sh', '-ec', "head -1 /proc/stat; grep -E '^(MemAvailable|SwapFree):' /proc/meminfo; grep -E '^pswp(in|out) ' /proc/vmstat"]
SQL = r'''
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$db = new mysqli(getenv('FMONITOR_DB_HOST'),getenv('FMONITOR_DB_USER'),getenv('FMONITOR_DB_PASSWORD'),
    getenv('FMONITOR_DB_NAME'), (int)getenv('FMONITOR_DB_PORT'));
$p = getenv('FMONITOR_PROCESS_TABLE_PREFIX');
if (!preg_match('/^[A-Za-z0-9_]{0,25}$/D', $p)) exit(1);
$db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
$status = $db->query("SHOW GLOBAL STATUS WHERE Variable_name IN
    ('Uptime','Questions','Com_begin','Com_commit','Com_rollback','Slow_queries','Innodb_buffer_pool_reads',
     'Innodb_buffer_pool_read_requests','Innodb_data_reads','Innodb_data_writes','Threads_running')");
$result = array_map('intval', array_column($status->fetch_all(),1,0));
$result['lastEvent'] = (int)$db->query("SELECT MAX(event_id) FROM `{$p}fm2_job_events`")->fetch_column();
$result['active'] = $db->query("SELECT DISTINCT job_type FROM `{$p}fm2_jobs` WHERE status='leased' LIMIT 30")->fetch_all();
echo json_encode($result, JSON_THROW_ON_ERROR);
'''


class Portainer:
    def __init__(self, config, pin):
        self.config = config
        self.url = urlsplit(config['url'])
        if self.url.scheme != 'https' or not self.url.hostname:
            raise ValueError('HTTPS required')
        self.pin = pin.replace(':', '').lower()
        self.token = None
        self.base = '/api/endpoints/%d/docker/' % int(config['endpoint_id'])

    def request(self, path, body=None, raw=False):
        # Private installations can use a self-signed certificate. Pin it before sending credentials.
        ctx = ssl.SSLContext(ssl.PROTOCOL_TLS_CLIENT)
        ctx.check_hostname = False
        ctx.verify_mode = ssl.CERT_NONE
        conn = http.client.HTTPSConnection(self.url.hostname, self.url.port, context=ctx, timeout=8)
        try:
            conn.connect()
            if hashlib.sha256(conn.sock.getpeercert(binary_form=True)).hexdigest() != self.pin:
                raise ssl.SSLError('certificate mismatch')
            headers = {'Content-Type': 'application/json'}
            if self.token:
                headers['Authorization'] = 'Bearer ' + self.token
            conn.request('GET' if body is None else 'POST', path,
                         None if body is None else json.dumps(body), headers)
            response = conn.getresponse()
            if response.status == 401:
                self.token = None
            if not 200 <= response.status < 300:
                raise RuntimeError('HTTP error')
            data = response.read()
            return data.decode() if raw else json.loads(data)
        finally:
            conn.close()

    def execute(self, container, cmd):
        ref = self.request(self.base + 'containers/' + container + '/exec', {
            'AttachStdout': True, 'AttachStderr': True, 'Tty': True, 'Cmd': cmd})
        return self.request(self.base + 'exec/' + ref['Id'] + '/start', {'Detach': False, 'Tty': True}, True)

    def sample(self, project):
        if not self.token:
            self.token = self.request('/api/auth', {k: self.config[k] for k in ('username', 'password')})['jwt']
        containers = {c['Labels']['com.docker.compose.service']: c for c in self.request(self.base+'containers/json')
                      if c['Labels'].get('com.docker.compose.project') == project}
        lines = self.execute(containers['db']['Id'], HOST).splitlines()
        record = {'ts': time.time(), 'cpu': list(map(int, lines[0].split()[1:9])), 'services': {}}
        for line in lines[1:]:
            key, value, *_ = line.split()
            record[key.rstrip(':')] = int(value)
        for role in ('db', 'jobs-worker', 'jobs-scheduler', 'jobs-mail', 'php'):
            if role not in containers:
                continue
            cid = containers[role]['Id']
            try:
                stats = self.request(self.base + 'containers/' + cid + '/stats?stream=false&one-shot=true')
                record['services'][role] = [cid[:12], stats['cpu_stats']['cpu_usage']['total_usage'],
                                            stats['memory_stats']['usage']]
                if role == 'jobs-worker':
                    record['sql'] = json.loads(self.execute(cid, ['php', '-r', SQL]))
            except Exception as error:
                record.setdefault('errors', {})[role] = type(error).__name__
        return record


def main():
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument('--config', required=True, type=Path)
    parser.add_argument('--pin', required=True, help='trusted certificate SHA-256')
    parser.add_argument('--project', required=True)
    parser.add_argument('--output', type=Path, required=True)
    parser.add_argument('--minutes', type=int, default=1440)
    args = parser.parse_args()
    if not 0 <= args.minutes <= 1440 or args.config.stat().st_mode & 0o077:
        parser.error('require 0..1440 minutes and private credentials (0600)')
    os.umask(0o077)
    api = Portainer(json.loads(args.config.read_text())['portainer'], args.pin)
    end = time.time() + args.minutes * 60
    with args.output.open('x', buffering=1) as out:
        while True:
            start = time.time()
            try:
                record = api.sample(args.project)
            except Exception as error:
                record = {'ts': start, 'error': type(error).__name__}
            print(json.dumps(record, separators=(',', ':')), file=out)
            if start >= end:
                break
            time.sleep(max(0, min(start + 60, end) - time.time()))


if __name__ == '__main__':
    main()
