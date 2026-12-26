<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
require dirname(__DIR__).'/Yii2/InspectionFixture.php';

use FMonitor2\DeadlineTransferCertificate\DeadlineTransferCertificates;
use FMonitor2\EquipmentReclamation\EquipmentReclamations;
use FMonitor2\Tests\Support\{AssignmentOrderOriginalPdfCorpus, ContractNormFixture, DeadlineCertificateFixture};
use FMonitor2\YiiRuntime\InstallationProcessFactory;

$f = new InspectionFixture(dirname(__DIR__,2));
$yii = null;
try {
    $h = $f->http;
    $db = $h->db;
    $p = $h->p;
    DeadlineCertificateFixture::grants($db,$p);
    DeadlineCertificateFixture::grantReclamationAdmin($db,$p);
    ContractNormFixture::amend($db,$p,20);
    $f->open([7001,7002],'2026-09-10');
    $env = $h->environment();
    $yii = new yii\db\Connection([
        'dsn'=>'mysql:host='.$env['FMONITOR_DB_HOST'].';port='.$env['FMONITOR_DB_PORT'].';dbname='.$h->database,
        'username'=>$env['FMONITOR_DB_USER'],'password'=>$env['FMONITOR_DB_PASSWORD'],'charset'=>'utf8mb4',
    ]);
    $register = InstallationProcessFactory::addressRegister($yii,$p,$p);
    $row = $register->read(18,'TEST-4512')['objects'][0];
    assertSameValue(['Бригадная','FIXTURE-1C-DO',20,'2026-09-29'],[
        $row['organizationType'],$row['orderNumber'],$row['contractNormDays'],$row['calculationDate'],
    ],'applied original and inclusive contractual period, independent of planned dates');

    $clock = static fn()=>'2026-10-20T12:00:00Z';
    (new EquipmentReclamations($db,$p,$clock))->add([
        'requestId'=>'64646464-0000-4000-8000-000000000001','installationCaseId'=>6101,
        'actorId'=>18,'number'=>'РЕК-А','delayDays'=>3,
    ]);
    $pdf = AssignmentOrderOriginalPdfCorpus::passiveClassic();
    (new DeadlineTransferCertificates($db,$p,$clock))->submit([
        'requestId'=>'65656565-0000-4000-8000-000000000001','installationCaseId'=>6101,'actorId'=>18,
        'expectedVersion'=>0,'certificateDate'=>'2026-09-25','newDeadline'=>'2026-10-08','correctionReason'=>null,
        'sourceLabel'=>'Справка ФКР','sourceLocator'=>'fixture/register/certificate','mediaType'=>'application/pdf',
    ], static function() use (&$pdf) { $chunk=$pdf; $pdf=null; return $chunk; });
    $read = static function() use ($register): array {
        $row = $register->read(18,'TEST-4512','',1,true)['objects'][0];
        return [$row['orderNumber'],$row['certificateDate'],$row['transferredFinishDate'],$row['calculationDate']];
    };
    assertSameValue(['FIXTURE-1C-DO','2026-09-25','2026-10-08','2026-10-11'],$read(),'current certificate plus three reclamation days');
    $db->query("DELETE FROM {$p}fm2_pilot_role_permissions WHERE role_id=1 AND permission IN('assignment_order.original.read','deadline_certificate.read')");
    assertSameValue([null,null,null,null],$read(),'objects.read alone does not disclose original number or protected deadlines');
    $db->query("DELETE FROM {$p}fm2_pilot_user_roles WHERE user_id=73 AND role_id=7");
    $db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES(95,2,'fixture','2026-09-10T09:00:00+03:00')");
    assertSameValue('FIXTURE-1C-DO',$register->read(73)['objects'][0]['orderNumber'],'assigned engineer can read the original number');
    assertSameValue(null,$register->read(95)['objects'][0]['orderNumber'],'other engineer cannot read the original number');
    echo "PASS: address register report columns and permission revocation\n";
} finally {
    $yii?->close();
    $f->close();
}
