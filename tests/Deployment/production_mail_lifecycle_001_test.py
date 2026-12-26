#!/usr/bin/env python3
"""Disposable Compose drill with real Jobs processes. Optionally pass two local test images."""
from contextlib import nullcontext
from pathlib import Path
import secrets
import sys
import tempfile
import time

from hybrid_live_001_test import MANAGE, ROOT, current_source_images, port, run, write


# Stub external integration checks, not job processes or Compose. Observe the
# Docker inventory independently of the profiles the orchestrator selected.
FIXTURE = '''
qualify_integrations(){ :; }
docker(){
  case " $* " in
    *' --writers-stopped '*|*' restore --bundle '*)
      hybrid_quiet || exit 81
      echo quiet-recovery >&2;;
    *' router nginx -s reload '*)
      if [[ $VERB == update || $VERB == rollback ]]; then
        local services
        services=$(command docker ps --filter "label=com.docker.compose.project=$COMPOSE_PROJECT_NAME" --format '{{.Label "com.docker.compose.service"}}') || exit 82
        if grep -q '^jobs-' <<<"$services"; then exit 83; fi
        echo quiet-switch >&2
      fi;;
  esac
  command docker "$@"
}
main "$@"
'''


def command(config, verb, *args, witness=None, **kwargs):
    cfg = Path(config['FMONITOR_DEPLOY_STATE_DIR'] + '.env')
    write(cfg, config)
    script = MANAGE.read_text().removesuffix('main "$@"\n') + FIXTURE
    result = run('bash', '-c', script, MANAGE, verb, '--env-file', cfg, *args, **kwargs)
    if witness:
        assert witness in result.stderr.splitlines(), (verb, witness)
    return result


def running(config):
    return run('docker', 'ps', '--filter', 'label=com.docker.compose.project='+config['COMPOSE_PROJECT_NAME'],
               '--format', '{{.Label "com.docker.compose.service"}}').stdout.splitlines()


def check_jobs(config, mode):
    command(config, 'status')
    roles = {'jobs-worker': 'all', 'jobs-scheduler': ''}
    if mode == 'split':
        roles.update({'jobs-worker': 'non-mail', 'jobs-mail': 'mail'})
    actual = sorted(name for name in running(config) if name.startswith('jobs-'))
    assert actual == sorted(roles), actual
    image = run('docker', 'image', 'inspect', '--format', '{{.Id}}', config['FMONITOR_RUNTIME_IMAGE']).stdout.strip()
    for service, role in roles.items():
        container = config['COMPOSE_PROJECT_NAME']+'-'+service+'-1'
        status = run('docker', 'inspect', '--format', '{{.Image}} {{.State.Health.Status}} {{.RestartCount}}', container)
        assert status.stdout.strip() == f'{image} healthy 0', (service, status.stdout)
        topology = run('docker', 'exec', container, 'sh', '-c', 'echo "$FMONITOR_JOBS_MODE:$FMONITOR_JOBS_WORKER_ROLE"')
        assert topology.stdout.strip() == f'{mode}:{role}', (service, topology.stdout)


def enqueue_dispatch(config, key, consumer):
    project = config['COMPOSE_PROJECT_NAME']
    run('docker', 'stop', project+'-'+consumer+'-1')
    assert command(config, 'status', ok=False).returncode, 'missing consumer must fail even with a fresh heartbeat'
    run('docker', 'stop', project+'-jobs-scheduler-1')
    # Model a durable transport receipt before queue settlement. The real worker
    # can complete this dispatch by replaying the receipt, without contacting SMTP.
    run('docker', 'exec', project+'-php-1', 'php', '-r', r'''
        require 'app/autoload.php';
        use FMonitor2\Jobs\{JobsRuntimeConfiguration, MariaDbJobsConnection, MariaDbJobsSession,
            MariaDbJobQueue, MariaDbOutbox, OutboxDeliveryHandler};
        $config = JobsRuntimeConfiguration::fromEnvironment();
        $db = MariaDbJobsConnection::open($config);
        $now = (new MariaDbJobsSession($db, $config->prefix()))->now(...);
        $outbox = new MariaDbOutbox($db, $config->prefix());
        $db->begin_transaction();
        $intent = $outbox->append(['eventId'=>$argv[1], 'channel'=>'email', 'template'=>'fixture',
            'version'=>1, 'data'=>['synthetic'=>true]]);
        $db->commit();
        $queue = new MariaDbJobQueue($db, $config->prefix(), registry: ['outbox.dispatch'=>[1]]);
        $payload = ['jobType'=>'outbox.dispatch', 'payloadVersion'=>1, 'payload'=>['intentId'=>$intent['intentId']]];
        $job = $queue->enqueue($payload + ['availableAtUtc'=>$now(), 'idempotencyKey'=>$argv[1],
            'actor'=>['type'=>'system','id'=>'fixture']]);
        $handler = new OutboxDeliveryHandler($outbox, static fn()=>['status'=>'delivered'], $now);
        $handler->handle($payload + ['jobId'=>$job['jobId'], 'attempt'=>1]);
    ''', key)
    assert events(config, key) == ['created:0:']


def events(config, key):
    prefix = config['FMONITOR_PROCESS_TABLE_PREFIX']
    sql = f"""SELECT CONCAT(event_type, ':', e.attempt, ':', COALESCE(e.worker_id,''))
              FROM {prefix}fm2_jobs JOIN {prefix}fm2_job_events e USING(job_id)
              WHERE idempotency_key='{key}' ORDER BY event_id"""
    return run('docker', 'exec', config['COMPOSE_PROJECT_NAME']+'-db-1', 'sh', '-ec',
               'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" mariadb -N "$MARIADB_DATABASE" -e "$1"',
               'sql', sql).stdout.splitlines()


def check_dispatch(config, key, role):
    worker = role+':'+config['FMONITOR_SESSION_INSTANCE']
    deadline = time.monotonic()+15
    while True:
        history = events(config, key)
        if len(history) >= 3 or time.monotonic() >= deadline:
            break
        time.sleep(.25)
    assert history == ['created:0:', 'claimed:1:'+worker, 'completed:1:'+worker], history


def drill(home, images):
    project = 'fm2-prod-mail-'+secrets.token_hex(6)
    state = home/'source'
    backups = home/'backups'
    cfg = home/'source.env'
    run('bash', MANAGE, 'env-init', '--env-file', cfg)
    source = dict(line.split('=', 1) for line in cfg.read_text().splitlines() if line and not line.startswith('#'))
    blue, green = [dict(FMONITOR_RUNTIME_IMAGE=image, FMONITOR_SOURCE_REVISION=run(
        'docker', 'image', 'inspect', '--format', '{{index .Config.Labels "org.opencontainers.image.revision"}}',
        image).stdout.strip()) for image in images]
    source.update(blue, COMPOSE_PROJECT_NAME=project, FMONITOR_IMAGE_MODE='local', FMONITOR_HTTP_PORT=port(),
                  FMONITOR_DEPLOY_STATE_DIR=str(state), FMONITOR_BACKUP_ROOT=str(backups),
                  FMONITOR_TRUSTED_REQUEST_HOST='mail-test.invalid', FMONITOR_PUBLIC_BASE_URL='https://mail-test.invalid',
                  FMONITOR_INITIAL_OWNER_EMAIL='acceptance@shlz.ru', FMONITOR_JOBS_ENABLED='true', FMONITOR_JOBS_MODE='split',
                  FMONITOR_BITRIX_WEBHOOK_URL='https://127.0.0.1/rest/1/synthetic/', FMONITOR_BITRIX_DEPARTMENT_IDS_JSON='[1]',
                  FMONITOR_ERP_HOST='127.0.0.1', FMONITOR_ERP_DATABASE='erp', FMONITOR_ERP_USER='reader',
                  FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS='1',
                  FMONITOR_ERP_PASSWORD=secrets.token_hex(16), FMONITOR_SMTP_HOST='127.0.0.1',
                  FMONITOR_SMTP_USERNAME='mail@example.invalid', FMONITOR_SMTP_FROM_ADDRESS='mail@example.invalid',
                  FMONITOR_SMTP_PASSWORD=secrets.token_hex(16))
    target = dict(source, COMPOSE_PROJECT_NAME=project+'-restore', FMONITOR_DEPLOY_STATE_DIR=str(home/'target'),
                  FMONITOR_DB_PASSWORD=secrets.token_hex(32), FMONITOR_MIGRATION_DB_PASSWORD=secrets.token_hex(32))
    split_key = '11111111-2222-4333-8444-000000000001'
    single_key = '11111111-2222-4333-8444-000000000002'
    try:
        command(source, 'deploy')
        check_jobs(source, 'split')
        enqueue_dispatch(source, split_key, 'jobs-mail')
        command(source, 'start')
        check_jobs(source, 'split')
        check_dispatch(source, split_key, 'mail')
        print('PASS split install, missing mail and restart', flush=True)

        command(source, 'hybrid-enable')
        command(source, 'nightly-backup', witness='quiet-recovery')
        bundle = backups/(state/'nightly').read_text().split()[1]
        assert 'FMONITOR_JOBS_MODE=split' in (bundle/'restore.env').read_text().splitlines()
        check_jobs(source, 'split')
        source.update(green)
        command(source, 'update', witness='quiet-switch')
        check_jobs(source, 'split')
        assert (state/'slots').read_text().split()[:3] == ['2', 'stable', 'green']
        command(source, 'rollback', witness='quiet-switch', EXPECTED_GENERATION='2',
                EXPECTED_SOURCE=green['FMONITOR_SOURCE_REVISION'])
        source.update(blue)
        check_jobs(source, 'split')
        assert (state/'slots').read_text().split()[:3] == ['3', 'stable', 'blue']
        check_dispatch(source, split_key, 'mail')
        print('PASS backup, fast update and rollback with both worker roles', flush=True)

        command(source, 'stop')
        assert sorted(running(source)) == ['db', 'router']
        target['FMONITOR_HTTP_PORT'] = port()  # The source router still owns its port.
        command(target, 'restore', '--backup', bundle, witness='quiet-recovery')
        check_jobs(target, 'split')
        check_dispatch(target, split_key, 'mail')
        # Change the topology with mail still running. The update must discover
        # and stop it even though the pre-split env file omits the mode.
        del target['FMONITOR_JOBS_MODE']
        command(target, 'update', witness='quiet-recovery')
        check_jobs(target, 'single')
        enqueue_dispatch(target, single_key, 'jobs-worker')
        command(target, 'start')
        check_jobs(target, 'single')
        check_dispatch(target, split_key, 'mail')
        check_dispatch(target, single_key, 'worker')
        print('PASS stop, isolated restore and exactly one claim per dispatch across return to single', flush=True)
    finally:
        for config in (target, source):
            run('docker', 'compose', '--env-file', '/dev/null', '-p', config['COMPOSE_PROJECT_NAME'],
                '-f', ROOT/'deploy/production/compose.yaml', '--profile', 'jobs', '--profile', 'mail',
                'down', '--remove-orphans', '--volumes', **config)


if __name__ == '__main__':
    assert len(sys.argv) in (1, 3)
    with tempfile.TemporaryDirectory(prefix='fm-mail-') as tmp:
        with current_source_images() if len(sys.argv) == 1 else nullcontext(sys.argv[1:]) as images:
            drill(Path(tmp).resolve(), images)
