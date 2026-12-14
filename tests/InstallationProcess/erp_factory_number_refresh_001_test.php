<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
use FMonitor2\InstallationProcess\{FactoryNumberSnapshotPreparation,FactoryNumberSnapshotRefresh,MariaDbFactoryNumberReconciliationStore};
$f=new FactoryNumberReconciliationFixture();
try{
 $db=$f->web->db;$p=$f->web->p;$clock=static fn()=>gmdate('Y-m-d\TH:i:s\Z');$refresh=new FactoryNumberSnapshotRefresh($db,$p,$clock);$targets=array_column($refresh->currentTargets(),null,'objectId');$o=$targets[4512];
 $guid='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$source=json_encode(['fields'=>['address'=>$o['address'],'year'=>2027],'evidence'=>['house_fias_id'=>$guid,'region'=>'Москва','city'=>'Москва','street'=>'Тестовая','street_type'=>'ул','house'=>'10','house_type'=>'д','block_type'=>'к','block'=>'1']],JSON_THROW_ON_ERROR);
 $s=$db->prepare("INSERT INTO {$p}fm2_address_import_objects(source_identity_hash,object_id,registration_number,unom,house_fias_id,entrance,source_json,created_at_utc) VALUES(?,4512,?,'test',?,?,?,'2026-12-14 12:00:00')");$hash=hash('sha256','refresh-binding');$s->execute([$hash,(string)$o['registrationNumber'],$guid,(string)$o['entrance'],$source]);
 $before=$db->query("SELECT * FROM {$p}fm_maintable ORDER BY id")->fetch_all(MYSQLI_ASSOC);
 $order=['erp_id'=>'bbbbbbbb-bbbb-abbb-1bbb-bbbbbbbbbbbb','deleted'=>0,'number'=>$f->input['source']['rows'][0]['factoryNumber'],'address'=>$f->input['source']['rows'][0]['rawAddress']];$order['address_value']=json_encode(['value'=>$order['address'],'houseId'=>$guid]);
 $store=new MariaDbFactoryNumberReconciliationStore($db,$p);$old=$store->head($f->scope);
 assertSameValue('applied',$refresh->refresh($f->scope,FactoryNumberReconciliationFixture::id(501),[$order])['status'],'production refresh publishes');
 $new=$store->head($f->scope);$input=$store->loadInput($new['run_id']);$byId=array_column($input['targets']['objects'],null,'objectId');assertSameValue('legacy-fias-'.$guid,$byId[4512]['houseId'],'native binding read from DB');assertSameValue($o['factoryNumber'],$byId[4512]['factoryNumber'],'effective current FM number retained');assertSameValue('2027',$byId[4512]['program'],'real program read from binding');
 assertSameValue([true,count($targets),count($input['targets']['objects'])],[$input['targets']['complete'],$input['targets']['inventoryCount'],count($input['targets']['objects'])],'owned full reader proves and preserves complete current inventory');assertSameValue(hash('sha256',MariaDbFactoryNumberReconciliationStore::json(array_keys($targets))),$input['targets']['inventoryIdSha256'],'sorted current id inventory hash persisted');
 $partial=$f->input;$partial['targets']['complete']=true;$partial=(new FactoryNumberSnapshotPreparation())->prepare($partial,[$o],[]);assertSameValue([false,1],[$partial['targets']['complete'],count($partial['targets']['objects'])],'pure partial preparation cannot declare target completeness');
 assertSameValue('erp_order_delivery_house_v1',$input['source']['rows'][0]['houseEvidence']['kind'],'source evidence persisted in source chunks');assertSameValue(true,$store->run($old['run_id'])!==null,'old publication preserved');
 assertSameValue('applied',$refresh->refresh($f->scope,FactoryNumberReconciliationFixture::id(502))['status'],'rematch needs no external files or model');$again=$store->loadInput($store->head($f->scope)['run_id']);assertSameValue($input['source'],$again['source'],'stored evidence reused without source file');assertSameValue($input['targets']['catalogRevision'],$again['targets']['catalogRevision'],'stable catalogue hash on repeated refresh');
 assertSameValue($before,$db->query("SELECT * FROM {$p}fm_maintable ORDER BY id")->fetch_all(MYSQLI_ASSOC),'refresh does not write FM numbers or addresses');assertSameValue(0,(int)$db->query("SELECT COUNT(*) FROM {$p}fm2_factory_paid_attempts")->fetch_column(),'zero paid attempts');echo "ERP-FACTORY-REFRESH PASS\n";
}finally{$f->close();}
