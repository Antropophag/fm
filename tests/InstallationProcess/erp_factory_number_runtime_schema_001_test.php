<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';require dirname(__DIR__,2).'/vendor/autoload.php';require dirname(__DIR__).'/Support/FactoryNumberReconciliationFixture.php';
$f=new FactoryNumberReconciliationFixture();
try {
 $db=$f->web->db;$p=$f->web->p;
 $tables=array_column($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM),0);$tables=array_values(array_filter($tables,static fn($t)=>str_starts_with($t,$p)));sort($tables,SORT_STRING);
 assertSameValue(FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV48::tables($p),$tables,'complete recovery table inventory');
 $before=[];foreach(['fm_maintable','fm2_factory_match_runs','fm2_factory_match_chunks','fm2_object_detail_edit_events','fm2_address_import_objects']as$t)$before[$t]=$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC);
 FMonitor2\InstallationProcess\FactoryNumberRuntimeSchemaMigration::apply($db,$p);
 FMonitor2\InstallationProcess\FactoryNumberRuntimeSchemaMigration::assertCompatible($db,$p);
 foreach($before as$t=>$rows)assertSameValue($rows,$db->query("SELECT * FROM `{$p}{$t}`")->fetch_all(MYSQLI_ASSOC),'replay preserves '.$t);
 $auto=array_column($db->query('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND AUTO_INCREMENT IS NOT NULL ORDER BY BINARY TABLE_NAME')->fetch_all(MYSQLI_ASSOC),'TABLE_NAME');
 assertSameValue(FMonitor2\RuntimeRestore\RuntimeRecoverySchemaV48::autoIncrement($p),$auto,'recovery autoincrement inventory');
 echo "ERP-FACTORY-RUNTIME-SCHEMA PASS\n";
}finally{$f->close();}
