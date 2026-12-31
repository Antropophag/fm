<?php
declare(strict_types=1);

use FMonitor2\InstallationProcess\{InspectionHistoryAccountSchemaMigration, InspectionHistoryVersionSchemaMigration};
use FMonitor2\Otiz\{MariaDbNativeOtizAdmission, MariaDbOtizCalculationRegister, MariaDbOtizDisplayPreparation,
    MariaDbOtizSettlementV2Access, OtizDisplayProjection, OtizHistoryEpoch};
use yii\db\Connection;

// TMPDIR=/tmp FMONITOR_TEST_DB_HOST=127.0.0.1 FMONITOR_TEST_DB_PORT=54838 php tools/benchmarks/otiz-history-matrix.php
if (PHP_SAPI !== 'cli' || getenv('FMONITOR_TEST_DB_HOST') !== '127.0.0.1'
    || !filter_var(getenv('FMONITOR_TEST_DB_PORT'), FILTER_VALIDATE_INT, ['options'=>['min_range'=>1, 'max_range'=>65535]])) {
    throw new RuntimeException('An explicit loopback test MariaDB is required');
}
define('YII_ENV', 'test');
require dirname(__DIR__, 2).'/tests/bootstrap.php';
require dirname(__DIR__, 2).'/tests/Yii2/InspectionFixture.php';
require __DIR__.'/otiz-history-fixture.php';

/** The application clones its connection for each read. Observe that clone without replacing SQL or results. */
final class HistoryMatrixCommand extends yii\db\Command
{
    public static ?Closure $onCapture = null;
    public static ?HistoryReads $reads = null;

    protected function queryInternal($method, $fetchMode = null)
    {
        $sql = $this->getSql();
        if (self::$onCapture && str_contains($sql, 'fm2_otiz_admission_events')) {
            $oracle = self::$onCapture;
            self::$onCapture = null;
            assertSameValue(true, $this->db->pdo->inTransaction(), 'oracle inside the display snapshot');
            $oracle($this->db);
        }
        $rows = parent::queryInternal($method, $fetchMode);
        self::$reads?->observe($sql, $this->params, $rows);
        return $rows;
    }
}

final class HistoryReads
{
    public array $versions = [], $operations = [], $installers = [];
    private array $historySql = [];

    public function observe(string $sql, array $params, mixed $rows): void
    {
        if (str_contains($sql, 'history_version')) {
            foreach ($rows as $row) $this->versions[] = (int)$row['installation_case_id'];
        }
        if (!str_contains($sql, 'fm2_checklist_operation')) return;
        $this->historySql[] = [$sql, $params];
        foreach ($rows as $row) {
            if (isset($row['evidence_case'])) $this->installers[] = (int)$row['evidence_case'];
            if (isset($row['accepted_revision'])) $this->operations[] = (int)$row['installation_case_id'];
        }
    }

    public function check(array $cases, int $depth): void
    {
        $operations = array_count_values($this->operations);
        $installers = array_count_values($this->installers);
        ksort($operations);
        ksort($installers);
        assertSameValue(array_fill_keys($cases, $depth), $operations, 'operations by changed case');
        assertSameValue(array_fill_keys($cases, 2 * $depth), $installers, 'assignments by changed case');
    }

    public function checkPlans(Connection $db, int $depth): void
    {
        sort($this->versions);
        assertSameValue(range(6101, 6343), $this->versions, 'versions of all 243 cases');
        assertSameValue(2, count($this->historySql), 'one evidence query and one assignment join');
        $visits = [];
        foreach ($this->historySql as [$sql, $params]) {
            // Execute a separate copy on stable data, using exactly the captured SQL and bindings.
            $json = $db->createCommand('ANALYZE FORMAT=JSON '.$sql, $params)->queryScalar();
            self::visits(json_decode($json, true, flags: JSON_THROW_ON_ERROR), $visits);
        }
        // Operations are visited once for the evidence and once for the assignment join.
        assertSameValue(2 * $depth, $visits['o'] ?? null, 'actual operation visits');
        assertSameValue(2 * $depth, $visits['i'] ?? null, 'actual assignment visits');
        echo "depth=$depth versions=243 reused=242 rows=$depth/".(2 * $depth)." visits={$visits['o']}/{$visits['i']}\n";
    }

    private static function visits(array $node, array &$visits): void
    {
        if (isset($node['table_name'], $node['r_rows'], $node['r_loops'])) {
            $table = $node['table_name'];
            $visits[$table] = ($visits[$table] ?? 0) + (int)round($node['r_rows'] * $node['r_loops']);
        }
        foreach ($node as $child) if (is_array($child)) self::visits($child, $visits);
    }
}

/** One synthetic object can have an external decision. Resolve it independently of the indexed route. */
function fullSnapshot(Connection $db, string $p, array $ids): array
{
    $external = $db->createCommand("SELECT decision,source_revision,incident_id,observed_at,generation,reason_code
        FROM {$p}fm2_otiz_admission_events WHERE object_id=4514
        UNION ALL SELECT decision,source_revision,incident_id,observed_at,0,reason_code
        FROM {$p}fm2_otiz_admission_inputs WHERE object_id=4514 ORDER BY generation DESC LIMIT 1")->queryOne();
    $full = [];
    if ($external) {
        $full[4514] = ['decision'=>$external['decision'], 'sourceRevision'=>$external['source_revision'],
            'incidentId'=>$external['incident_id'], 'observedAt'=>$external['observed_at'],
            'generation'=>(int)$external['generation'], 'reasonCode'=>$external['reason_code']];
    }
    return $full + (new MariaDbNativeOtizAdmission($db, $p))->display(array_diff($ids, array_keys($full)));
}

function checkMatrix(Connection $db, PreopeningFixture $http, int $depth, int $paidId, OtizDisplayProjection $projection): void
{
    $p = $http->p;
    $admin = $http->db;
    $ids = range(4512, 4754);
    $access = new MariaDbOtizSettlementV2Access($db, $p);
    $check = static function(string $label, array $decisions, array $cases, string|Closure|null $write = null)
        use ($admin, $access, $ids, $p, $depth): HistoryReads {
        $reads = new HistoryReads();
        $full = null;
        HistoryMatrixCommand::$onCapture = static function(Connection $snapshot) use (&$full, $p, $ids, $admin, $write, $reads): void {
            $full = fullSnapshot($snapshot, $p, $ids);
            // A second session commits after the read view opened but before the actual admissions queries.
            if ($write instanceof Closure) {
                $write();
            } elseif ($write !== null) {
                $admin->query($write);
                assertSameValue(true, $admin->affected_rows > 0, 'commit during capture');
            }
            HistoryMatrixCommand::$reads = $reads;
        };
        try {
            $actual = $access->displayAdmissions($ids);
        } finally {
            HistoryMatrixCommand::$reads = null;
        }
        assertSameValue(null, HistoryMatrixCommand::$onCapture, 'capture observed');
        assertSameValue(243, count($actual), $label);
        foreach ($ids as $id) assertSameValue($full[$id], $actual[$id], "$label: all fields for $id");
        assertSameValue($decisions, array_map(static fn($id) => $actual[$id]['decision'], [4512,4513,4514,4515]), $label);
        $reads->check($cases, $depth);
        echo "$label: equal=243 histories=".count($cases)."\n";
        return $reads;
    };

    $check('unchanged', ['allow','allow','allow','allow'], []);
    changeInstaller($http, 6103);
    $check('same revision', ['allow','allow','unknown','allow'], [6103])->checkPlans($db, $depth);
    seedReconstructions($http);
    $check('new input', ['allow','unknown','unknown','allow'], [6101,6102,6103],
        "INSERT INTO {$p}fm2_otiz_admission_inputs(object_id,source_revision,decision,observed_at)
         VALUES(4514,'input','allow','2026-09-10T00:00:00+03:00')");
    $check('event over input', ['allow','unknown','allow','allow'], [6101,6102],
        "INSERT INTO {$p}fm2_otiz_admission_events(object_id,source_revision,decision,reason_code,observed_at)
         VALUES(4514,'mixed','blocked','COMPOSITION_MISMATCH','2026-09-10T00:00:00+03:00')");

    $publisher = new MariaDbOtizDisplayPreparation($db, $p);
    $publisher->run($projection);
    assertSameValue(true, $publisher->verify($projection), 'verify finance-bound reconstruction');
    $check('published reconstruction', ['allow','unknown','blocked','allow'], [6102]);
    $drafts = seedDrafts($http, $ids);
    $register = new MariaDbOtizCalculationRegister($db, $p);
    $page = static function(string $filter, string $year, int $number, int $total, array $expectedIds) use ($register, $depth): void {
        $key = getenv('FMONITOR_OTIZ_DISPLAY_KEY');
        try {
            HistoryMatrixCommand::$reads = $indexedReads = new HistoryReads();
            $indexed = $register->read($filter, $year, $number);
            putenv('FMONITOR_OTIZ_DISPLAY_KEY');
            HistoryMatrixCommand::$reads = $fullReads = new HistoryReads();
            $full = $register->read($filter, $year, $number);
        } finally {
            HistoryMatrixCommand::$reads = null;
            putenv('FMONITOR_OTIZ_DISPLAY_KEY='.$key);
        }
        if ($filter === 'drafts' && $year === '2026' && $number === 1) {
            // 225 objects minus one external decision and one unpublished unknown.
            assertSameValue(223, count($indexedReads->versions), 'page uses versioned reads');
            $indexedReads->check([6102], $depth);
            $fullReads->check(array_values(array_diff(range(6101,6325), [6103])), $depth);
        }
        assertSameValue($total, $indexed['total'], 'filter total '.$filter);
        assertSameValue($expectedIds, array_map('intval', array_column($indexed['rows'], 'id')), 'page membership '.$filter);
        assertSameValue(true, $full === $indexed, "entire page $filter/$year/$number");
    };
    $page('drafts', '2026', 1, 26, array_reverse(array_slice($drafts, 1, 25)));
    $page('drafts', '2026', 2, 26, [$drafts[0]]);
    $page('drafts', '2025', 1, 1, [$drafts[26]]);
    $page('history', '2026', 1, 1, [$paidId]);
    $page('waiting', '2026', 1, 0, []);

    $paid = ['allow','unknown','blocked','allow'];
    $unpaid = ['unknown','unknown','blocked','allow'];
    $check('deactivate claim', $paid, [6102],
        "UPDATE {$p}fm2_otiz_entitlement_claims SET active=0 WHERE source_id='case-6101-item-28'");
    $check('restore claim', $unpaid, [6101,6102],
        "UPDATE {$p}fm2_otiz_entitlement_claims SET active=1 WHERE source_id='case-6101-item-28'");
    $check('reduce allocation', $paid, [6102], "UPDATE {$p}fm2_otiz_payment_allocations SET amount_cents=amount_cents-1");
    $check('restore allocation', $unpaid, [6101,6102], "UPDATE {$p}fm2_otiz_payment_allocations SET amount_cents=amount_cents+1");
    $check('change installer', $paid, [6102], static fn() => changeInstaller($http, 6104));
    $check('reverse payment', ['allow','unknown','blocked','unknown'], [6102,6104],
        "INSERT INTO {$p}fm2_otiz_payment_reversals(payment_id,amount_cents,reason,created_at)
         SELECT id,amount_cents,'fixture',created_at FROM {$p}fm2_otiz_payment_facts");
    $check('after reversal', ['unknown','unknown','blocked','unknown'], [6101,6102,6104]);
    $page('history', '2026', 1, 0, []);
    $page('waiting', '2026', 1, 1, [$paidId]);
    $page('all', '2026', 2, 27, [$drafts[0],$paidId]);
    echo "depth=$depth: 8 register pages matched, 2025/2026, drafts/history/waiting/all\n";
}

function runHistoryMatrix(int $depth, ?Closure $measure = null): void
{
    $tag = bin2hex(random_bytes(8));
    $root = realpath(sys_get_temp_dir()).'/otiz-matrix-'.$tag;
    $control = $root.'/control';
    $names = ['runtime'=>'web_'.$tag, 'import'=>'import_'.$tag, 'owner'=>'owner_'.$tag];
    $fixture = new InspectionFixture(dirname(__DIR__, 2));
    $http = $fixture->http;
    $admin = $http->db;
    $p = $http->p;
    $db = null;
    try {
        $fixture->open();
        assertSameValue(true, InspectionHistoryVersionSchemaMigration::apply($admin, $p)['applied'], 'version migration');
        $passwords = ['runtime'=>$http->dmlPassword, 'import'=>bin2hex(random_bytes(20))];
        assertSameValue(true, InspectionHistoryAccountSchemaMigration::install($admin, $p, $p, $names, $passwords), 'atomic profiles');
        $http->start(['FMONITOR_INSPECTION_WRITE_MODE'=>'atomic', 'FMONITOR_DB_USER'=>$names['runtime']], null, true);
        $port = getenv('FMONITOR_TEST_DB_PORT');
        $db = new Connection(['commandClass'=>HistoryMatrixCommand::class, 'charset'=>'utf8mb4',
            'dsn'=>"mysql:host=127.0.0.1;port=$port;dbname={$http->database}",
            'username'=>$names['runtime'], 'password'=>$passwords['runtime']]);
        $paidId = seedPaidHistory($fixture, $db, $depth);
        cloneHistories($http, $depth);
        $generation = bin2hex(random_bytes(16));
        $admin->query("INSERT INTO {$p}fm2_checklist_generation VALUES (1,UNHEX('$generation'))");
        foreach ([$root, $root.'/v2', $root.'/v3', $control] as $path) mkdir($path, 0700);
        putenv('FMONITOR_OTIZ_DISPLAY_DIR='.$root.'/v2');
        putenv('FMONITOR_OTIZ_HISTORY_DIR='.$root.'/v3');
        putenv('FMONITOR_OTIZ_DISPLAY_KEY='.bin2hex(random_bytes(32)));
        $projection = OtizDisplayProjection::configured(new OtizHistoryEpoch('authoritative', $generation));
        $preparation = new MariaDbOtizDisplayPreparation($db, $p);
        assertSameValue(243, $preparation->run($projection), 'published ordinary cases');
        assertSameValue(true, $preparation->verify($projection), 'verified v3');
        $state = ['source'=>'authoritative', 'generation'=>$generation, 'phase'=>'active'];
        touch($control.'/gate.lock');
        file_put_contents($control.'/state.json', json_encode($state, JSON_THROW_ON_ERROR));
        chmod($control.'/gate.lock', 0440);
        chmod($control.'/state.json', 0440);
        chmod($control, 0550);
        putenv('FMONITOR_OTIZ_HISTORY_CONTROL='.$control);
        if ($measure) $measure($db,$fixture,$depth,$root,$names,$projection);
        else checkMatrix($db, $http, $depth, $paidId, $projection);
    } finally {
        $db?->close();
        $admin->rollback();
        $admin->query("DROP USER IF EXISTS '{$names['runtime']}'@'%','{$names['import']}'@'%','{$names['owner']}'@'localhost'");
        $fixture->close();
        putenv('FMONITOR_OTIZ_HISTORY_CONTROL');
        if (is_dir($control)) chmod($control, 0700);
        foreach ([$http->artifacts, $control, $root.'/v3', $root.'/v2', $root] as $dir) {
            if (!is_dir($dir)) continue;
            foreach (glob($dir.'/*') as $path) unlink($path);
            rmdir($dir);
        }
    }
}

putenv('FMONITOR_INSPECTION_WRITE_MODE=atomic');
putenv('FMONITOR_OTIZ_HISTORY_SOURCE=authoritative');
if (realpath($_SERVER['SCRIPT_FILENAME'])===__FILE__) {
    foreach ([9, 99] as $depth) runHistoryMatrix($depth);
}
