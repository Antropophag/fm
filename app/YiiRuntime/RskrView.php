<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime;

use FMonitor2\InstallationProcess\MariaDbRskrProjection;
use Yii;

/** Только для пользователя, уже допущенного к штатному экрану ФМ. */
final class RskrView
{
    public const FILTERS = [''=>'Все объекты', 'remarks'=>'Есть замечания', 'incomplete'=>'Неполные данные ПСД'];
    private const MAX_OBJECTS = 20000;
    private array $cache = [];

    /**
     * @param array<int,array{projection:MariaDbRskrProjection,contract:string,diagnostics:bool}> $scopes
     * @param array<int,int> $allowed ID объекта → индекс единственной разрешённой области.
     */
    private function __construct(private array $scopes, private array $allowed) {}

    public static function forActor(int $actor): ?self
    {
        $root = (string)getenv('FMONITOR_SESSION_STATE_ROOT');
        if ($root === '' || $root[0] !== '/' || $actor < 1) return null;
        $file = $root.'/rskr-view.json';
        if (!is_file($file) || is_link($file) || !is_readable($file) || (fileperms($file) & 0077) !== 0
            || !Yii::$app->canonicalAccess->checkAccess($actor,'objects.read')) return null;
        $raw = @file_get_contents($file, false, null, 0, 1048577);
        if (!$raw || strlen($raw) > 1048576) return null;
        $config = json_decode($raw,false,8);
        if (($config->enabled ?? null) !== true) return null;
        if (property_exists($config,'scopes')) {
            if (!is_array($config->scopes) || array_diff(array_keys((array)$config),['enabled','scopes'])) return null;
            $programs = $config->scopes;
        } else {
            unset($config->enabled);
            $programs = [$config];
        }

        $seen = $scopes = $allowed = [];
        foreach ($programs as $index=>$program) {
            if (!self::validProgram($program) || isset($seen[$program->contract][$program->year])) return null;
            $seen[$program->contract][$program->year] = true;
            $grant = $program->users->{$actor} ?? null;
            if (!$grant) continue;
            if (count($allowed) + count($grant->objects) > self::MAX_OBJECTS) return null;
            foreach ($grant->objects as $id) {
                if (isset($allowed[$id])) return null;
                $allowed[$id] = $index;
            }
            $scopes[$index] = [
                'projection'=>new MariaDbRskrProjection(Yii::$app->db, (string)getenv('FMONITOR_PROCESS_TABLE_PREFIX'),
                    $program->contract, $program->year, (string)getenv('FMONITOR_LEGACY_TABLE_PREFIX')),
                'contract'=>$program->contract, 'diagnostics'=>$grant->diagnostics ?? false,
            ];
        }
        return $allowed ? new self($scopes,$allowed) : null;
    }

    private static function validProgram(mixed $program): bool
    {
        if (!is_string($program->contract ?? null) || trim($program->contract) === ''
            || !is_string($program->year ?? null) || !preg_match('/^20[0-9]{2}$/D',$program->year)
            || !is_object($program->users ?? null) || !(array)$program->users
            || array_diff(array_keys((array)$program),['contract','year','users'])) return false;
        foreach ((array)$program->users as $user=>$grant) {
            if (!is_int($user) || $user < 1 || !is_array($grant->objects ?? null) || !$grant->objects
                || count($grant->objects) > self::MAX_OBJECTS || array_diff(array_keys((array)$grant),['objects','diagnostics'])
                || (property_exists($grant,'diagnostics') && !is_bool($grant->diagnostics))) return false;
            foreach ($grant->objects as $id) if (!is_int($id) || $id < 1) return false;
        }
        return true;
    }

    public function card(int $id): ?array
    {
        if (!isset($this->allowed[$id])) return null;
        $scope = $this->scopes[$this->allowed[$id]];
        try {
            $row = $scope['projection']->read([$id], $scope['diagnostics'])[$id] ?? [];
            if (!empty($row['design']) || !empty($row['replacement'])) $row['contract'] = $scope['contract'];
            return $row;
        } catch (\Throwable) {
            return ['unavailable'=>true];
        }
    }

    public function read(array $ids): array
    {
        $selected = array_intersect_key($this->allowed, array_fill_keys($ids,true));
        $groups = [];
        foreach (array_diff_key($selected,$this->cache) as $id=>$index) $groups[$index][] = $id;
        foreach ($groups as $index=>$missing) {
            $scope = $this->scopes[$index];
            try {
                $this->cache += $scope['projection']->read($missing, $scope['diagnostics'], false);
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
