<?php
declare(strict_types=1);
use FMonitor2\EquipmentReclamation\{OsTicketCsv,OsTicketSync};
use FMonitor2\Jobs\JobsRuntimeConfiguration;
require dirname(__DIR__).'/app/autoload.php';

if (PHP_SAPI!=='cli') exit(1);
try {
    $command=$argv[1]??'';
    if (!in_array([$command,$argc],[['check',3],['import',4],['resume',2],['check-bootstrap',2],['link-history',3]],true)) {
        throw new InvalidArgumentException();
    }
    if (in_array($command,['check','import'],true)) {
        $path=$argv[2];
        if (!str_starts_with($path,'/') || !is_file($path) || is_link($path) || (fileperms($path)&0077)!==0
            || str_starts_with((string)realpath($path),dirname(__DIR__).'/')) throw new InvalidArgumentException();
        $records=OsTicketCsv::read($path);
        if ($command==='check') {
            echo json_encode(['status'=>'checked','rows'=>count($records),'numbers'=>count(array_unique(array_column($records,'number')))],JSON_THROW_ON_ERROR),"\n";
            exit(0);
        }
        $since=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z',$argv[3],new DateTimeZone('UTC'));
        if (!$since || $since->format('Y-m-d\TH:i:s\Z')!==$argv[3]) throw new InvalidArgumentException();
    }
    $c=JobsRuntimeConfiguration::fromEnvironment();
    $db=new mysqli($c->value('FMONITOR_DB_HOST'),$c->value('FMONITOR_DB_USER'),$c->value('FMONITOR_DB_PASSWORD'),$c->value('FMONITOR_DB_NAME'),$c->port());
    $db->set_charset('utf8mb4');
    $sync=new OsTicketSync($db,$c->prefix(),'','');
    if ($command==='check-bootstrap') {
        if (!$sync->canEnable()) {
            fwrite(STDERR,"Сначала загрузите историю или устраните блокировку входа osTicket.\n");
            exit(65);
        }
        exit(0);
    }
    if ($command==='link-history') {
        $legacy=getenv('FMONITOR_LEGACY_TABLE_PREFIX');
        if (!$c->osTicketEnabled() || $legacy===false || !preg_match('/^(0|[1-9][0-9]{0,17})$/D',$argv[2])) throw new InvalidArgumentException();
        $sync=new OsTicketSync($db,$c->prefix(),$c->value('FMONITOR_OSTICKET_USERNAME'),$c->value('FMONITOR_OSTICKET_PASSWORD'));
        $result=$sync->linkHistory($legacy,(int)$argv[2]);
    } else {
        $result=$command==='resume'?$sync->resume():$sync->importHistory($records,$since);
    }
    echo json_encode($result,JSON_THROW_ON_ERROR),"\n";
    exit($result['status']==='ok'?0:75);
} catch (InvalidArgumentException) {
    fwrite(STDERR,"Проверьте параметры, доступ к файлу (0600) и настройки. Команды: check /путь.csv | import /путь.csv YYYY-MM-DDTHH:MM:SSZ | resume | check-bootstrap | link-history 0\n");
    exit(64);
} catch (Throwable) {
    fwrite(STDERR,"Не удалось обработать выгрузку osTicket. Проверьте формат и доступность регистра.\n");
    exit(70);
}
