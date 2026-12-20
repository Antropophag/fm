<?php
declare(strict_types=1);
namespace FMonitor2\Otiz;

use yii\db\Connection;

/** A short, committed read view independent of the financial caller's locks/read view. */
final class MariaDbOtizReadCapture
{
    public static function run(Connection $source, \Closure $read): mixed
    {
        $source->open();
        $connection = clone ($source->getMaster() ?? $source);
        $connection->commandClass = $source->commandClass;
        $connection->commandMap = $source->commandMap;
        $connection->enableSlaves = false;
        $connection->slaves = [];
        $connection->masters = [];
        $connection->enableQueryCache = false;
        // A persistent PDO can reuse a physical session; captures must own theirs.
        $connection->attributes = array_replace($connection->attributes ?? [], [\PDO::ATTR_PERSISTENT => false]);
        try {
            $connection->open();
            $connection->createCommand('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ')->execute();
            $connection->createCommand('START TRANSACTION WITH CONSISTENT SNAPSHOT, READ ONLY')->execute();
            return $read($connection);
        } finally {
            try {
                if ($connection->isActive && $connection->pdo->inTransaction()) {
                    $connection->pdo->rollBack();
                }
            } finally {
                $connection->close();
            }
        }
    }
}
