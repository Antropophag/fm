<?php
declare(strict_types=1);
namespace FMonitor2\Jobs;
use FMonitor2\InstallationProcess\ErpEquipmentFactsDeliveryConfig;

/** Explicit Jobs configuration; no filesystem, manifest, endpoint or prefix inference. */
final readonly class JobsRuntimeConfiguration
{
    private function __construct(private array $environment,private ?array $factoryRuntime=null) {}
    public static function fromEnvironment(): self
    {
        $environment=getenv();if(!is_array($environment))throw new \InvalidArgumentException();
        $config=new self($environment);
        $path=$config->optionalValue('FMONITOR_ERP_FACTORY_RUNTIME_CONFIG_FILE');
        if($path!==null){
            if($path[0]!=='/')throw new \InvalidArgumentException('CONFIGURATION_INVALID');
            if(file_exists($path)||is_link($path)){
                try{$settings=json_decode($config->boundedJsonFileValue('FMONITOR_ERP_FACTORY_RUNTIME_CONFIG_FILE'),true,64,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('CONFIGURATION_INVALID');}
                $keys=is_array($settings)?array_keys($settings):[];sort($keys);
                if($keys!==['dictionaryEvidence','ownerEmail','scopeKey','version']||$settings['version']!==1
                    ||!is_string($settings['scopeKey'])||preg_match('/^[0-9a-f]{64}$/D',$settings['scopeKey'])!==1
                    ||!is_string($settings['ownerEmail'])||strlen($settings['ownerEmail'])>254||filter_var($settings['ownerEmail'],FILTER_VALIDATE_EMAIL)===false
                    ||!is_array($settings['dictionaryEvidence']))throw new \InvalidArgumentException('CONFIGURATION_INVALID');
                $config=new self($environment,$settings);
            }
        }
        foreach(['HOST','NAME','USER','PASSWORD'] as $suffix){
            $value=$config->value('FMONITOR_DB_'.$suffix);
            if(str_contains($value,"\0"))throw new \InvalidArgumentException();
        }
        $config->port();$config->prefix();return $config;
    }
    public function value(string $name): string
    {
        $value=$this->environment[$name]??null;
        if(!is_string($value)||$value==='')throw new \InvalidArgumentException('Invalid Jobs configuration.');
        return $value;
    }
    public function optionalValue(string $name): ?string
    {
        $value=$this->environment[$name]??null;
        if($value===null||$value==='')return null;
        if(!is_string($value)||str_contains($value,"\0")||preg_match('/[\x00-\x1f\x7f]/',$value)===1)throw new \InvalidArgumentException('Invalid Jobs configuration.');
        return $value;
    }
    public function secretFileValue(string $name): string
    {
        return $this->readSecretFile($this->value($name));
    }
    private function readSecretFile(string $path): string
    {
        $before=@lstat($path);
        if($path[0]!=='/'||$before===false||(($before['mode']&0170000)!==0100000)||is_link($path)||$before['size']<1||$before['size']>4096)throw new \InvalidArgumentException('Invalid Jobs configuration.');
        $handle=@fopen($path,'rb');if($handle===false)throw new \InvalidArgumentException('Invalid Jobs configuration.');
        try{$opened=fstat($handle);$bytes=stream_get_contents($handle,4097);$after=@lstat($path);}finally{fclose($handle);}
        if($opened===false||$after===false||!is_string($bytes)||strlen($bytes)>4096||$before['dev']!==$opened['dev']||$before['ino']!==$opened['ino']||$after['dev']!==$opened['dev']||$after['ino']!==$opened['ino'])throw new \InvalidArgumentException('Invalid Jobs configuration.');
        $value=trim($bytes);if($value===''||str_contains($value,"\0")||preg_match('/[\x00-\x1f\x7f]/',$value)===1)throw new \InvalidArgumentException('Invalid Jobs configuration.');return$value;
    }
    public function port(): int
    {
        $value=$this->value('FMONITOR_DB_PORT');
        if(preg_match('/^[1-9][0-9]{0,4}$/D',$value)!==1||(int)$value>65535)throw new \InvalidArgumentException();
        return (int)$value;
    }
    public function prefix(): string
    {
        return JobValues::text($this->environment['FMONITOR_PROCESS_TABLE_PREFIX']??null,'/^[A-Za-z0-9_]{0,25}$/D');
    }
    public function osTicketEnabled(): bool
    {
        return ($this->environment['FMONITOR_OSTICKET_ENABLED'] ?? null) === '1';
    }
    public function legacyChecklistSyncEnabled(): bool
    {
        $flag = 'FMONITOR_LEGACY_CHECKLIST_SYNC_ENABLED';
        if (array_key_exists($flag, $this->environment)) {
            return $this->environment[$flag] === '1';
        }
        return $this->legacyChecklistFileSettings() !== null;
    }
    public function legacyChecklistSource(): array
    {
        if (!array_key_exists('FMONITOR_LEGACY_CHECKLIST_SYNC_ENABLED', $this->environment)) {
            $settings = $this->legacyChecklistFileSettings();
            if ($settings === null) {
                throw new \InvalidArgumentException('Invalid legacy checklist configuration.');
            }
            $password = $this->readSecretFile($settings['passwordFile']);
            unset($settings['enabled'], $settings['passwordFile']);
            return $settings + ['password'=>$password];
        }

        $key = 'FMONITOR_LEGACY_CHECKLIST_SOURCE_';
        $port = $this->value($key.'PORT');
        if (preg_match('/^[1-9][0-9]{0,4}$/D', $port) !== 1 || (int)$port > 65535) {
            throw new \InvalidArgumentException('Invalid legacy checklist configuration.');
        }
        return [
            'host'=>$this->value($key.'HOST'),
            'database'=>$this->value($key.'NAME'),
            'user'=>$this->value($key.'USER'),
            'port'=>(int)$port,
            'password'=>$this->secretFileValue($key.'PASSWORD_FILE'),
            'prefix'=>JobValues::text($this->optionalValue($key.'TABLE_PREFIX') ?? 'fm_', '/^[A-Za-z0-9_]{0,25}$/D'),
        ];
    }
    private function legacyChecklistFileSettings(): ?array
    {
        try {
            $document = json_decode(
                $this->boundedJsonFileValue('FMONITOR_LEGACY_CHECKLIST_RUNTIME_CONFIG_FILE', 4096),
                true,
                8,
                JSON_THROW_ON_ERROR,
            );
        } catch (\InvalidArgumentException | \JsonException) {
            return null;
        }

        $keys = is_array($document) ? array_keys($document) : [];
        sort($keys);
        if ($keys !== ['database','enabled','host','passwordFile','port','prefix','user']
            || $document['enabled'] !== true || !is_int($document['port'])
            || $document['port'] < 1 || $document['port'] > 65535
            || !is_string($document['prefix']) || preg_match('/^[A-Za-z0-9_]{0,25}$/D', $document['prefix']) !== 1) {
            return null;
        }
        foreach (['database','host','passwordFile','user'] as $key) {
            $value = $document[$key];
            if (!is_string($value) || $value === '' || trim($value) !== $value
                || preg_match('/[\x00-\x1f\x7f]/', $value) === 1) {
                return null;
            }
        }
        return $document['passwordFile'][0] === '/' ? $document : null;
    }
    public function instance(): string
    {
        return JobValues::text($this->value('FMONITOR_SESSION_INSTANCE'),'/^[A-Za-z0-9][A-Za-z0-9_.-]{0,63}$/D');
    }
    public function erpEquipmentFacts(): ErpEquipmentFactsDeliveryConfig
    {
        return new ErpEquipmentFactsDeliveryConfig(
            $this->value('FMONITOR_ERP_HOST'),$this->value('FMONITOR_ERP_DATABASE'),
            $this->value('FMONITOR_ERP_USER'),$this->value('FMONITOR_ERP_PASSWORD'),
            $this->bounded('FMONITOR_ERP_EQUIPMENT_FACTS_MAX_ROWS',1,10000),
            $this->bounded('FMONITOR_ERP_EQUIPMENT_FACTS_TIMEOUT_SECONDS',1,60),
            $this->bounded('FMONITOR_ERP_EQUIPMENT_FACTS_CHUNK_SIZE',1,500),
        );
    }
    public function erpEquipmentFactsHmacKey(): string
    {
        $value=$this->value('FMONITOR_ERP_EQUIPMENT_FACTS_HMAC_KEY');
        if(strlen($value)<32||strlen($value)>4096||preg_match('/[\x00-\x1f\x7f]/',$value)===1)throw new \InvalidArgumentException('CONFIGURATION_INVALID');
        return$value;
    }
    public function erpFactoryNumberScopeKey():?string
    {
        $value=$this->optionalValue('FMONITOR_ERP_FACTORY_NUMBER_SCOPE_KEY')??($this->factoryRuntime['scopeKey']??null);if($value!==null&&preg_match('/^[0-9a-f]{64}$/D',$value)!==1)throw new \InvalidArgumentException('CONFIGURATION_INVALID');return$value;
    }
    public function erpFactoryNumberOwnerEmail():?string
    {
        $value=$this->optionalValue('FMONITOR_ERP_FACTORY_NUMBER_OWNER_EMAIL')??($this->factoryRuntime['ownerEmail']??null);if($value!==null&&(filter_var($value,FILTER_VALIDATE_EMAIL)===false||strlen($value)>254))throw new \InvalidArgumentException('CONFIGURATION_INVALID');return$value;
    }
    public function erpFactoryNumberDictionaryEvidence():?array
    {
        if($this->optionalValue('FMONITOR_ERP_FACTORY_DICTIONARY_FILE')===null)return $this->factoryRuntime['dictionaryEvidence']??null;
        try{$value=json_decode($this->boundedJsonFileValue('FMONITOR_ERP_FACTORY_DICTIONARY_FILE'),true,64,JSON_THROW_ON_ERROR);}catch(\Throwable){throw new \InvalidArgumentException('CONFIGURATION_INVALID');}
        if(!is_array($value))throw new \InvalidArgumentException('CONFIGURATION_INVALID');return$value;
    }
    private function boundedJsonFileValue(string$name,int$maximum=1048576):string
    {
        $path=$this->value($name);$before=@lstat($path);if($path[0]!=='/'||$before===false||(($before['mode']&0170000)!==0100000)||is_link($path)||$before['size']<1||$before['size']>$maximum)throw new \InvalidArgumentException('CONFIGURATION_INVALID');$handle=@fopen($path,'rb');if($handle===false)throw new \InvalidArgumentException('CONFIGURATION_INVALID');try{$opened=fstat($handle);$bytes=stream_get_contents($handle,$maximum+1);$after=@lstat($path);}finally{fclose($handle);}if($opened===false||$after===false||!is_string($bytes)||strlen($bytes)>$maximum||$before['dev']!==$opened['dev']||$before['ino']!==$opened['ino']||$after['dev']!==$opened['dev']||$after['ino']!==$opened['ino'])throw new \InvalidArgumentException('CONFIGURATION_INVALID');return$bytes;
    }
    private function bounded(string$name,int$minimum,int$maximum):int
    {
        $value=$this->value($name);if(preg_match('/^[1-9][0-9]{0,4}$/D',$value)!==1||(int)$value<$minimum||(int)$value>$maximum)throw new \InvalidArgumentException('CONFIGURATION_INVALID');return(int)$value;
    }
}
