<?php
declare(strict_types=1);
// OTIZ-CALCULATION-PERFORMANCE-001 P3: configured replicas/cache cannot escape the owning read view.
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Yii2/PreopeningFixture.php';
$h=null;$source=null;$oldApp=Yii::$app;$failures=[];
try{
 $h=new PreopeningFixture(dirname(__DIR__,2));$p=$h->p;$db=$h->db;$db->query("UPDATE {$p}fm2_installation_cases SET process_state='working',actual_start_date='2026-09-02' WHERE id=6101");
 $app=new yii\console\Application(['id'=>'otiz-connection-witness','basePath'=>dirname(__DIR__,2),'components'=>['cache'=>['class'=>yii\caching\ArrayCache::class]]]);
 $env=$h->environment();$config=['dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$h->database,'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4'];$replicaOpened=false;
 $source=new yii\db\Connection($config+['enableSlaves'=>true,'enableQueryCache'=>true,'slaves'=>[$config+['on afterOpen'=>static function()use(&$replicaOpened):void{$replicaOpened=true;}]]]);
 $reader=new FMonitor2\Otiz\MariaDbNativePremiumInputs($source,$p,$p,static fn()=>'2026-12-20T12:00:00+03:00');
 $before=$source->cache(static fn()=>$reader->forDate('2026-12-20'),300);assertSameValue(1,count($before),'native Yii fixture reached');
 if($replicaOpened)$failures[]='INTENDED_RED native capture opened a replica outside master snapshot';
 $db->query("UPDATE {$p}fm_maintable SET regnumber='COMMITTED_AFTER_CAPTURE' WHERE id=4512");$after=$source->cache(static fn()=>$reader->forDate('2026-12-20'),300);
 if(($after[0]['reg']??null)!=='COMMITTED_AFTER_CAPTURE')$failures[]='INTENDED_RED native capture reused a cached earlier result';
 assertSameValue([true,true],[$source->enableSlaves,$source->enableQueryCache],'caller connection preferences retained');assertSameValue(false,$source->getMasterPdo()->inTransaction(),'owned capture ended');
 $tx=$source->beginTransaction();$source->createCommand("UPDATE {$p}fm_maintable SET regnumber='CALLER_UNCOMMITTED' WHERE id=4512")->execute();
 try{$borrowed=$reader->forDate('2026-12-20');assertSameValue('CALLER_UNCOMMITTED',$borrowed[0]['reg'],'borrow caller transaction without escaping connection');assertSameValue(true,$tx->isActive,'caller owns transaction after capture');}finally{if($tx->isActive)$tx->rollBack();}
 assertSameValue('COMMITTED_AFTER_CAPTURE',$db->query("SELECT regnumber FROM {$p}fm_maintable WHERE id=4512")->fetch_column(),'caller rollback retained');
}finally{if($source instanceof yii\db\Connection)$source->close();Yii::$app=$oldApp;if($h!==null)$h->close();}
if($failures){fwrite(STDERR,"REGRESSION_FAILURE\n".implode("\n",$failures)."\n");exit(1);}echo "calculation_connection_001_test: OK\n";
