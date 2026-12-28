#!/usr/bin/env python3
"""Disposable Docker drill. Optionally supply two distinct trusted local images."""
from concurrent.futures import ThreadPoolExecutor, wait
from contextlib import contextmanager
import html
from http.client import HTTPResponse
import http.cookiejar
import os
from pathlib import Path
import re
import secrets
import socket
import subprocess
import sys
import tempfile
import threading
import time
import urllib.parse
import urllib.request

ROOT = Path(__file__).resolve().parents[2]
MANAGE = ROOT / 'deploy/production/manage'


def run(*args, ok=True, timeout=360, **extra):
    p = subprocess.run(args, cwd=ROOT, env=dict(os.environ, **extra), capture_output=True,
                       text=True, timeout=timeout)
    if ok and p.returncode:
        raise AssertionError(p.stdout[-600:] + p.stderr[-1300:])
    return p


def port():
    with socket.socket() as sock:
        sock.bind(('127.0.0.1', 0))
        return str(sock.getsockname()[1])


def write(path, config):
    path.write_text(''.join(f'{k}={v}\n' for k, v in config.items()))
    path.chmod(0o600)


def login(config):
    base = config['FMONITOR_PUBLIC_BASE_URL']
    browser = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(http.cookiejar.CookieJar()))
    page = browser.open(base+'/pilot/login', timeout=10).read().decode()
    fields = {'email': config['FMONITOR_INITIAL_OWNER_EMAIL']}
    for password in (None, config['FMONITOR_BOOTSTRAP_SUPERADMIN_PASSWORD']):
        if password:
            fields['password'] = password
        fields['_csrf'] = html.unescape(re.search(r'name="_csrf" value="([^"]+)"', page)[1])
        page = browser.open(base+'/pilot/login', urllib.parse.urlencode(fields).encode(), timeout=10).read().decode()
    return browser


def drill(home, images, admission='automatic'):
    token = secrets.token_hex(6)
    project = 'fm2-prod-test-'+token
    cfg = home/'source.env'
    state = home/'deployment'
    backups = home/'backups'
    http = port()
    base = 'http://127.0.0.1:'+http
    run('bash', MANAGE, 'env-init', '--env-file', cfg)
    config = dict(line.split('=', 1) for line in cfg.read_text().splitlines() if line and not line.startswith('#'))
    config.update(COMPOSE_PROJECT_NAME=project, FMONITOR_IMAGE_MODE='local', FMONITOR_RUNTIME_ENV='production',
                  FMONITOR_HTTP_PORT=http, FMONITOR_JOBS_ENABLED='false',
                  FMONITOR_TRUSTED_REQUEST_HOST='127.0.0.1:'+http, FMONITOR_TRUSTED_REQUEST_SCHEME='http',
                  FMONITOR_PUBLIC_BASE_URL=base, FMONITOR_ALLOW_HTTP='true', FMONITOR_INITIAL_OWNER_EMAIL='acceptance@shlz.ru',
                  FMONITOR_DEPLOY_STATE_DIR=str(state), FMONITOR_BACKUP_ROOT=str(backups))
    for key in config:
        if key.startswith(('FMONITOR_BITRIX_', 'FMONITOR_ERP_', 'FMONITOR_SMTP_')):
            config[key] = ''
    revisions = [run('docker','image','inspect',image,'--format','{{index .Config.Labels "org.opencontainers.image.revision"}}').stdout.strip() for image in images]
    assert len(set(revisions)) == 2

    def select(index):
        config.update(FMONITOR_RUNTIME_IMAGE=images[index], FMONITOR_SOURCE_REVISION=revisions[index])
        write(cfg, config)

    def command(verb, fixture='', *args, **kwargs):
        # Inject doubles into this test process only; no runtime configuration bypass.
        script = MANAGE.read_text().removesuffix('main "$@"\n')
        if fixture:
            script += '\n' + fixture + '\n'
        return run('bash', '-c', script+'\nmain "$@"', MANAGE, verb, '--env-file', cfg, *args, **kwargs)

    select(0)
    compose = ['docker','compose','--env-file','/dev/null','-p',project,'-f',str(ROOT/'deploy/production/compose.yaml')]
    jobs = '''
        eval "$(declare -f hybrid_load | sed '1s/hybrid_load/load_slots/')"
        hybrid_load(){ load_slots; FMONITOR_JOBS_ENABLED=true; }
        dc(){ docker compose --env-file /dev/null -p "$COMPOSE_PROJECT_NAME" -f "$COMPOSE_FILE" \
          -f "$ROOT/deploy/production/hybrid.yaml" -f "$ROOT/tests/Deployment/hybrid-jobs.yaml" \
          --profile jobs --profile mail "$@"; }
    '''

    def private(prefix, script):
        return run('docker', 'exec', project+'-'+prefix+'php-1', 'sh', '-ec',
                   'cd "$FMONITOR_SESSION_STATE_ROOT"; '+script).stdout

    def sql(statement):
        return run('docker', 'exec', project+'-db-1', 'sh', '-ec',
                   'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -N "$MARIADB_DATABASE" -e "$1"',
                   'sql', statement).stdout.strip()

    try:
        command('deploy')
        print('deployed', flush=True)
        collision = command('hybrid-enable', '''
            hybrid_start(){
                dc up -d --wait php web || return 1
                local holder
                holder=$(docker run --rm -d -p "127.0.0.1:$FMONITOR_HTTP_PORT:8080" "$BLUE_IMAGE" sleep 60) || return 1
                if dc up -d router; then docker rm -f "$holder"; return 0; fi
                docker rm -f "$holder"; echo port-rejected; return 1
            }
        ''', ok=False)
        assert collision.returncode and 'port-rejected' in collision.stdout, collision.stderr[-500:]
        assert not (state/'slots').exists()
        command('status')
        command('hybrid-enable')
        command('status')
        print('enabled', flush=True)
        # Same-build releases must not invalidate even briefly the live marker.
        command('status', '''
          status_cmd(){
            hybrid_load; COMPATIBILITY=automatic; NEXT=$PREFIX
            before=$(dc exec -T php sh -ec 'stat -c "%i:%Y" "$FMONITOR_SESSION_STATE_ROOT"/runtime-startup-readiness-*.json')
            hybrid_candidate_ready same same
            after=$(dc exec -T php sh -ec 'stat -c "%i:%Y" "$FMONITOR_SESSION_STATE_ROOT"/runtime-startup-readiness-*.json')
            test "$before" = "$after"; hybrid_health
          }
        ''')
        browser = login(config)
        url = base+'/pilot/admin/users'
        assert browser.open(url, timeout=10).url == url
        initial = (state/'slots').read_bytes()
        command('update')
        assert (state/'slots').read_bytes() == initial
        route = state/'route'/'active.conf'
        correct = route.read_bytes()
        route.write_text('set $backend green-web;\n')
        assert command('update', ok=False).returncode == 64
        route.write_bytes(correct)
        assert not (state/'compatible-sources').exists()
        run('make', '--no-print-directory', 'nightly-backup', 'ENV_FILE='+str(cfg))
        proof = state/'nightly'
        nightly = backups/proof.read_text().split()[1]
        assert (nightly/'runtime'/'state.tar').is_file()
        print('nightly verified', flush=True)
        command('start', jobs)
        # Reproduce an external proxy still targeting the address now held by
        # the worker. Only the transport and the disposable site's address differ.
        def address(service):
            return run('docker', 'inspect', '--format', '{{range .NetworkSettings.Networks}}{{.IPAddress}}{{end}}',
                       project+'-'+service+'-1').stdout.strip()

        upstream = address('jobs-worker')
        assert upstream and upstream != address('router')
        route_fixture = jobs + '''
          public_route_config(){ export FMONITOR_ROUTER_IPV4="$TEST_UPSTREAM"; }
          dc(){ docker compose --env-file /dev/null -p "$COMPOSE_PROJECT_NAME" -f "$COMPOSE_FILE" \
            -f "$ROOT/deploy/production/hybrid.yaml" -f "$ROOT/tests/Deployment/hybrid-jobs.yaml" \
            -f "$ROOT/deploy/production/router-ip.yaml" --profile jobs --profile mail "$@"; }
          curl(){
            if [[ $1 != -q ]]; then command curl "$@"; return; fi
            dc exec -T php curl -s --max-time 3 -i -w '\\n%{http_code}' -H "Host: $FMONITOR_TRUSTED_REQUEST_HOST" \
              "http://$TEST_UPSTREAM:8080/health/ready" || printf '\\n502'
          }
        '''
        command('public-check', route_fixture, TEST_UPSTREAM=upstream)
        assert address('router') == upstream and address('jobs-worker') != upstream
        assert not (state/'public-route.attempt').exists()
        assert 'public-recovered' in (state/'history').read_text()
        command('public-check', route_fixture, TEST_UPSTREAM=upstream)
        assert (state/'history').read_text().count('public-recovered') == 1
        print('public route recovered from worker conflict', flush=True)
        private('', 'test ! -e overlap; touch worker.pending scheduler.pending')
        stop = threading.Event()
        samples, errors = [], []

        def load():
            while not stop.is_set():
                try:
                    with urllib.request.urlopen(base+'/health/ready', timeout=4) as response:
                        samples.append(response.headers['X-FM-Slot'])
                except Exception as error:
                    errors.append(type(error).__name__)
                stop.wait(.15)

        thread = threading.Thread(target=load)
        thread.start()
        start = time.monotonic()
        try:
            for index in (1, 0):
                select(index)
                with socket.create_connection(('127.0.0.1', int(http)), timeout=60) as slow:
                    # Keep one request active across the reload, not idle for the
                    # duration of image checks (nginx client_body_timeout is 60s).
                    remaining = 128
                    slow.sendall(f'GET /health/ready HTTP/1.1\r\nHost: 127.0.0.1:{http}\r\nContent-Length: {remaining}\r\nConnection: close\r\n\r\na'.encode())
                    remaining -= 1
                    with ThreadPoolExecutor(max_workers=1) as pool:
                        update = pool.submit(command, 'update', jobs)
                        while not wait([update], timeout=5).done:
                            assert remaining > 1, 'update exceeded streaming request budget'
                            slow.sendall(b'a')
                            remaining -= 1
                        update.result()
                    slow.sendall(b'b' * remaining)
                    with HTTPResponse(slow) as response:
                        response.begin()
                        assert response.status == 200, response.status
                        assert response.getheader('X-FM-Slot') == ('web' if index == 1 else 'green-web')
                        assert response.read(), 'empty readiness response'
                command('status', jobs)
                assert browser.open(url, timeout=10).url == url
        finally:
            stop.set(); thread.join()
        print('elapsed', round(time.monotonic()-start, 2), 'requests', len(samples), 'errors', len(errors), flush=True)
        assert set(samples) == {'web','green-web'} and not errors
        assert (state/'history').read_text().count('mode=fast,compatibility=' + admission) == 2
        run(*compose, '--profile','jobs','stop','jobs-scheduler','jobs-worker', **config)
        assert sorted(private('', 'test ! -e overlap; cat consumed').splitlines()) == ['scheduler', 'worker']
        assert sorted(private('', 'cat starts').splitlines()) == ['scheduler']*3 + ['worker']*4
        private('', 'rm starts consumed scheduler.taken worker.taken; echo retained > artifacts/hybrid-test')
        sql('CREATE TABLE hybrid_test (seq INT PRIMARY KEY); INSERT INTO hybrid_test VALUES (1)')
        assert command('rollback', ':', ok=False, EXPECTED_SOURCE=revisions[0], EXPECTED_GENERATION='1').returncode
        command('rollback', ':', EXPECTED_SOURCE=revisions[0], EXPECTED_GENERATION='3')
        select(1)
        command('status')
        assert browser.open(url, timeout=10).url == url
        assert private('green-', 'cat artifacts/hybrid-test').strip() == 'retained'
        assert sql('SELECT seq FROM hybrid_test') == '1'
        select(0)
        fail_after_write = '''
          hybrid_jobs(){
            if [[ $FMONITOR_SOURCE_REVISION == "$BAD_SOURCE" ]]; then
              dc exec -T php sh -ec 'echo new >> "$FMONITOR_ARTIFACT_STORAGE_ROOT/hybrid-test"' || exit 78
              dc exec -T db sh -ec 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb "$MARIADB_DATABASE" -e "INSERT INTO hybrid_test VALUES (2)"' || exit 78
              return 1
            fi
          }
        '''
        assert command('update', fail_after_write, ok=False, BAD_SOURCE=revisions[0]).returncode == 1
        select(1)
        command('status')
        assert browser.open(url, timeout=10).url == url
        assert private('green-', 'cat artifacts/hybrid-test').splitlines() == ['retained', 'new']
        assert sql('SELECT seq FROM hybrid_test ORDER BY seq').splitlines() == ['1','2']
        sql('DROP TABLE hybrid_test')
        private('green-', 'rm artifacts/hybrid-test')
        print('rollback passed', flush=True)
        select(0)
        assert command('update', 'hybrid_attest(){ return 1; }', ok=False).returncode
        select(1)
        command('status')
        select(0)
        interrupted = command('update', 'hybrid_stop_jobs(){ exit 76; }', ok=False)
        assert interrupted.returncode == 76
        select(1)
        command('resume-update', ':')
        command('status')
        select(0)
        interrupted = command('update', 'hybrid_jobs(){ exit 77; }', ok=False)
        assert interrupted.returncode == 77
        select(1)
        command('resume-update', ':')
        command('resume-update')
        command('status')
        print('resume passed', flush=True)
        command('stop')
        command('start')
        bundle = backups/'acceptance'
        writer = run(*compose, '--profile','deployment','run','--rm','-d','--no-deps','--entrypoint','sleep','prepare','120', **config).stdout.strip()
        try:
            assert command('backup', '', '--backup', bundle, ok=False).returncode
            assert not bundle.exists()
            command('status')
        finally:
            run('docker','rm','-f',writer)
        command('backup', '', '--backup', bundle)
        target = home/'target.env'
        tp = port()
        restored = dict(config, FMONITOR_RUNTIME_IMAGE=images[0], FMONITOR_SOURCE_REVISION=revisions[0],
                        COMPOSE_PROJECT_NAME=project+'-restore', FMONITOR_HTTP_PORT=tp,
                        FMONITOR_TRUSTED_REQUEST_HOST='127.0.0.1:'+tp, FMONITOR_PUBLIC_BASE_URL='http://127.0.0.1:'+tp,
                        FMONITOR_DEPLOY_STATE_DIR=str(home/'target'), FMONITOR_DB_PASSWORD=secrets.token_hex(32),
                        FMONITOR_MIGRATION_DB_PASSWORD=secrets.token_hex(32))
        write(target, restored)
        try:
            run('bash', MANAGE, 'restore', '--env-file', target, '--backup', nightly)
            run('bash', MANAGE, 'status', '--env-file', target)
            login(restored)
        finally:
            run(*[restored['COMPOSE_PROJECT_NAME'] if a == project else a for a in compose],
                '--profile','jobs','down','--remove-orphans','-v', **restored)
        print('restore passed', flush=True)
        select(0)
        # A once-valid receipt must not admit a subsequently damaged archive.
        with (nightly/'runtime'/'state.tar').open('ab') as archive:
            archive.write(b'corrupt')
        failure = command('update', 'provision(){ return 1; }', ok=False)
        assert not proof.exists()
        assert any(backups.glob('update-*/runtime/manifest.json'))
        assert failure.returncode and 'state=failed' in (state/'installed').read_text()
        command('resume-update')
        command('status')
        assert 'mode=maintenance,compatibility=' + admission in (state/'history').read_text()
        assert config['FMONITOR_DB_PASSWORD'] not in (state/'history').read_text()
        print('maintenance recovery passed', flush=True)
    finally:
        run(*compose,'--profile','jobs','down','--remove-orphans','-v', **config)


def check_observer(images):
    import runpy
    observer = runpy.run_path(str(ROOT / 'deploy/production/pair-observer.py'))
    ids = run('docker', 'image', 'inspect', '--format', '{{.Id}}', *images, 'mariadb:11.4.7-noble').stdout.splitlines()
    assert observer['drill'](*ids, deadline=time.monotonic() + 160) == 'sample-passed'
    print('pair contracts v2 passed', flush=True)


def check_fingerprints(images):
    reader = (ROOT/'deploy/production/compatibility.php').read_bytes()

    def fingerprint(image, change=':'):
        result = subprocess.run(['docker','run','--rm','--network','none','--user','0:0','-i',
                                 '--entrypoint','sh',image,'-ec',change+'; exec php -n -- --groups'],
                                input=reader, capture_output=True, timeout=60, check=True)
        assert re.fullmatch(rb'[0-9a-f]{64}(:[0-9a-f]{64}){9}\n', result.stdout), result.stderr[-250:]
        return result.stdout.strip().split(b':')

    base = fingerprint(images[0])
    candidate = fingerprint(images[1])
    assert base[0] != candidate[0] and base[-1] == candidate[-1]
    assert all(base[index] != candidate[index] for index in (2, 3, 8))  # views, JS, report filter
    assert base == fingerprint(images[0], 'echo style >> public/help/guide.css')
    for change in ['rm public/help/guide.css', 'echo change >> public/help/guide.js',
                   'sed -i s/X-FMonitor-Search/X-Other/g app/YiiRuntime/Assets/search-suggestions.js',
                   'sed -i s/textContent/innerHTML/g app/YiiRuntime/Assets/template-offer.js',
                   'sed -i s@/pilot/otiz@/other@g app/YiiRuntime/Views/otiz.php',
                   'sed -i s/12500/12499/ app/Otiz/OtizCalculationReportFilter.php',
                   'echo change >> app/Jobs/JobWorkerProcess.php', 'echo change >> composer.lock',
                   'echo change >> app/RuntimeRestore/RuntimeRecovery.php',
                   'echo change >> app/InstallationProcess/ProductionPilotMigrationCatalogue.php',
                   'sed -i s/password/email/g app/YiiRuntime/Views/forgot-password.php']:
        changed = fingerprint(images[0], change)
        assert base[0] != changed[0] and base[-1] != changed[-1], change


@contextmanager
def current_source_images():
    token = secrets.token_hex(6)
    images = [f'fmonitor2-runtime:hybrid-{token}-{slot}' for slot in ('blue', 'green')]
    source = run('git', 'rev-parse', 'HEAD').stdout.strip()
    try:
        run('docker', 'build', '-t', images[0], '-f', 'deploy/runtime/Dockerfile',
            '--build-arg', 'FMONITOR_SOURCE_REVISION='+source, '.', timeout=900)
        run('docker', 'build', '--network', 'none', '-t', images[1], '-f', 'tests/Deployment/hybrid-fixture.Dockerfile',
            '--build-arg', 'BASE='+images[0], '--build-arg', 'PAIR_FIXTURE=yes',
            '--build-arg', 'FIXTURE_REVISION='+secrets.token_hex(20), '.')
        yield images
    finally:
        run('docker', 'image', 'rm', *reversed(images), ok=False)


if __name__ == '__main__':
    assert len(sys.argv) in (1, 3)
    with tempfile.TemporaryDirectory(prefix='fm-hybrid-') as tmp:
        if len(sys.argv) == 3:
            drill(Path(tmp).resolve(), sys.argv[1:])
        else:
            with current_source_images() as images:
                check_fingerprints(images)
                check_observer(images)
                drill(Path(tmp).resolve(), images, 'verified-v2')
