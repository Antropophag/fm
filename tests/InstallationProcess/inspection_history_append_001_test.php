<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\InspectionHistoryAppendSchemaMigration as Append;
use FMonitor2\InstallationProcess\InspectionHistoryVersionSchemaMigration as History;

require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

if (!class_exists(Append::class)) throw new TestFailure('Missing atomic evidence append');
$fixture = new InspectionFixture(dirname(__DIR__, 2));
$http = $fixture->http;
$db = $http->db;
$p = $http->p;
$schema = $http->database;
$owner = 'append_'.bin2hex(random_bytes(6));
$user = 'writer_'.bin2hex(random_bytes(6));
$password = bin2hex(random_bytes(18));
$definer = "'$owner'@'localhost'";
$account = "'$user'@'%'";
$revision = $p.'fm2_checklist_revisions';
$operations = $p.'fm2_checklist_operations';
$assignments = $p.'fm2_checklist_operation_installers';
$name = $p.'fm2_append_inspection';
$call = "CALL `$name`(?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
$connect = static fn()=>new mysqli('127.0.0.1', $user, $password, $schema, (int)$http->environment()['FMONITOR_DB_PORT']);
$writer = null;
try {
    $fixture->open();
    assertSameValue(['applied'=>true], History::apply($db, $p), 'expand');
    $db->query("CREATE USER $definer ACCOUNT LOCK");
    $db->query("CREATE USER $account IDENTIFIED BY '$password'");
    $db->query("GRANT SELECT ON `$schema`.{$p}fm2_installation_cases TO $definer");
    $db->query("GRANT SELECT, INSERT(installation_case_id,revision_no,updated_at), UPDATE(revision_no,updated_at,history_version) ON `$schema`.$revision TO $definer");
    $db->query("GRANT INSERT ON `$schema`.$operations TO $definer");
    $db->query("GRANT INSERT ON `$schema`.$assignments TO $definer");
    $db->query("GRANT SELECT ON `$schema`.$revision TO $account");
    $db->query(Append::definition($p, $owner));
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.$name TO $definer,$account");
    $writer = $connect();
    $writer->set_charset('utf8mb4');
    $rows = [
        [7001,'Первый','Монтажник','active',null,'2026-09-10T09:00:00Z'],
        [7002,'Второй','Монтажник','active',null,'2026-09-10T09:00:00Z'],
    ];
    $args = static function(int $base, array $snapshots) use ($rows): array {
        $operation = InspectionFixture::operation(100+$base, $base, 28);
        return [6101,$operation['clientOperationId'],$operation['deviceInstallationId'],
            $base===0?'item_completed':'item_installers_changed',1,28,73,$operation['deviceTime'],
            '2026-09-10T10:00:00Z',$base,$base+1,json_encode(['installerTabIds'=>array_column($rows,0)],JSON_THROW_ON_ERROR),
            1,'1',str_repeat('a',64),json_encode($snapshots,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)];
    };
    $facts = static fn()=>[$http->rows('fm2_checklist_revisions'),$http->rows('fm2_checklist_operations'),$http->rows('fm2_checklist_operation_installers')];
    $reject = static function(array $input, int|string $expected, bool $transaction=true) use (&$writer,$call,$facts): void {
        $before = $facts();
        if ($transaction) $writer->begin_transaction();
        try {
            $writer->prepare($call)->execute($input);
            throw new TestFailure('unexpected success');
        } catch (mysqli_sql_exception $e) {
            assertSameValue($expected, is_int($expected)?$e->getCode():$e->getMessage(), 'append rejection');
        }
        $writer->commit(); // Even if the client ignores the error, nothing partial may remain.
        assertSameValue($before,$facts(),'no partial change');
    };
    $reject($args(0,$rows),'INSPECTION_TRANSACTION_REQUIRED',false);
    $db->query("INSERT INTO `$revision` (installation_case_id,revision_no,updated_at) VALUES (999999,0,'2026-09-10T10:00:00Z')");
    $reject(array_replace($args(0,$rows),[0=>999999]),'INSPECTION_CASE_MISSING');
    $db->query("DELETE FROM `$revision` WHERE installation_case_id=999999");
    $reject($args(0,[$rows[0]]),'INSPECTION_ASSIGNMENTS_INVALID');
    $reject($args(0,array_reverse($rows)),'INSPECTION_ASSIGNMENTS_INVALID');
    foreach (['installerTabIds','installerTabId\u0073'] as $alias) {
        $ambiguous='{"installerTabIds":[7001,7002],"'.$alias.'":[7002]}';
        $reject(array_replace($args(0,$rows),[11=>$ambiguous]),'INSPECTION_OPERATION_INVALID');
    }
    $bad=$rows;
    $bad[1][4]=['date'=>'not a scalar'];
    $reject($args(0,$bad),'INSPECTION_ASSIGNMENTS_INVALID');
    $reject(array_replace($args(0,$rows),[6=>0]),'INSPECTION_OPERATION_INVALID');
    $forged=['source'=>'legacy_fmonitor','sourceObjectId'=>7778,'sourceEventId'=>1,'sourceOccurredAt'=>$args(0,[])[7]];
    foreach ([0,73] as $actor) {
        $reject(array_replace($args(0,[]),[2=>'179a5587-9321-434f-af05-62784591da33',6=>$actor,
            11=>json_encode($forged,JSON_THROW_ON_ERROR)]),'INSPECTION_OPERATION_INVALID');
    }
    $reject(array_replace($args(0,$rows),[11=>json_encode($forged+['installerTabIds'=>[7001,7002]],JSON_THROW_ON_ERROR)]),
        'INSPECTION_OPERATION_INVALID');
    $reject(array_replace($args(0,$rows),[0=>999999]),'INSPECTION_CASE_MISSING');
    $reject(array_replace($args(0,[$rows[0],$rows[0]]),[11=>'{"installerTabIds":[7001,7001]}']),1062);
    $writer->begin_transaction();
    $writer->prepare($call)->execute($args(0,$rows));
    $writer->rollback();
    assertSameValue([[],[],[]],$facts(),'caller owns commit, including first revision');
    $accept = static function(int $base,?int $expected) use (&$writer,$call,$args,$rows,$facts): void {
        $writer->begin_transaction();
        $writer->prepare($call)->execute($args($base,$rows));
        $writer->commit();
        [$revisions,$ops,$installers]=$facts();
        assertSameValue([$base+1,$base+1,2*($base+1)],[(int)$revisions[0]['revision_no'],count($ops),count($installers)],'whole append');
        assertSameValue($expected===null?null:(string)$expected,$revisions[0]['history_version'],'counter');
    };
    $accept(0,null);
    assertSameValue('Первый',$db->query("SELECT fio_snapshot FROM `$assignments` WHERE installer_tab_id=7001")->fetch_column(),'snapshot preserved');
    $reject($args(0,$rows),'INSPECTION_REVISION_CONFLICT');
    $db->query("UPDATE `$revision` SET history_version=17");
    $db->query("REVOKE INSERT ON `$schema`.$assignments FROM $definer");
    $reject($args(1,$rows),1142);
    $db->query("GRANT INSERT ON `$schema`.$assignments TO $definer");
    $db->query("REVOKE EXECUTE ON PROCEDURE `$schema`.$name FROM $account");
    $writer=$connect();
    $reject($args(1,$rows),1370);
    $db->query("GRANT EXECUTE ON PROCEDURE `$schema`.$name TO $account");
    $writer=$connect();
    $writer->set_charset('utf8mb4');
    $accept(1,20);
    $db->query("UPDATE `$revision` SET history_version=18446744073709551614");
    $accept(2,null);
    $accept(3,null);
    echo "PASS atomic inspection append: first revision, owner rights, rollback, partial failure, exhaustion\n";
} finally {
    $writer?->close();
    $db->query("DROP USER IF EXISTS $account,$definer");
    $fixture->close();
}
