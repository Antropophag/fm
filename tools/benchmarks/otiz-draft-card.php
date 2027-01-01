<?php
declare(strict_types=1);
// Isolated HTTP comparison; never accepts a database, calculation or cookie from argv.
require dirname(__DIR__,2).'/tests/bootstrap.php';
require dirname(__DIR__,2).'/tests/Yii2/PreopeningFixture.php';
use FMonitor2\Otiz\{OtizDisplayProjection,OtizSettlementV2};

$f = new PreopeningFixture(dirname(__DIR__,2));
$dir = realpath(sys_get_temp_dir()).'/draft-'.bin2hex(random_bytes(8));
mkdir($dir,0700);
try {
    $settings = ['FMONITOR_OTIZ_DISPLAY_DIR'=>$dir,'FMONITOR_OTIZ_DISPLAY_KEY'=>bin2hex(random_bytes(32))];
    foreach ($settings as $key=>$value) putenv("$key=$value");
    $f->start($settings,replaceExisting:true);
    $cookies=[];
    $f->login($cookies,96);
    $e=$f->environment();
    $yii=new yii\db\Connection(['dsn'=>'mysql:host='.$e['FMONITOR_DB_HOST'].';port='.$e['FMONITOR_DB_PORT'].';dbname='.$f->database,
        'username'=>$e['FMONITOR_DB_USER'],'password'=>$e['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4']);
    $owner=new OtizSettlementV2($yii,$f->p,static fn()=>'2026-09-27T12:00:00+03:00',static fn()=>'allow');
    $objects=[];
    for ($i=1;$i<=211;$i++) {
        $people=[];
        for ($j=0;$j<($i<=21?2:1);$j++) $people[]=['employeeId'=>"E$j",'tabNumber'=>"00$j",'name'=>"Test $j",'weight'=>1,'employment'=>'employed'];
        $objects[]=['objectId'=>$i,'regnumber'=>"TEST-$i",'fundCents'=>10000000,'kssBp'=>10000,'recipients'=>$people,
            'entitlements'=>[['sourceKind'=>'fixture','sourceId'=>"item-$i",'sourceRevision'=>'1','kind'=>'progress','recognitionDate'=>'2025-12-20','grossCents'=>1200000]]];
    }
    $input=['reportDate'=>'2025-12-31','recipientPolicyVersion'=>'reserved-shares-v1','objects'=>$objects];
    $id=$owner->createDraft(96,$input,'bbbbbbbb-aaaa-4bbb-8bbb-000000000001')['calculationId'];
    $table="{$f->p}fm2_otiz_calculation_revisions";
    // Separate writes keep both synthetic documents below the test server's packet limit.
    foreach (['input_json','projection_json'] as $column) {
        $data=json_decode($f->db->query("SELECT $column FROM $table WHERE id=$id")->fetch_column(),true,flags:JSON_THROW_ON_ERROR);
        foreach ($data['objects'] as &$object) $object['sourceEvidence']=array_fill(0,250,['item'=>1,'detail'=>str_repeat('x',145)]);
        unset($object);
        $bytes=json_encode($data,JSON_THROW_ON_ERROR);
        $f->db->prepare("UPDATE $table SET $column=? WHERE id=?")->execute([$bytes,$id]);
        echo $column.'='.strlen($bytes).PHP_EOL;
        unset($data,$bytes);
    }
    // Compare writes on the same isolated fixture. The v48 migration must also
    // build the covering index for rows that predate the new column.
    $write = static function(string $label) use ($f,$table,$id): void {
        $times=[];
        for ($i=0;$i<11;$i++) {
            $start=hrtime(true);
            $f->db->query("UPDATE $table SET projection_json=CONCAT(' ',projection_json),revision=revision+1 WHERE id=$id");
            $times[]=(hrtime(true)-$start)/1e6;
        }
        $first=array_shift($times);sort($times);
        printf("%s write first=%.1f median=%.1f ms\n",$label,$first,($times[4]+$times[5])/2);
    };
    $f->db->query("ALTER TABLE $table DROP INDEX otiz_draft_proof, DROP COLUMN draft_proof");
    $write('previous');
    $start=hrtime(true);
    $result=FMonitor2\InstallationProcess\OtizDisplayProjectionSchemaMigration::apply($f->db,$f->p);
    assertSameValue(true,$result['applied'],'upgrade existing draft');
    printf("migration=%.1f ms\n",(hrtime(true)-$start)/1e6);
    $write('indexed');
    foreach (['JSON_VALID(input_json)', 'SHA2(input_json,256)', 'SHA2(projection_json,256)'] as $expression) {
        $timings=[];
        for ($i=0;$i<11;$i++) {
            $start=hrtime(true);
            $f->db->query("SELECT $expression FROM $table WHERE id=$id")->fetch_row();
            $timings[]=(hrtime(true)-$start)/1e6;
        }
        sort($timings);
        printf("%s median=%.1f ms\n",$expression,$timings[5]);
    }
    $queries=[
        'both'=>"SELECT CONCAT(SHA2(input_json,256),SHA2(projection_json,256)) FROM $table WHERE id=$id",
        'covered'=>"SELECT LOWER(HEX(draft_proof)) FROM $table FORCE INDEX (otiz_draft_proof) WHERE id=$id",
    ];
    $proofTimes=[];
    for ($i=0;$i<=100;$i++) {
        foreach ($i%2 ? array_reverse($queries,true) : $queries as $label=>$sql) {
            $start=hrtime(true);
            $proof[$label]=$f->db->query($sql)->fetch_column();
            $proofTimes[$label][]=(hrtime(true)-$start)/1e6;
        }
        assertSameValue($proof['both'],$proof['covered'],'same two digests');
    }
    foreach ($proofTimes as $label=>$values) {
        $first=array_shift($values);sort($values);
        printf("%s first=%.2f median=%.2f p95=%.2f ms\n",$label,$first,($values[49]+$values[50])/2,$values[94]);
    }
    OtizDisplayProjection::configured()->draft()->prepare($yii,$f->p);
    [$file]=glob($dir.'/otiz-draft-v2-*.idx');
    echo 'compact='.filesize($file).PHP_EOL;
    $times=[];
    for ($i=0;$i<=100;$i++) {
        $responses=[];
        foreach ($i%2 ? ['compact','full'] : ['full','compact'] as $mode) {
            if ($mode==='full') rename($file,$file.'.hold');
            $start=hrtime(true);
            $page=$f->request('GET',"/pilot/otiz/calculations/$id",[],$cookies);
            $times[$mode][]=(hrtime(true)-$start)/1e6;
            if ($mode==='full') rename($file.'.hold',$file);
            assertSameValue(200,$page['status'],'HTTP card');
            $responses[$mode]=preg_replace(['/[a-f0-9]{8}-(?:[a-f0-9]{4}-){3}[a-f0-9]{12}/i','/(name="_csrf" value=")[^"]+/'],'$1',$page['body']);
        }
        assertSameValue(true,$responses['full']===$responses['compact'],'equivalent HTML except CSRF and operation IDs');
    }
    echo 'html='.strlen($page['body']).PHP_EOL;
    preg_match_all('/OTIZ_DRAFT_READ hit=([01]) lookup_ms=(\d+) read_ms=(\d+) render_ms=(\d+) sql_ms=(\d+)/',
        file_get_contents($f->artifacts.'/server.log'),$matches,PREG_SET_ORDER);
    foreach ([0,1] as $hit) {
        $samples=array_values(array_filter($matches,static fn($row)=>(int)$row[1]===$hit));
        assertSameValue(101,count($samples),'observed HTTP path count');
        array_shift($samples);
        foreach ([2=>'lookup',3=>'read',4=>'render',5=>'sql'] as $column=>$stage) {
            $ms=array_column($samples,$column);sort($ms,SORT_NUMERIC);
            printf("hit=%d %s median=%.1f p95=%d ms\n",$hit,$stage,($ms[49]+$ms[50])/2,$ms[94]);
        }
    }
    foreach ($times as $mode=>$values) {
        $first=array_shift($values);sort($values);
        printf("%s first=%.1f median=%.1f p95=%.1f ms\n",$mode,$first,($values[49]+$values[50])/2,$values[94]);
    }
} finally {
    if (isset($yii)) $yii->close();
    $f->close();
    foreach (glob($dir.'/*') as $path) unlink($path);
    rmdir($dir);
}
