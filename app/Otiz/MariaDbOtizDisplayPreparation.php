<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use yii\db\Connection;

/** Operator-initiated read model rebuild. No writes to the source database. */
final class MariaDbOtizDisplayPreparation
{
    private int $processed = 0;

    public function __construct(private Connection $db, private string $prefix) {}

    public function processed(): int
    {
        return $this->processed;
    }

    public function run(OtizDisplayProjection $projection): int
    {
        $this->processed = 0;
        return $projection->publish(function (): \Generator {
            $after = 0;
            do {
                // The lock spans all batches, but each read view lasts for one batch only.
                [$ids, $entries] = MariaDbOtizReadCapture::run($this->db, function (Connection $db) use ($after): array {
                    $ids = $db->createCommand("SELECT DISTINCT legacy_installation_object_id
                        FROM `{$this->prefix}fm2_installation_cases`
                        WHERE process_state IN ('working','completed') AND legacy_installation_object_id > :after
                        ORDER BY legacy_installation_object_id LIMIT 100", [':after'=>$after])->queryColumn();
                    if (!$ids) return [[], []];
                    $ids = array_map('intval', $ids);
                    if (end($ids) <= $after) throw new \RuntimeException('OTIZ_DISPLAY_INVALID_CURSOR');
                    $native = new MariaDbNativeOtizAdmission($db, $this->prefix);
                    return [$ids, $native->projectionRows($ids)];
                });
                $this->processed += count($ids);
                yield from $entries;
                $after = (int)end($ids);
            } while (count($ids) === 100);
        });
    }
}
