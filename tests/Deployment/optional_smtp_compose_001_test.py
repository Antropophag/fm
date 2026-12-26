#!/usr/bin/env python3
"""OPTIONAL-SMTP-001 S03: actual Compose interpolation, no daemon/resources."""
import json
import os
import pathlib
import subprocess
ROOT=pathlib.Path(__file__).resolve().parents[2]
BASE={'FMONITOR_DB_NAME':'fixture','FMONITOR_DB_USER':'fixture','FMONITOR_DB_PASSWORD':'synthetic-db',
      'FMONITOR_PROCESS_TABLE_PREFIX':'p_','FMONITOR_LEGACY_TABLE_PREFIX':'l_','FMONITOR_SESSION_INSTANCE':'fixture',
      'FMONITOR_YII_COOKIE_VALIDATION_KEY':'k'*64,'FMONITOR_YII_IDENTITY_KEY':'i'*64,
      'FMONITOR_TRUSTED_REQUEST_HOST':'fmonitor.example.test','FMONITOR_TRUSTED_REQUEST_SCHEME':'https',
      'FMONITOR_PUBLIC_BASE_URL':'https://fmonitor.example.test','FMONITOR_RUNTIME_IMAGE':'fmonitor2-runtime:fixture',
      'FMONITOR_DATABASE_IMAGE':'mariadb:11.4','FMONITOR_MIGRATION_DB_USER':'root','FMONITOR_MIGRATION_DB_PASSWORD':'synthetic-root',
      'FMONITOR_HTTP_PORT':'18093','FMONITOR_ERP_HOST':'erp.example.test','FMONITOR_ERP_DATABASE':'erp',
      'FMONITOR_ERP_USER':'reader','FMONITOR_ERP_PASSWORD':'synthetic-erp','FMONITOR_ERP_EQUIPMENT_FACTS_HMAC_KEY':'h'*40,
      'FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS':'5','FMONITOR_ERP_EQUIPMENT_FACTS_MAX_ROWS':'100',
      'FMONITOR_ERP_EQUIPMENT_FACTS_CHUNK_SIZE':'50'}
MAIL={'FMONITOR_SMTP_'+k:v for k,v in {'HOST':'smtp.example.test','USERNAME':'mailer@example.test','PASSWORD':'synthetic-mail',
    'FROM_ADDRESS':'mailer@example.test','PORT':'587','ENCRYPTION':'tls','FROM_NAME':'FMonitor','TIMEOUT_SECONDS':'10','VERIFY_PEER':'true'}.items()}
def render(path, mail, *options, **overrides):
    env={k:v for k,v in os.environ.items() if not k.startswith(('FMONITOR_','COMPOSE_'))}
    env.update(BASE);env.update(mail);env.update(overrides)
    result=subprocess.run(['docker','compose','--env-file','/dev/null','-p','fm2-optional-config',
        '-f',str(ROOT/path),'--profile','jobs',*options,'config','--format','json'],cwd=ROOT,env=env,text=True,capture_output=True,timeout=20)
    assert result.returncode==0, 'SETUP_FAILURE compose rendering '+result.stderr
    return json.loads(result.stdout)['services']

production='deploy/production/compose.yaml'
for path in (production,'deploy/runtime/compose.yaml'):
    for enabled in (False,True):
        mail=dict(MAIL)
        if not enabled:
            for suffix in ('HOST','USERNAME','PASSWORD','FROM_ADDRESS'):mail['FMONITOR_SMTP_'+suffix]=''
        services=render(path,mail)
        if path==production:
            assert 'jobs-mail' not in services
            assert services['jobs-worker']['environment']['FMONITOR_JOBS_WORKER_ROLE']=='all'
            for name in ('php','jobs-worker','jobs-scheduler'):
                assert services[name]['environment']['FMONITOR_JOBS_MODE']=='single'
        for service in ('jobs-worker','jobs-scheduler'):
            config=services[service]['environment']
            assert config.get('FMONITOR_ERP_FACTORY_RUNTIME_CONFIG_FILE') == '/home/fmonitor/.local/state/fmonitor2/factory-number/runtime.json', 'INTENDED_RED persistent factory settings must reach '+service
            for key,value in dict(mail,FMONITOR_PUBLIC_BASE_URL=BASE['FMONITOR_PUBLIC_BASE_URL'],FMONITOR_RUNTIME_ENV='production').items():
                assert config.get(key)==value, 'INTENDED_RED '+path+' '+service+' does not receive '+key
for hybrid in (False,True):
    overlay=['-f',str(ROOT/'deploy/production/hybrid.yaml')] if hybrid else []
    services=render(production,MAIL,*overlay,'--profile','mail',
        FMONITOR_JOBS_MODE='split', FMONITOR_JOBS_WORKER_ROLE='non-mail',
        BLUE_IMAGE='runtime:blue', GREEN_IMAGE='runtime:green', ROUTER_IMAGE='runtime:router',
        FMONITOR_DEPLOY_STATE_DIR='/tmp/fixture')
    roles={'jobs-worker':'non-mail','jobs-mail':'mail'}
    for name in ['php','jobs-worker','jobs-scheduler','jobs-mail']+(['green-php'] if hybrid else []):
        config=services[name]['environment']
        assert config['FMONITOR_JOBS_MODE']=='split'
        assert config.get('FMONITOR_JOBS_WORKER_ROLE')==roles.get(name)
    worker=services['jobs-worker']
    mail_worker=services['jobs-mail']
    assert mail_worker['profiles']==['mail'] and not mail_worker.get('volumes')
    for field in ('image','command','healthcheck','restart'):
        assert mail_worker[field]==worker[field], field
    shared={'FMONITOR_'+key for key in ('DB_HOST','DB_PORT','DB_NAME','DB_USER','DB_PASSWORD',
        'PROCESS_TABLE_PREFIX','SESSION_STATE_ROOT','SESSION_INSTANCE','RUNTIME_ENV','PUBLIC_BASE_URL',
        'PASSWORD_RECOVERY_KEY','PASSWORD_RECOVERY_KEY_ID','JOBS_MODE')}
    expected={key:worker['environment'][key] for key in shared}
    assert mail_worker['environment']==dict(expected,**MAIL,FMONITOR_JOBS_WORKER_ROLE='mail')
print('PASS OPTIONAL-SMTP-001 blank/full SMTP and isolated production mail worker')
