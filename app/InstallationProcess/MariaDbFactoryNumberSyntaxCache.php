<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Batched append-only cache for deterministic local syntax parsing only. */
final class MariaDbFactoryNumberSyntaxCache
{
    public static function create(\mysqli $db, string $prefix, callable $clock):self{return new self($db,$prefix,$clock);}
    public function __construct(private \mysqli$db,private string$prefix,private mixed$clock)
    {if(preg_match('/^[A-Za-z0-9_]{0,25}$/D',$prefix)!==1)throw new \InvalidArgumentException('INVALID_TABLE_PREFIX');}
    public function load(array$rawAddresses,string$rulesVersion):array
    {
        $hashes=[];foreach($rawAddresses as$raw)if(is_string($raw))$hashes[hash('sha256',$rulesVersion."\0".$raw)]=true;$out=[];
        foreach(array_chunk(array_keys($hashes),500)as$chunk){if($chunk===[])continue;$marks=implode(',',array_fill(0,count($chunk),'?'));$s=$this->db->prepare("SELECT request_sha256,evidence_json,evidence_sha256 FROM `{$this->prefix}fm2_factory_house_cache` WHERE rules_version=? AND request_sha256 IN({$marks}) ORDER BY entry_version DESC");$s->execute(array_merge([$rulesVersion],$chunk));foreach($s->get_result()->fetch_all(MYSQLI_ASSOC)as$row){$key=$row['request_sha256'];if(isset($out[$key]))continue;if(!hash_equals($row['evidence_sha256'],hash('sha256',$row['evidence_json'])))throw new \RuntimeException('FACTORY_SYNTAX_CACHE_INVALID');$e=json_decode($row['evidence_json'],true,64,JSON_THROW_ON_ERROR);if(!is_array($e)||!array_key_exists('parsed',$e)||($e['parsed']!==null&&!is_array($e['parsed'])))throw new \RuntimeException('FACTORY_SYNTAX_CACHE_INVALID');$out[$key]=$e['parsed'];}}
        return$out;
    }
    public function append(array$entries,string$rulesVersion):void
    {
        if($entries===[])return;$now=($this->clock)();$captured=MariaDbFactoryNumberReconciliationStore::sqlTime($now);$expires='9999-12-31 23:59:59.999999';$sql="INSERT IGNORE INTO `{$this->prefix}fm2_factory_house_cache`(entry_id,request_sha256,entry_version,result,catalog_revision,rules_version,captured_at_utc,expires_at_utc,evidence_json,evidence_sha256)VALUES(?,?,1,?,'local-syntax-only',?,?,?,?,?)";$s=$this->db->prepare($sql);
        foreach($entries as$key=>$e){if(preg_match('/^[0-9a-f]{64}$/D',(string)$key)!==1||!is_array($e)||!array_key_exists('parsed',$e))throw new \InvalidArgumentException('INVALID_SYNTAX_CACHE');$json=MariaDbFactoryNumberReconciliationStore::json($e);if(strlen($json)>1048576)throw new \LengthException('FACTORY_SYNTAX_CACHE_TOO_LARGE');$id=self::uuid(hash('sha256',$rulesVersion."\0".$key));$result=$e['parsed']===null?'negative':'accepted';$s->execute([$id,$key,$result,$rulesVersion,$captured,$expires,$json,hash('sha256',$json)]);}
    }
    private static function uuid(string$h):string{$h[12]='4';$h[16]=dechex((hexdec($h[16])&3)|8);return substr($h,0,8).'-'.substr($h,8,4).'-'.substr($h,12,4).'-'.substr($h,16,4).'-'.substr($h,20,12);}
}
