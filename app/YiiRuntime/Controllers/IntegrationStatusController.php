<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\Jobs\MariaDbBitrixDocumentationStatusRead;
use FMonitor2\InstallationProcess\MariaDbIntegrationRunRead;
use FMonitor2\InstallationProcess\MariaDbAddressReconciliationRead;
use FMonitor2\YiiRuntime\IntegrationInfrastructure;
use FMonitor2\Jobs\MariaDbProcessSignals;
use FMonitor2\Jobs\MariaDbMailStatusRead;
use Throwable;
use FMonitor2\YiiRuntime\IntegrationMonitor;
use Yii;
use yii\db\Connection;
use yii\db\Query;
use yii\filters\AccessControl;
use yii\web\ForbiddenHttpException;

final class IntegrationStatusController extends PilotController
{
    private int $pageSize = 25;

    public $layout = false;

    public function behaviors(): array
    {
        return ['access' => ['class' => AccessControl::class, 'rules' => [[
            'allow' => true,
            'actions' => ['index'],
            'roles' => ['access.administer'],
        ]], 'denyCallback' => function (): void {
            if (Yii::$app->user->isGuest) {
                Yii::$app->user->setReturnUrl(Yii::$app->request->url);
                Yii::$app->response->statusCode = 303;
                Yii::$app->response->headers->set('Location', '/pilot/login');
                return;
            }
            throw new ForbiddenHttpException();
        }]];
    }

    public function actionIndex(): string
    {
        $tab = Yii::$app->request->get('tab');
        $size = Yii::$app->request->get('pageSize');
        $this->pageSize = in_array($size, ['25','50','100'], true) ? (int)$size : 25;
        if (!is_string($tab) || ($tab !== 'jobs' && !isset(IntegrationMonitor::SOURCES[$tab]))) {
            $tab = 'documents';
        }
        $run = Yii::$app->request->get('run');
        $pages = [
            'mailRuns' => $this->page('mailRunsPage'),
            'addressesRuns' => $this->page('addressesRunsPage'),
            'workforceRuns' => $this->page('workforceRunsPage'),
            'equipmentRuns' => $this->page('equipmentRunsPage'),
            'documents' => $this->page('documentsPage'),
            'workforce' => $this->page('workforcePage'),
            'equipment' => $this->page('equipmentPage'),
            'jobs' => $this->page('jobsPage'),
        ];
        $db = Yii::$app->db;
        try {
            $prefix = (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX');
            $infrastructure = IntegrationInfrastructure::read($db, getenv());
            $documentReader = new MariaDbBitrixDocumentationStatusRead($db, $prefix, $this->pageSize);
            $documents = $this->safeRead(fn(): array => $documentReader->read($pages['documents']));
            $workforce = $this->safeRead(fn(): array => $this->workforce($db, $pages['workforce']));
            $equipment = $this->safeRead(fn(): array => $this->equipment($db, $pages['equipment']));
            $osticket = $this->safeRead(fn(): array => $this->osticket($db));
            $jobs = $this->safeRead(fn(): array => $this->jobs($db, $pages['jobs']));
            $processes = $this->safeRead(fn(): array => (new MariaDbProcessSignals())->read($db, $prefix, (string) getenv('FMONITOR_SESSION_INSTANCE')));
            $reader = new MariaDbIntegrationRunRead($db, $prefix, $documentReader, $this->pageSize);
            $addresses = new MariaDbAddressReconciliationRead($db, $prefix, $this->pageSize);
            $mail = new MariaDbMailStatusRead($db, $prefix, $this->pageSize);
            $histories = [
                'addresses'=>$this->safeRead(fn(): array => $addresses->history($pages['addressesRuns'])),
                'mail'=>$this->safeRead(fn(): array => $mail->history($pages['mailRuns'])),
            ];
            foreach (['workforce', 'equipment'] as $source) {
                $histories[$source] = $this->safeRead(fn(): array => $reader->history($source, $pages[$source.'Runs']));
            }
            $detail = null;
            if ($run !== null && !in_array($tab, ['jobs','osticket'], true)) {
                $detail = is_string($run) && strlen($run) <= 64
                    ? $this->safeRead(fn(): array => match ($tab) {
                        'addresses' => $addresses->detail($run, $this->page('detailPage')),
                        'mail' => $mail->detail($run, $this->page('detailPage')),
                        default => $reader->detail($tab, $run, $this->page('detailPage')),
                    } ?? ['missing' => true])
                    : ['missing' => true];
            }
        } finally {
            $db->close();
        }
        return $this->render('@app/app/YiiRuntime/Views/integration-status', [
            'identity' => Yii::$app->user->identity,
            'processes' => $processes,
            'infrastructure' => $infrastructure,
            'tab' => $tab,
            'histories' => $histories,
            'detail' => $detail,
            'documents' => $documents,
            'workforce' => $workforce,
            'equipment' => $equipment,
            'jobs' => $jobs,
            'osticket' => $osticket,
            'pages' => $pages,
            'pageSize' => $this->pageSize,
        ]);
    }

    private function page(string $name): int
    {
        $value = Yii::$app->request->get($name, '1');
        if (!is_string($value) || preg_match('/^[1-9]\d{0,8}$/D', $value) !== 1) {
            return 1;
        }
        return min((int) $value, 1000000);
    }

    private function safeRead(callable $reader): array
    {
        try {
            return $reader();
        } catch (Throwable) {
            return ['available' => false, 'rows' => [], 'total' => 0, 'attempt' => null, 'success' => null];
        }
    }

    private function workforce(Connection $db, int $page): array
    {
        $columns = ['status','started_at','observed_at','completed_at','failure_code','page_count','delivered_count','material_change_count','missing_count'];
        $runs = (new Query())->addSelect($columns)->from($this->table('fm2_workforce_sync_runs'))->orderBy(['started_at' => SORT_DESC, 'run_id' => SORT_DESC])->limit(1)->all($db);
        $success = (new Query())->addSelect($columns)->from($this->table('fm2_workforce_sync_runs'))->where(['status' => 'completed'])->orderBy(['completed_at' => SORT_DESC, 'run_id' => SORT_DESC])->limit(1)->all($db);
        $catalog = (new Query())->from($this->table('fm2_workforce_catalog'))->where(['reconciliation_state' => 'missing_from_delivery']);
        $total = (int) $catalog->count('*', $db);
        $page = $this->boundedPage($page, $total);
        $offset = ($page - 1) * $this->pageSize;
        $rows = $catalog->addSelect(['installer_tab_id','fio','position','employment_status','workforce_source_updated_at'])->orderBy(['installer_tab_id' => SORT_ASC])->limit($this->pageSize)->offset($offset)->all($db);
        return ['available' => true, 'attempt' => $runs[0] ?? null, 'success' => $success[0] ?? null, 'rows' => $rows, 'total' => $total, 'page' => $page];
    }

    private function equipment(Connection $db, int $page): array
    {
        $columns = ['status','reason','observed_at','receipt_json'];
        $runs = (new Query())->addSelect($columns)->from($this->table('fm2_equipment_fact_runs'))->orderBy(['observed_at' => SORT_DESC, 'run_id' => SORT_DESC])->limit(1)->all($db);
        $success = (new Query())->addSelect($columns)->from($this->table('fm2_equipment_fact_runs'))->where(['status' => 'completed'])->orderBy(['observed_at' => SORT_DESC, 'run_id' => SORT_DESC])->limit(1)->all($db);
        foreach ([$runs, $success] as $set) {
            if (isset($set[0]['receipt_json'])) {
                json_decode((string) $set[0]['receipt_json'], true, 16, JSON_THROW_ON_ERROR);
            }
        }
        $diagnostics = (new Query())->from($this->table('fm2_equipment_fact_diagnostics'))->where(['reason' => ['OBJECT_NOT_FOUND','OBJECT_AMBIGUOUS','object_not_found','object_ambiguous']]);
        $total = (int) $diagnostics->count('*', $db);
        $page = $this->boundedPage($page, $total);
        $offset = ($page - 1) * $this->pageSize;
        $rows = $diagnostics->addSelect(['source_order_hmac','reason','created_at'])->orderBy(['id' => SORT_ASC])->limit($this->pageSize)->offset($offset)->all($db);
        return ['available' => true, 'attempt' => $this->equipmentRun($runs[0] ?? null), 'success' => $this->equipmentRun($success[0] ?? null), 'rows' => $rows, 'total' => $total, 'page' => $page];
    }

    private function equipmentRun(?array $run): ?array
    {
        if ($run === null) return null;
        $receipt = json_decode((string) $run['receipt_json'], true, 16, JSON_THROW_ON_ERROR);
        $run['counts'] = [];
        foreach (['matched', 'changed', 'unchanged', 'unmatched', 'ambiguous'] as $key) {
            if (isset($receipt[$key]) && is_int($receipt[$key]) && $receipt[$key] >= 0) $run['counts'][$key] = $receipt[$key];
        }
        unset($run['receipt_json']);
        return $run;
    }

    private function osticket(Connection $db): array
    {
        $sync = (new Query())->addSelect(['through_at','last_success','failure'])
            ->from($this->table('fm2_osticket_sync'))->where(['id'=>1])->one($db);
        $job = (new Query())->addSelect(['job_id','status'])->from($this->table('fm2_jobs'))
            ->where(['job_type'=>'osticket.sync'])->orderBy(['job_id'=>SORT_DESC])->one($db);
        $started = (new Query())->from(['e'=>$this->table('fm2_job_events')])
            ->innerJoin(['j'=>$this->table('fm2_jobs')], 'j.job_id=e.job_id')
            ->where(['j.job_type'=>'osticket.sync','e.event_type'=>'claimed'])->max('e.occurred_at_utc',$db);
        $through = $sync['through_at'] ?? null;
        $failure = $sync['failure'] ?? null;
        $status = match (true) {
            getenv('FMONITOR_OSTICKET_ENABLED') !== '1' => 'disabled',
            $failure === 'OSTICKET_AUTH_FAILED' => 'auth-paused',
            $failure === 'OSTICKET_RESUMING' => 'pending',
            !$through => 'bootstrap',
            $failure !== null || ($job['status'] ?? '') === 'dead' => 'failed',
            strtotime($through.' UTC') < time()-7200 => 'stale',
            in_array($job['status'] ?? '', ['ready','leased','retry_scheduled'],true) => $job['status'],
            !$started => 'imported',
            ($job['status'] ?? '') === 'completed' && !empty($sync['last_success']) => 'completed',
            default => 'unavailable',
        };
        return ['available'=>true,'attempt'=>['started_at'=>$started,'status'=>$status],
            'success'=>['finished_at'=>$sync['last_success'] ?? null],'through'=>$through,
            'count'=>(int)(new Query())->from($this->table('fm2_osticket_versions'))->count('DISTINCT number',$db)];
    }

    private function jobs(Connection $db, int $page): array
    {
        $jobs = (new Query())->from($this->table('fm2_jobs'))->where(['status' => 'dead']);
        $total = (int) $jobs->count('*', $db);
        $page = $this->boundedPage($page, $total);
        $offset = ($page - 1) * $this->pageSize;
        $rows = $jobs->addSelect(['job_id','job_type','attempt','created_at_utc','completed_at_utc','failure_code'])->orderBy(['job_id' => SORT_ASC])->limit($this->pageSize)->offset($offset)->all($db);
        return ['available' => true, 'rows' => $rows, 'total' => $total, 'page' => $page, 'attempt' => null, 'success' => null];
    }

    private function boundedPage(int $page, int $total): int
    {
        return min($page, max(1, (int) ceil($total / $this->pageSize)));
    }

    private function table(string $name): string
    {
        $prefix = (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX');
        if (preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) throw new \RuntimeException('Invalid table prefix.');
        return $prefix.$name;
    }
}
