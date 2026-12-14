<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\InstallationProcess\{FactoryNumberDailyApplication,FactoryNumberDailySchemaMigration,MariaDbFactoryNumberDailyStore};

$f=new FactoryNumberReconciliationFixture(false);
try{
    FactoryNumberDailySchemaMigration::apply($f->web->db,$f->web->p);$run=$f::id(31);assertSameValue('applied',$f->publisher->publish($f->scope,$run,0,$f->input)['status'],'publication committed before daily receipt');
    $sourceCalls=0;$prepareCalls=0;$clock=static fn():string=>'2026-12-14T10:00:00.000000Z';$app=new FactoryNumberDailyApplication(new MariaDbFactoryNumberDailyStore($f->web->db,$f->web->p),static function()use(&$sourceCalls):array{$sourceCalls++;throw new RuntimeException('source must not be called');},static function()use(&$prepareCalls):array{$prepareCalls++;throw new RuntimeException('prepare must not be called');},$clock);
    $result=$app->execute(['scopeKey'=>$f->scope,'runId'=>$run,'attemptId'=>$f::id(32),'kind'=>'daily','requestedRevision'=>0]);assertSameValue(['replayed',1,0,0],[$result['status'],$result['revision'],$sourceCalls,$prepareCalls],'retry recovers exact committed publication without source/refetch');
    $state=$f->web->db->query("SELECT last_status,source_fingerprint,matching_fingerprint,source_json FROM `{$f->web->p}fm2_factory_daily_state`")->fetch_assoc();assertSameValue(['replayed',64,64,true],[$state['last_status'],strlen($state['source_fingerprint']),strlen($state['matching_fingerprint']),strlen((string)$state['source_json'])<1024],'recovery stores bounded publication reference and status');$cached=(new MariaDbFactoryNumberDailyStore($f->web->db,$f->web->p))->cached($f->scope);assertSameValue($f->input['source']['rows'],$cached['source']['rows'],'bounded reference resolves exact immutable publication source');
    $before=$state;$store=new MariaDbFactoryNumberDailyStore($f->web->db,$f->web->p);$store->record($f::id(33),$f->scope,'daily',0,str_repeat('b',64),str_repeat('c',64),'failed','SOURCE_UNAVAILABLE','2026-12-15T10:00:00.000000Z','2026-12-15T10:00:01.000000Z',['status'=>'failed']);$after=$f->web->db->query("SELECT last_status,failure_code,source_fingerprint,matching_fingerprint,source_json FROM `{$f->web->p}fm2_factory_daily_state`")->fetch_assoc();assertSameValue(['failed','SOURCE_UNAVAILABLE',$before['source_fingerprint'],$before['matching_fingerprint'],$before['source_json']],array_values($after),'failed attempt preserves every last-success cache field');
    echo "PASS: ERP-FACTORY-NUMBER-DAILY-RECOVERY-001 committed publication and failed cache isolation\n";
}finally{$f->close();}
