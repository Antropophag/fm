<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class MariaDbBitrixOrderDocumentLinks
{
    private const BATCH_SIZE = 250;
    private string $table;

    public function __construct(private \mysqli $db, string $prefix = '')
    {
        MariaDbSchemaInspector::validateTablePrefix($prefix);
        $this->table = $prefix.'fm2_bitrix_order_document_links';
    }

    public static function for(\mysqli $db, string $prefix): self
    {
        return new self($db, $prefix);
    }

    public function current(): array
    {
        return $this->db->query("SELECT CAST(source_folder_id AS CHAR) AS sourceFolderId,
            source_folder_name AS sourceFolderName, order_number AS orderNumber, url
            FROM `{$this->table}` ORDER BY source_folder_id, order_number")->fetch_all(MYSQLI_ASSOC);
    }

    /** @param array<string,array{string,string,string,string}> $incoming Validated snapshot keyed by folder and order. */
    public function replaceCurrent(array $incoming): array
    {
        $this->db->begin_transaction();
        try {
            // The URL cache predates the HTTP requests. Compare with the locked projection instead.
            $current = $this->db->query("SELECT source_folder_id,source_folder_name,order_number,url
                FROM `{$this->table}` FOR UPDATE");
            $removed = $changed = [];
            $unchanged = 0;
            while ([$id, $name, $order, $url] = $current->fetch_row()) {
                $key = $id."\0".$order;
                if (!isset($incoming[$key])) {
                    $removed[] = [$id, $order];
                    continue;
                }
                $row = $incoming[$key];
                if ($row[1] !== $name || $row[3] !== $url) {
                    $changed[] = $row;
                } else {
                    ++$unchanged;
                }
                unset($incoming[$key]);
            }
            $current->free();
            foreach (array_chunk($removed, self::BATCH_SIZE) as $batch) {
                $pairs = implode(',', array_fill(0, count($batch), '(?,?)'));
                $this->db->execute_query("DELETE FROM `{$this->table}` WHERE (source_folder_id,order_number) IN ($pairs)", array_merge(...$batch));
            }
            $this->writeBatches($changed, true);
            $this->writeBatches($incoming, false);
            $this->db->commit();
            return ['inserted'=>count($incoming), 'updated'=>count($changed), 'deleted'=>count($removed), 'unchanged'=>$unchanged];
        } catch (\Throwable $error) {
            try { $this->db->rollback(); } catch (\Throwable) {}
            throw $error;
        }
    }

    private function writeBatches(array $rows, bool $update): void
    {
        $suffix = $update ? ' ON DUPLICATE KEY UPDATE source_folder_name=VALUES(source_folder_name),url=VALUES(url)' : '';
        foreach (array_chunk($rows, self::BATCH_SIZE) as $batch) {
            $values = implode(',', array_fill(0, count($batch), '(?,?,?,?)'));
            $this->db->execute_query("INSERT INTO `{$this->table}` (source_folder_id,source_folder_name,order_number,url)
                VALUES $values$suffix", array_merge(...$batch));
        }
    }
}
