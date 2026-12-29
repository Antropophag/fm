<?php
declare(strict_types=1);require dirname(__DIR__).'/bootstrap.php';use FMonitor2\InstallationProcess\{ChecklistTemplateSchemaMigration,MariaDbPilotSnapshotImporter,ObjectDetailSnapshotSchemaMigration,ProductionProcessSchemaMigration,PilotLegacyObjectSchemaMigration};
$h=getenv('FMONITOR_TEST_DB_HOST')?:'127.0.0.1';$port=(int)(getenv('FMONITOR_TEST_DB_PORT')?:23306);$u=getenv('FMONITOR_TEST_DB_ADMIN_USER')?:'root';$pw=getenv('FMONITOR_TEST_DB_ADMIN_PASSWORD')?:'fmonitor2_test_root_local';$name='t_snapshot_'.bin2hex(random_bytes(4));$a=new mysqli($h,$u,$pw,'',$port);$a->query("CREATE DATABASE `$name` DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");$db=new mysqli($h,$u,$pw,$name,$port);$p='snap_';$l='legacy_';$file=tempnam(sys_get_temp_dir(),'snapshot-');
try{ProductionProcessSchemaMigration::apply($db,$p);ObjectDetailSnapshotSchemaMigration::apply($db,$p);ChecklistTemplateSchemaMigration::apply($db,$p);PilotLegacyObjectSchemaMigration::apply($db,$l);$defs=[];for($i=1;$i<=42;$i++)$defs[]=['id'=>$i,'part_id'=>1,'name'=>'Item '.$i,'share'=>$i===42?15:($i===1?45:1),'rang'=>$i,'needphoto'=>0];$payload=['snapshotVersion'=>'v','capturedAt'=>'2026-09-07 12:00:00','validFrom'=>'2026-09-07 12:00:00','validity'=>'x','source'=>'synthetic','parts'=>array_map(fn($i)=>['id'=>$i,'name'=>'P'.$i,'rang'=>$i],range(1,8)),'definitions'=>$defs];$template=['payload'=>$payload,'contentSha256'=>hash('sha256',json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)),'counts'=>['parts'=>8,'definitions'=>42,'totalShare'=>100]];$tech=[];foreach(['floors','weight','speed','pittype','pitmaterial','paired']as$k)$tech[$k]=['raw'=>'1','display'=>'One'];$object=['id'=>7,'address'=>'Address','entrance'=>'1','registrationNumber'=>'R-7','plannedDates'=>['start'=>'2026-09-01','adjustedStart'=>null,'adjustedFinish'=>null,'plannedFinish'=>'2026-12-01','legacyFinish'=>null],'technical'=>$tech,'controlEngineerUserId'=>null,'eligibilityProof'=>['actualOpening'=>false,'checklistActivity'=>false]];$snapshot=['schemaVersion'=>'manual-pilot-source-snapshot-v1','capturedAtUtc'=>'2026-09-07T12:00:00Z','eligibility'=>['plannedDateFilter'=>null],'objects'=>[$object],'checklistTemplate'=>$template];
    $owner = new MariaDbPilotSnapshotImporter($db, $p, $l);
    $import = static function (array $objects) use ($snapshot, $owner, $file): array {
        $snapshot['objects'] = $objects;
        file_put_contents($file, json_encode($snapshot, JSON_THROW_ON_ERROR));
        chmod($file, 0600);
        return $owner->import($file, hash_file('sha256', $file), '2026-09-07T12:00:00Z');
    };
    $reject = static function (array $objects, string $reason) use ($import): void {
        try {
            $import($objects);
            throw new TestFailure('Invalid snapshot accepted');
        } catch (DomainException $error) {
            assertSameValue($reason, $error->getMessage(), 'snapshot rejection');
        }
    };
    $valid = ['contractNumber' => '  007/Л-26  '] + $object;
    foreach ([[], ['contractNumber' => 'Неизвестно'], ['contractNumber' => 7]] as $invalid) {
        $reject([$valid, ['id' => 8] + $invalid + $object], 'SNAPSHOT_OBJECT_INVALID');
        foreach (["{$l}fm_maintable", "{$p}fm2_installation_cases", "{$p}fm2_pilot_object_details"] as $table) {
            assertSameValue(0, (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetch_column(), 'invalid batch leaves no objects');
        }
    }
    $db->query("CREATE TRIGGER fail_second_detail BEFORE INSERT ON `{$p}fm2_pilot_object_details` FOR EACH ROW BEGIN IF NEW.object_id=8 THEN SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='detail failure'; END IF; END");
    try {
        $import([$valid, ['id' => 8, 'contractNumber' => '008/Л'] + $valid]);
        throw new TestFailure('Detail fault not triggered');
    } catch (mysqli_sql_exception $error) {
        assertSameValue('45000', $error->getSqlState(), 'detail insert fault');
    }
    $db->query('DROP TRIGGER fail_second_detail');
    foreach (["{$l}fm_maintable", "{$p}fm2_pilot_object_details", "{$p}fm2_installation_cases"] as $table) {
        assertSameValue(0, (int)$db->query("SELECT COUNT(*) FROM `$table`")->fetch_column(), 'detail fault rolls back '.$table);
    }
    $one = $import([$valid]);
    assertSameValue([1,1,true],[count($one['cases']['imported']),$one['details']['created'],$one['template']['created']],'first import creates case detail template');
    $stored = static fn() => $db->query("SELECT * FROM `{$p}fm2_pilot_object_details` WHERE object_id=7")->fetch_assoc();
    $detail = $stored();
    $payload = json_decode($detail['payload_json'], true, flags: JSON_THROW_ON_ERROR);
    assertSameValue(['number' => '007/Л-26'], $payload['contract'] ?? null, 'canonical contract in snapshot');
    assertSameValue(hash('sha256', $detail['payload_json']), $detail['content_sha256'], 'hash includes contract');
    $two = $import([$valid]);
    assertSameValue([1,1,false],[count($two['cases']['alreadyPresent']),$two['details']['present'],$two['template']['created']],'repeat is no-op');
    $reject([['contractNumber' => '008'] + $valid], 'DETAIL_CONFLICT');
    assertSameValue($detail, $stored(), 'changed number cannot replace the original');

    // Model an immutable detail created before contract numbers were captured.
    unset($payload['contract']);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $db->prepare("UPDATE `{$p}fm2_pilot_object_details` SET payload_json=?,content_sha256=? WHERE object_id=7")->execute([$json, hash('sha256', $json)]);
    $old = $stored();
    $mixed = $import([$object, ['id' => 8, 'contractNumber' => '008/Л'] + $object]);
    assertSameValue(['imported' => [8], 'alreadyPresent' => [7]], $mixed['cases'], 'old snapshot replays alongside a new object');
    assertSameValue(['created' => 1, 'present' => 1], $mixed['details'], 'mixed import creates only the new detail');
    assertSameValue(1, $import([$valid])['details']['present'], 'new source cannot backfill a historical snapshot');
    assertSameValue($old, $stored(), 'pre-contract replay preserves original bytes');
    assertSameValue(0,(int)$db->query("SELECT COUNT(*)n FROM `{$p}fm2_checklist_template_associations`")->fetch_assoc()['n'],'import does not bind template');echo"pilot_snapshot_import_manual_test: PASS\n";}finally{@unlink($file);$db->close();$a->query("DROP DATABASE IF EXISTS `$name`");$a->close();}
