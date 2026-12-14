<?php
declare(strict_types=1);

/** Independent literal seven-table sentinel, adopted by upgrade and real recovery oracles. */
final class AddressSchema44PreservationFixture
{
    public const TABLES=['fm2_address_import_packages','fm2_address_import_cache','fm2_address_import_attempts','fm2_address_import_objects','fm2_address_import_operations','fm2_address_import_ids','fm2_address_import_payload_chunks'];
    public static function seed(mysqli $db,string $p,int $object,int $actor):array
    {
        $id='44444444-4444-4444-8444-444444444444';
        $db->query("INSERT INTO {$p}fm2_address_import_packages VALUES('$id','dev',$actor,'applied',REPEAT('a',64),REPEAT('b',64),2027,'SYNTHETIC','fill','history sentinel','{}','{}',1,'approved fixture','2026-12-14 10:00:00','2026-12-14 10:00:01')");
        $db->query("INSERT INTO {$p}fm2_address_import_cache VALUES('$id',REPEAT('c',64),7,'fixture','{}','{}',SHA2('{}',256),'2026-12-14 10:00:00',1,'fixture-v1',NULL,NULL)");
        $db->query("INSERT INTO {$p}fm2_address_import_cache VALUES('44444444-4444-4444-8444-444444444445',REPEAT('c',64),8,'fixture','{}','{}',SHA2('{}',256),'2026-12-14 10:00:01',0,'fixture-v1','$id',REPEAT('f',64))");
        $db->query("INSERT INTO {$p}fm2_address_import_attempts VALUES('$id','$id',REPEAT('c',64),1,'unknown','2026-12-14 10:00:00')");
        $db->query("INSERT INTO {$p}fm2_address_import_objects VALUES(REPEAT('d',64),$object,'SYNTHETIC-$object','12345','aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa','1а','{}','2026-12-14 10:00:00')");
        $db->query("INSERT INTO {$p}fm2_address_import_operations VALUES('$id',REPEAT('e',64),'$id','{\"status\":\"applied\"}','2026-12-14 10:00:00')");
        $db->query("INSERT INTO {$p}fm2_address_import_ids VALUES(900044,900044)");$db->query("ALTER TABLE {$p}fm2_address_import_ids AUTO_INCREMENT=910044");
        $db->query("INSERT INTO {$p}fm2_address_import_payload_chunks VALUES('$id','$id','rows',0,1,'[{}]',SHA2('[{}]',256),'2026-12-14 10:00:00')");
        $state=self::snapshot($db,$p);foreach(self::TABLES as$t)assertSameValue(true,count($state[$t]['rows'])>0,'nonempty44 sentinel '.$t);
        assertSameValue(910044,$state['fm2_address_import_ids']['next'],'independent44 allocation gap');
        assertSameValue(['7','8'],array_column($state['fm2_address_import_cache']['rows'],'entry_version'),'accepted/negative cache versions preserved');
        return $state;
    }
    public static function snapshot(mysqli $db,string $p):array
    {
        $state=[];foreach(self::TABLES as$t){$name=$p.$t;$rows=$db->query("SELECT * FROM `$name`")->fetch_all(MYSQLI_ASSOC);usort($rows,static fn(array$a,array$b):int=>strcmp(serialize($a),serialize($b)));$q=$db->prepare('SELECT AUTO_INCREMENT FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');$q->execute([$name]);$next=$q->get_result()->fetch_column();$state[$t]=['rows'=>$rows,'ddl'=>$db->query("SHOW CREATE TABLE `$name`")->fetch_row()[1],'next'=>$next===null?null:(int)$next];}return$state;
    }
}
