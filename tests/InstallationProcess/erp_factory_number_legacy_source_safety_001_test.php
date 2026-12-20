<?php
declare(strict_types=1);require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__).'/Support/FactoryNumberPreviewFixture.php';
use FMonitor2\InstallationProcess\{MariaDbFactoryNumberLegacyHouseSource,FactoryNumberSnapshotPreparation};
// ERP-ADDRESS-RECOVERY-001 R2/R3: incomplete competing evidence is not absence.
$db=new mysqli(getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1',getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root',getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local',null,(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306));$name='t_factory_source_'.bin2hex(random_bytes(6));$db->query("CREATE DATABASE `$name` CHARACTER SET utf8mb4");$db->select_db($name);$db->set_charset('utf8mb4');
try{
 $db->query('CREATE TABLE legacy_maintable(id INT PRIMARY KEY,regnumber VARCHAR(50),ordadr_address VARCHAR(150),ordadr VARCHAR(36))');$address='Тестовая ул. 10';$guid='aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';$db->query("INSERT INTO legacy_maintable VALUES(1,'R-1','$address','$guid'),(2,'R-1','$address',NULL)");
 $current=[['objectId'=>99,'address'=>$address,'registrationNumber'=>'R-1','entrance'=>'1','factoryNumber'=>null,'capacityKg'=>400,'speedMps'=>'1','stopsCount'=>9]];
 foreach(['missing-guid','missing-address']as$case){
  if($case==='missing-address')$db->query("UPDATE legacy_maintable SET ordadr='$guid',ordadr_address=NULL WHERE id=2");
  $rows=(new MariaDbFactoryNumberLegacyHouseSource($db,'legacy_'))->read();$input=(new FactoryNumberSnapshotPreparation())->prepare(factoryFixture(),$current,[],$rows);assertSameValue('unresolved',$input['targets']['objects'][0]['houseEvidenceStatus'],'incomplete legacy competitor must prevent fabricated uniqueness: '.$case);assertSameValue(2,count($rows),'both registration competitors retained');
 }
 $db->query("UPDATE legacy_maintable SET ordadr_address='$address' WHERE id=2");$failed=false;try{(new MariaDbFactoryNumberLegacyHouseSource($db,'legacy_',1))->read();}catch(LengthException){$failed=true;}assertSameValue(true,$failed,'bounded read signals its actual cap failure');assertSameValue(0,(int)$db->query('SELECT @@in_transaction')->fetch_column(),'bounded read frees result and rolls back before returning');assertSameValue(2,(int)$db->query('SELECT COUNT(*) FROM legacy_maintable')->fetch_column(),'source remains intact and connection usable');
 echo "PASS ERP-ADDRESS-RECOVERY-001 incomplete legacy competitors and read cleanup\n";
}finally{try{$db->rollback();}finally{$db->query("DROP DATABASE `$name`");$db->close();}}
