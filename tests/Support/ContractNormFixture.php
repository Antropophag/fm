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

    public static function pdfText(string $pdf): string
    {
        preg_match_all('/stream\R(.*?)\Rendstream/s', $pdf, $matches);
        $parts = [];
        $pattern = '~\(((?:\\\\[\s\S]|[^\\\\()])*)\)~';
        foreach ($matches[1] as $stream) {
            $stream = @gzuncompress($stream) ?: $stream;
            preg_match_all('/\bBT\b(.*?)\bET\b/s', $stream, $blocks);
            foreach ($blocks[1] as $block) {
                preg_match_all($pattern, $block, $strings);
                foreach ($strings[1] as $text) {
                    $raw = stripcslashes($text);
                    if (strlen($raw) % 2 === 0) $parts[] = mb_convert_encoding($raw, 'UTF-8', 'UTF-16BE');
                }
            }
        }
        return preg_replace('/\s+/u', ' ', implode(' ', $parts));
    }

    /** Page-scoped observation of TCPDF's explicit page/content objects, independent of layout code. */
    public static function pdfPages(string $pdf): array
    {
        preg_match_all('~(\d+)\s+0\s+obj\s*(.*?)endobj~s', $pdf, $matches, PREG_SET_ORDER);
        $objects = [];
        foreach ($matches as $match) $objects[(int)$match[1]] = $match[2];
        $pages = [];
        foreach ($objects as $body) {
            if (!preg_match('~/Type\s*/Page\b~', $body)) continue;
            if (!preg_match('~/MediaBox\s*\[\s*0(?:\.0+)?\s+0(?:\.0+)?\s+([0-9.]+)\s+([0-9.]+)\s*\]~', $body, $box)) throw new \TestFailure('Page MediaBox missing');
            preg_match('~/Rotate\s+(-?\d+)~', $body, $rotation);
            $rotate = ((int)($rotation[1] ?? 0) % 360 + 360) % 360;
            $width = (float)$box[1]; $height = (float)$box[2];
            if ($rotate === 90 || $rotate === 270) [$width,$height] = [$height,$width];
            if (!preg_match('~/Contents\s+(\d+)\s+0\s+R~', $body, $content)) throw new \TestFailure('Page content reference missing');
            $pages[] = ['width'=>$width,'height'=>$height,'text'=>self::pdfText($objects[(int)$content[1]] ?? '')];
        }
        return $pages;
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
