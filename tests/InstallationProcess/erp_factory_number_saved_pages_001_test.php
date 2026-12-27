<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__,2).'/vendor/autoload.php';
assertSameValue(true,class_exists(FMonitor2\InstallationProcess\MariaDbFactoryNumberProjection::class),'INTENDED_RED saved SQL projection absent');
require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
$f=new FactoryNumberReconciliationFixture(false);
try {
 $f->input['targets']['objects'][0]['plannedStartDate']='2026-10-01';
 $f->input['targets']['objects'][1]['plannedStartDate']=null;
 assertSameValue('applied',$f->publisher->publish($f->scope,$f::id(1),0,$f->input)['status'],'publish saved pages');
 $app=FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory::corrections($f->web->db,$f->web->p,static fn()=>gmdate('Y-m-d\TH:i:s\Z'));
 $all=$app->read(18,$f->scope,['pageSize'=>1]);
 assertSameValue(2,$all['total'],'SQL count before limit');assertSameValue(1,count($all['rows']),'bounded first page');
 $second=$app->read(18,$f->scope,['page'=>2,'pageSize'=>1]);assertSameValue(true,$all['rows'][0]['objectId']!==$second['rows'][0]['objectId'],'stable disjoint pages');
 assertSameValue(1,$app->read(18,$f->scope,['startYear'=>'2026'])['total'],'planned start filter');
 assertSameValue(1,$app->read(18,$f->scope,['startYear'=>'undated'])['total'],'undated kept separately');
 assertSameValue(1,$app->read(18,$f->scope,['q'=>'TEST-4512'])['total'],'registration search');
 assertSameValue(0,$app->read(18,$f->scope,['q'=>'%_'])['total'],'wildcards are literal');
 // Deliberately remove chunks after publication: public GET/houses/scopes must use saved projection only.
 $f->web->db->query("DELETE FROM `{$f->web->p}fm2_factory_match_chunks`");
 $saved=$app->read(18,$f->scope,[]);
 assertSameValue(2,$saved['total'],'GET never rebuilds input/matcher');
 $byId=array_column($saved['rows'],null,'objectId');
 assertSameValue(['00124.26'],array_column($byId[4512]['otherEntranceCandidates'],'factoryNumber'),'GET restores only neighbouring entrance');
 assertSameValue(1,count($byId[4513]['otherEntranceCandidates']),'same house index reused for second object');
 assertSameValue('invalid',$app->read(18,$f->scope,['view'=>'entrance'])['status'],'internal house lists are not a public view');
 $stored=$f->web->db->query("SELECT view_kind,row_json FROM `{$f->web->p}fm2_factory_projection_rows` WHERE view_kind IN ('objects','entrance')")->fetch_all(MYSQLI_ASSOC);
 assertSameValue(3,count($stored),'one shared diagnostic list for two objects');
 foreach($stored as $entry)if($entry['view_kind']==='objects')assertSameValue([],json_decode($entry['row_json'],true)['otherEntranceCandidates']??[],'no copies of neighbours per object');
 assertSameValue(1,count($app->houses(18,$f->scope,'')['houses']),'cheap saved house lookup');
 assertSameValue('ok',$app->scopes(18)['status'],'cheap scope labels');
 assertSameValue('rejected',$app->read(95,$f->scope,[])['status'],'projection RBAC preserved');
 echo "ERP-FACTORY-SAVED-PAGES PASS\n";
} finally {$f->close();}
