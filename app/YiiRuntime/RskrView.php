<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime;

use FMonitor2\InstallationProcess\MariaDbRskrProjection;
use Yii;

/** Только для пользователя, уже допущенного к штатному экрану ФМ. */
final class RskrView
{
    public const FILTERS = [''=>'Все объекты', 'remarks'=>'Есть замечания', 'incomplete'=>'Неполные данные ПСД'];
    private array $cache = [];

    private function __construct(private MariaDbRskrProjection $projection, private array $allowed, private bool $diagnostics, private string $contract) {}

    public static function forActor(int $actor): ?self
    {
        $root = (string)getenv('FMONITOR_SESSION_STATE_ROOT');
        if ($root === '' || $root[0] !== '/' || $actor < 1) return null;
        $file = $root.'/rskr-view.json';
        if (!is_file($file) || is_link($file) || !is_readable($file) || (fileperms($file) & 0077) !== 0
            || !Yii::$app->canonicalAccess->checkAccess($actor,'objects.read')) return null;
        $raw = @file_get_contents($file, false, null, 0, 1048577);
        if (!$raw || strlen($raw) > 1048576) return null;
        $scope = json_decode($raw,true,8);
        $grant = $scope['users'][$actor] ?? null;
        $ids = $grant['objects'] ?? null;
        if (($scope['enabled'] ?? null) !== true || !is_string($scope['contract'] ?? null) || trim($scope['contract']) === ''
            || !is_string($scope['year'] ?? null) || !preg_match('/^20[0-9]{2}$/D',$scope['year'])
            || !is_array($ids) || !array_is_list($ids) || !$ids || count($ids) > 20000) return null;
        foreach ($ids as $id) if (!is_int($id) || $id < 1) return null;
        $reader = new MariaDbRskrProjection(Yii::$app->db, (string)getenv('FMONITOR_PROCESS_TABLE_PREFIX'), $scope['contract'], $scope['year'], (string)getenv('FMONITOR_LEGACY_TABLE_PREFIX'));
        return new self($reader, array_fill_keys($ids,true), ($grant['diagnostics'] ?? false) === true, $scope['contract']);
    }

    public function card(int $id): ?array
    {
        if (!isset($this->allowed[$id])) return null;
        try {
            $row = $this->projection->read([$id], $this->diagnostics)[$id] ?? [];
            if (!empty($row['design']) || !empty($row['replacement'])) $row['contract'] = $this->contract;
            return $row;
        } catch (\Throwable) {
            return ['unavailable'=>true];
        }
    }

    public function read(array $ids): array
    {
        $selected = array_intersect_key($this->allowed, array_fill_keys($ids,true));
        $missing = array_keys(array_diff_key($selected,$this->cache));
        if ($missing) {
            try {
                $this->cache += $this->projection->read($missing, $this->diagnostics, false);
            } catch (\Throwable) {
                $this->cache += array_fill_keys($missing, ['unavailable'=>true]);
            }
        }
        return array_intersect_key($this->cache,$selected);
    }

    public function matching(string $filter): array
    {
        $rows = $this->read(array_keys($this->allowed));
        foreach ($rows as $row) if (isset($row['unavailable'])) throw new \RuntimeException('RSKR_UNAVAILABLE');
        return array_keys(array_filter($rows, static function(array $row) use ($filter): bool {
            $design = $row['design']['facts'] ?? [];
            $status = $row['replacement']['facts'] ?? [];
            return match ($filter) {
                'remarks'=>mb_stripos(($status['psdStatus'] ?? '').' '.($status['tzkStatus'] ?? ''),'замечан') !== false,
                'incomplete'=>!isset($design['psdPlanStart'],$design['psdPlanEnd'],$status['psdStatus'],$status['psdChanged']),
                default=>throw new \InvalidArgumentException(),
            };
        }));
    }

    public static function date(?string $value): string
    {
        if (!$value) return 'Нет данных';
        if (strlen($value) === 7) return substr($value,5,2).'.'.substr($value,0,4);
        $date = substr($value,8,2).'.'.substr($value,5,2).'.'.substr($value,0,4);
        return $date.(strlen($value) > 10 ? ' '.substr($value,11,5) : '').(str_ends_with($value,'Z') ? ' UTC' : '');
    }

    public static function summary(array $row): string
    {
        if (isset($row['unavailable'])) return 'РСКР временно недоступна';
        $facts = $row['replacement']['facts'] ?? [];
        $design = $row['design']['facts'] ?? [];
        if (!$facts && !$design) return match ($row['reason'] ?? null) {
            'unbound'=>'Нет привязки', 'pending'=>'Ожидает проверки', 'revoked'=>'Привязка отозвана',
            'stale'=>'Ключ объекта изменился', 'ambiguous'=>'Неоднозначная привязка', 'no_facts'=>'Нет точных совпадений',
            default=>'Нет подтверждённых сведений',
        };
        $summary = match ($facts['result'] ?? null) {
            'conflict'=>'Заявки ТМЦ расходятся', 'missing'=>'Нет строки ТМЦ',
            default=>'ПСД: '.($facts['psdStatus'] ?? 'статус не указан'),
        };
        if (!empty($facts['tzkStatus'])) $summary .= ' · ТЗК: '.$facts['tzkStatus'];
        if (!empty($design['lastAct'])) $summary .= ' · Акт от '.self::date($design['lastAct']);
        return $summary;
    }
}
