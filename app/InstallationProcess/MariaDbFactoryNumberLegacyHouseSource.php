<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Bounded read-only adapter for retained legacy house identifiers. */
final class MariaDbFactoryNumberLegacyHouseSource
{
    public function __construct(private \mysqli $db,private string $prefix,private int $limit=200000)
    {
        if(strlen($prefix)>25||preg_match('/^[A-Za-z0-9_]*$/D',$prefix)!==1||$limit<1||$limit>200000)throw new \InvalidArgumentException('LEGACY_HOUSE_SOURCE_CONFIGURATION_INVALID');
    }
    public function read():array
    {
        $table="`{$this->prefix}maintable`";$this->db->begin_transaction(MYSQLI_TRANS_START_READ_ONLY);
        $result=null;$rows=[];$failure=null;
        try{
            $result=$this->db->query("SELECT id,regnumber,ordadr_address,ordadr FROM {$table} WHERE regnumber IS NOT NULL AND regnumber<>'' ORDER BY id LIMIT ".($this->limit+1),MYSQLI_USE_RESULT);
            if(!$result instanceof \mysqli_result)throw new \RuntimeException('LEGACY_HOUSE_SOURCE_UNAVAILABLE');
            while($row=$result->fetch_assoc()){
                if(count($rows)>=$this->limit)throw new \LengthException('LEGACY_HOUSE_SOURCE_TOO_LARGE');
                $canonical=['id'=>(string)$row['id'],'regnumber'=>(string)$row['regnumber'],'ordadr_address'=>(string)$row['ordadr_address'],'ordadr'=>(string)$row['ordadr']];
                $canonical['sourceSha256']=hash('sha256',json_encode($canonical,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));$rows[]=$canonical;
            }
        }catch(\Throwable$error){$failure=$error;}
        try{if($result instanceof \mysqli_result)$result->free();}catch(\Throwable$error){$failure??=$error;}
        try{$this->db->rollback();}catch(\Throwable$error){$failure??=$error;}
        if($failure!==null)throw$failure;return$rows;
    }
}
