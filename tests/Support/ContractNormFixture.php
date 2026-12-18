<?php
declare(strict_types=1);
namespace FMonitor2\Tests\Support;
use FMonitor2\InstallationProcess as I;

/** Synthetic AP input and independent PDF observation; never implements domain behavior. */
final class ContractNormFixture
{
    public static function grants(\mysqli $db, string $prefix = ''): void
    {
        foreach (['objects.details.edit', 'objects.read'] as $permission) {
            $statement = $db->prepare("INSERT IGNORE INTO {$prefix}fm2_pilot_role_permissions(role_id,permission)VALUES(1,?)");
            $statement->execute([$permission]);
        }
    }

    public static function command(int $n = 1, int $days = 50, int $revision = 0, int $object = 4512, int $actor = 18): array
    {
        return [
            'requestId' => sprintf('76161616-1616-4616-8616-%012d', $n),
            'objectId' => $object, 'actorId' => $actor, 'expectedRevision' => $revision,
            'days' => $days, 'contractNumber' => 'Договор TEST-2026',
            'sourceSha256' => str_repeat('a', 64), 'sourceRow' => 'Лист1!7',
        ];
    }

    public static function owner(\mysqli $db, string $prefix = ''): I\ContractNormApplication
    {
        \assertSameValue(true, class_exists(I\ContractNormApplication::class), 'INTENDED_RED A7 contract norm public owner is missing');
        return new I\ContractNormApplication($db, $prefix, static fn() => '2026-12-16T08:00:00Z');
    }

    public static function record(\mysqli $db, string $prefix = '', int $days = 50, int $n = 1, int $revision = 0, int $object = 4512): array
    {
        self::grants($db, $prefix);
        $result = self::owner($db, $prefix)->record(self::command($n, $days, $revision, $object));
        \assertSameValue('applied', $result['status'], 'synthetic AP norm accepted through public owner');
        return $result;
    }

    public static function amend(\mysqli $db, string $prefix, int $days, int $object = 4512): array
    {
        self::owner($db, $prefix); // Explicit target-presence RED before reading the newly introduced source.
        $current = (new I\MariaDbContractNormReader($db, $prefix))->find($object);
        $revision = $current['revision'] ?? 0;
        return self::record($db, $prefix, $days, 100000000 + $object * 1000 + $revision, $revision, $object);
    }

    /** Historical fixture facts for the pre-local-identity split-namespace adapter. */
    public static function legacyFact(\mysqli $db,string $prefix,int $object=4512,int $days=77):array
    {
        $command=self::command($object,$days,0,$object);
        $payload=['objectId'=>$object,'days'=>$days,'revision'=>1,'previousEventId'=>null,'contractNumber'=>$command['contractNumber'],'sourceSha256'=>$command['sourceSha256'],'sourceRow'=>$command['sourceRow'],'requestId'=>$command['requestId'],'requestFingerprint'=>I\ContractNormCommand::fingerprint($command)];
        $statement=$db->prepare("INSERT INTO {$prefix}fm2_process_events(installation_case_id,event_type,occurred_at,actor_user_id,payload_json) SELECT id,'contract_norm_recorded','2026-08-20T09:00:00Z',18,? FROM {$prefix}fm2_installation_cases WHERE legacy_installation_object_id=?");$statement->execute([json_encode($payload,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),$object]);\assertSameValue(1,$statement->affected_rows,'historical fixture norm seeded for exact object');return $payload;
    }

    public static function pdfText(string $pdf): string
    {
        return implode(' ',array_column(self::pdfPages($pdf),'text'));
    }

    /** Independent Poppler observation supports retained-template PDFs and embedded font maps. */
    public static function pdfPages(string $pdf): array
    {
        $file=tempnam(sys_get_temp_dir(),'fm-pdf-observe-');file_put_contents($file,$pdf);
        try{
            $process=proc_open(['pdftotext','-bbox',$file,'-'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
            if(!is_resource($process))throw new \TestFailure('Poppler unavailable');
            $xml=stream_get_contents($pipes[1]);$error=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);
            if(proc_close($process)!==0)throw new \TestFailure('PDF observation failed: '.$error);
            $doc=new \DOMDocument();if(!@$doc->loadXML($xml,LIBXML_NONET))throw new \TestFailure('Invalid PDF observation');
            $process=proc_open(['pdftotext','-raw',$file,'-'],[0=>['file','/dev/null','r'],1=>['pipe','w'],2=>['file','/dev/null','w']],$pipes);$raw=stream_get_contents($pipes[1]);fclose($pipes[1]);if(proc_close($process)!==0)throw new \TestFailure('Raw PDF observation failed');$texts=explode("\f",$raw);
            $pages=[];foreach($doc->getElementsByTagName('page')as$page){$words=[];foreach($page->getElementsByTagName('word')as$word)$words[]=$word->textContent;$pages[]=['width'=>(float)$page->getAttribute('width'),'height'=>(float)$page->getAttribute('height'),'text'=>preg_replace('/\s+/u',' ',trim($texts[count($pages)]??''))];}return $pages;
        }finally{unlink($file);}
    }

    public static function facts(\mysqli $db, string $prefix): array
    {
        $out = [];
        foreach ($db->query('SHOW TABLES')->fetch_all(MYSQLI_NUM) as [$table]) {
            if (!str_starts_with($table, $prefix)) continue;
            $result = $db->query("SELECT * FROM `$table`");
            $order = implode(',', range(1, $result->field_count));
            $out[$table] = $db->query("SELECT * FROM `$table` ORDER BY $order")->fetch_all(MYSQLI_ASSOC);
        }
        ksort($out);
        return $out;
    }

    public static function race(SelectionNativeFixture $fixture, string $prefix, array $commands): array
    {
        $lock = $fixture->schema->source->connect($fixture->schema->source->name);
        $workers = [];
        try {
            $lock->begin_transaction();
            $lock->query("SELECT id FROM {$prefix}fm2_installation_cases WHERE id=4512 FOR UPDATE");
            foreach ($commands as $command) {
                $process = proc_open([PHP_BINARY, __DIR__.'/contract_norm_worker.php', $fixture->schema->source->name,
                    $prefix, json_encode($command)], [0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']], $pipes, dirname(__DIR__,2));
                if (!is_resource($process)) throw new \TestFailure('norm worker start');
                fclose($pipes[0]);
                stream_set_timeout($pipes[1], 10);
                $ready = fgets($pipes[1]);
                \assertSameValue(true, str_starts_with((string)$ready, 'READY '), 'independent worker connection');
                $workers[] = [$process, $pipes, (int)substr($ready,6)];
            }
            $deadline = microtime(true) + 8;
            do {
                $ids = implode(',', array_column($workers,2));
                $rows = $fixture->db->query("SELECT ID,INFO FROM information_schema.PROCESSLIST WHERE ID IN ($ids)")->fetch_all(MYSQLI_ASSOC);
                $waiting = count($rows)===2 && count(array_filter($rows, static fn($r)=>
                    str_contains((string)$r['INFO'],'FOR UPDATE') || str_contains((string)$r['INFO'],'GET_LOCK')))===2;
                if (!$waiting) usleep(20000);
            } while (!$waiting && microtime(true)<$deadline);
            \assertSameValue(true, $waiting, 'both commands wait before case lock release');
            $lock->rollback();
            $statuses = [];
            foreach ($workers as [$process,$pipes]) {
                $output = stream_get_contents($pipes[1]); $error = stream_get_contents($pipes[2]);
                fclose($pipes[1]); fclose($pipes[2]);
                \assertSameValue(0, proc_close($process), 'worker clean exit '.$error);
                preg_match('/RESULT (.+)/', $output, $match);
                $statuses[] = json_decode($match[1],true,flags:JSON_THROW_ON_ERROR)['status'];
            }
            $workers = [];
            sort($statuses);
            return $statuses;
        } finally {
            try { $lock->rollback(); $lock->close(); } catch (\Throwable) {}
            foreach ($workers as [$process,$pipes]) {
                proc_terminate($process);
                foreach ($pipes as $pipe) if (is_resource($pipe)) fclose($pipe);
                proc_close($process);
            }
        }
    }
}
