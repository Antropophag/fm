<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Notification state shares the caller's transaction with the durable outbox. */
final readonly class MariaDbFactoryNumberNotificationStore
{
    public static function create(\mysqli $db,string $prefix):self{return new self($db,$prefix);}
    private function __construct(private \mysqli $db,private string $prefix)
    {MariaDbSchemaInspector::validateTablePrefix($prefix);}
    public function requireTransaction():void
    {if((int)$this->db->query('SELECT @@in_transaction')->fetch_column()!==1)throw new \LogicException('NOTIFICATION_TRANSACTION_REQUIRED');}
    public function lockedProblems(string $scope):array
    {$query=$this->db->prepare('SELECT * FROM '.$this->table().' WHERE scope_key=? FOR UPDATE');$query->execute([$scope]);return $query->get_result()->fetch_all(MYSQLI_ASSOC);}
    public function append(string $scope,array $item,int $generation,string $now):void
    {$this->execute('INSERT INTO '.$this->table().'(scope_key,problem_key,category,problem_fingerprint,generation,active,first_seen_at_utc,last_seen_at_utc,resolved_at_utc)VALUES(?,?,?,?,?,1,?,?,NULL)',[$scope,$item['key'],$item['category'],$item['fingerprint'],$generation,$now,$now]);}
    public function observe(string $scope,array $item,int $generation,string $now):void
    {$this->execute('UPDATE '.$this->table().' SET category=?,problem_fingerprint=?,generation=?,active=1,last_seen_at_utc=?,resolved_at_utc=NULL WHERE scope_key=? AND problem_key=?',[$item['category'],$item['fingerprint'],$generation,$now,$scope,$item['key']]);}
    public function resolve(string $scope,string $key,string $now):void
    {$this->execute('UPDATE '.$this->table().' SET active=0,resolved_at_utc=? WHERE scope_key=? AND problem_key=?',[$now,$scope,$key]);}
    private function table():string{return '`'.$this->prefix.FactoryNumberNotificationSchemaMigration::TABLE.'`';}
    private function execute(string $sql,array $values):void
    {$query=$this->db->prepare($sql);$query->execute($values);}
}
