<?php

declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';
require dirname(__DIR__) . '/Support/InMemoryInstallationProcessEnvironment.php';

use FMonitor2\InstallationProcess\InstallationProcess;
use FMonitor2\InstallationProcess\ProductionHtmlAssignmentOrderRenderer;
use FMonitor2\Tests\Support\InMemoryInstallationProcessEnvironment;

// Specification: DOCUMENT-RENDER-HTML-001 v0.3.

$base = new InMemoryInstallationProcessEnvironment();
$base->allowPreparationBy(18);
$base->setNow('2026-08-26T21:30:00+00:00');
$base->seedInstallationObjectProcess(4512, [
    'installationObjectId' => 4512,
    'processState' => 'needs_assignment_order',
    'assignmentOrders' => [],
    'assignments' => [],
    'openTasks' => [['type' => 'prepare_assignment_order', 'assigneeRole' => 'fkr']],
    'installationOpened' => false,
    'checklistAvailable' => false,
    'events' => [],
]);
$base->seedInstallationObjectSnapshot(4512, ['address' => 'Москва, ул. Примерная, д. 10', 'entrance' => '2', 'objectRegistrationNumber' => '77-000123', 'plannedStartDate' => '2026-10-05', 'plannedFinishDate' => '2026-12-20',
        'normativePeriodDays'=>77, 'ptoActDate' => null,'normativePeriodDays'=>77]);
$base->seedInstallerSnapshot(1042, ['tabId' => 1042, 'fullName' => 'Иванов Иван Иванович', 'position' => 'Электромеханик по лифтам', 'status' => 'employed', 'employedFrom' => '2024-02-01', 'employedTo' => null, 'source' => 'one_c_zup_via_bitrix', 'sourceUpdatedAt' => '2026-08-26T18:00:00+03:00']);
$base->seedEngineerSnapshot(73, ['userId' => 73, 'fullName' => 'Петров Пётр Петрович', 'position' => 'Инженер строительного контроля', 'active' => true, 'role' => 'construction_control_engineer']);

$renderer = new ProductionHtmlAssignmentOrderRenderer();
$environment = new class($base, $renderer) {
    /** @var list<array<string, mixed>> */
    public array $returnedArtifacts = [];
    public function __construct(private readonly InMemoryInstallationProcessEnvironment $base, private readonly ProductionHtmlAssignmentOrderRenderer $renderer) {}
    public function renderAssignmentOrder(array $input): array
    {
        $input['appendixStartDate']='2026-10-05';
        return $this->returnedArtifacts = $this->renderer->renderAssignmentOrder($input);
    }
    public function __call(string $name, array $arguments): mixed { return $this->base->{$name}(...$arguments); }
};

$process = new InstallationProcess($environment);
assertSameValue([
    'accepted' => true,
    'assignmentOrderVersion' => 1,
    'status' => 'prepared',
    'assignmentOrderDate' => '2026-08-27',
    'organizationType' => 'individual',
], $process->prepareAssignmentOrder(4512, [1042], 73, 18), 'Production HTML renderer must support public preparation.');

// Updated form is checked semantically against the owner contract; old byte hashes described the retired layout.
$rendered=$environment->returnedArtifacts;
assertSameValue(['order','appendix'],array_column($rendered,'type'),'two artifacts retained');
assertSameValue(['text/html','text/html'],array_column($rendered,'mediaType'),'HTML media retained');
assertSameValue(['assignment-order-v1.html','assignment-order-v1-appendix.html'],array_column($rendered,'filename'),'versioned filenames retained');
assertSameValue(true,str_contains($rendered[1]['bytes'],'20.12.2026'),'inclusive77-day appendix finish');
assertSameValue(false,str_contains($rendered[1]['bytes'],'Кадровый факт'),'retired employment column absent');
$projection=$process->getInstallationObjectProcess(4512);
assertSameValue(1,count($projection['assignmentOrders']),'single preparation');
assertSameValue(false,$projection['installationOpened'],'render does not open');
assertSameValue(false,$projection['checklistAvailable'],'render does not enable checklist');
foreach($rendered as$i=>$artifact){assertSameValue(hash('sha256',$artifact['bytes']),$projection['assignmentOrders'][0]['artifacts'][$i]['sha256'],'stored hash binds actual renderer output');assertSameValue(strlen($artifact['bytes']),$projection['assignmentOrders'][0]['artifacts'][$i]['size'],'stored size binds bytes');}
assertSameValue('assignment_order_prepared',$projection['events'][0]['type'],'preparation event retained');

$validDocumentInput = [
    'assignmentOrderVersion' => 1,
    'appendixStartDate'=>'2026-10-05',
    'assignmentOrderDate' => '2026-08-27',
    'organizationType' => 'individual',
    'installationObjectSnapshot' => [
        'address' => 'Москва, ул. Примерная, д. 10',
        'entrance' => '2',
        'objectRegistrationNumber' => '77-000123',
        'plannedStartDate' => '2026-10-05',
        'plannedFinishDate' => '2026-12-20',
        'normativePeriodDays'=>77,
    ],
    'installers' => [[
        'tabId' => 1042,
        'fullName' => 'Иванов Иван Иванович',
        'position' => 'Электромеханик по лифтам',
        'status' => 'employed',
        'source' => 'one_c_zup_via_bitrix',
    ]],
    'controlEngineer' => [
        'userId' => 73,
        'fullName' => 'Петров Пётр Петрович',
        'position' => 'Инженер строительного контроля',
    ],
];

$brigadeDocumentInput=$validDocumentInput;
$brigadeDocumentInput['organizationType']='brigade';
$brigadeDocumentInput['installers'][]=[
    'tabId'=>1043,
    'fullName'=>'Сидоров <Сергей> & "Сергеевич"',
    'position'=>"Помощник 'электромеханика'",
    'status'=>'employed',
    'source'=>'one_c_zup_via_bitrix',
];
$brigadeArtifacts=$renderer->renderAssignmentOrder($brigadeDocumentInput);
assertSameValue(2,count($brigadeArtifacts),'Brigade compatibility render must retain the two-artifact shape.');
assertSameValue(true,str_contains($brigadeArtifacts[1]['bytes'],'Бригадная'),'Brigade organization type must use the approved Russian label.');
assertSameValue(2,substr_count($brigadeArtifacts[1]['bytes'],'<tr><td>'),'Brigade appendix must contain one escaped row per installer.');
assertSameValue(true,str_contains($brigadeArtifacts[1]['bytes'],'Сидоров &lt;Сергей&gt; &amp; &quot;Сергеевич&quot;'),'Brigade installer name must be HTML escaped.');
assertSameValue(true,str_contains($brigadeArtifacts[1]['bytes'],'Помощник &#039;электромеханика&#039;'),'Brigade installer position must be HTML escaped.');
assertSameValue(false,str_contains($brigadeArtifacts[1]['bytes'],'Сидоров <Сергей>'),'Brigade output must not expose unescaped dynamic markup.');

$invalidDocuments = [
    'zero version' => static function (array &$input): void { $input['assignmentOrderVersion'] = 0; },
    'path-like string version' => static function (array &$input): void { $input['assignmentOrderVersion'] = '../1'; },
    'missing version' => static function (array &$input): void { unset($input['assignmentOrderVersion']); },
    'impossible order date' => static function (array &$input): void { $input['assignmentOrderDate'] = '2026-02-31'; },
    'non-string order date' => static function (array &$input): void { $input['assignmentOrderDate'] = 20260827; },
    'unsupported organization type' => static function (array &$input): void { $input['organizationType'] = 'crew'; },
    'missing object snapshot' => static function (array &$input): void { unset($input['installationObjectSnapshot']); },
    'non-array object snapshot' => static function (array &$input): void { $input['installationObjectSnapshot'] = 'object'; },
    'missing object address' => static function (array &$input): void { unset($input['installationObjectSnapshot']['address']); },
    'blank object entrance' => static function (array &$input): void { $input['installationObjectSnapshot']['entrance'] = " \t "; },
    'non-string object registration number' => static function (array &$input): void { $input['installationObjectSnapshot']['objectRegistrationNumber'] = 77000123; },
    'missing installers list' => static function (array &$input): void { unset($input['installers']); },
    'non-list installers' => static function (array &$input): void { $input['installers'] = [1 => $input['installers'][0]]; },
    'empty installers list' => static function (array &$input): void { $input['installers'] = []; },
    'non-array installer' => static function (array &$input): void { $input['installers'][0] = 'installer'; },
    'non-positive installer tab id' => static function (array &$input): void { $input['installers'][0]['tabId'] = 0; },
    'string installer tab id' => static function (array &$input): void { $input['installers'][0]['tabId'] = '1042'; },
    'blank installer full name' => static function (array &$input): void { $input['installers'][0]['fullName'] = ' '; },
    'missing installer position' => static function (array &$input): void { unset($input['installers'][0]['position']); },
    'missing engineer' => static function (array &$input): void { unset($input['controlEngineer']); },
    'non-array engineer' => static function (array &$input): void { $input['controlEngineer'] = 'engineer'; },
    'non-positive engineer user id' => static function (array &$input): void { $input['controlEngineer']['userId'] = 0; },
    'string engineer user id' => static function (array &$input): void { $input['controlEngineer']['userId'] = '73'; },
    'missing engineer full name' => static function (array &$input): void { unset($input['controlEngineer']['fullName']); },
    'blank engineer position' => static function (array &$input): void { $input['controlEngineer']['position'] = "\t"; },
];

foreach ($invalidDocuments as $case => $corrupt) {
    $documentInput = $validDocumentInput;
    $corrupt($documentInput);
    $returnedArtifacts = null;
    $caught = null;
    try {
        $returnedArtifacts = $renderer->renderAssignmentOrder($documentInput);
    } catch (Throwable $error) {
        $caught = $error;
    }
    assertSameValue(InvalidArgumentException::class, $caught === null ? null : $caught::class, "{$case} must fail with the approved exception type.");
    assertSameValue('Invalid assignment order document input.', $caught?->getMessage(), "{$case} must not disclose the invalid value or renderer details.");
    assertSameValue(null, $returnedArtifacts, "{$case} must expose no empty or partial artifact result.");
}

echo "PASS: DOCUMENT-RENDER-HTML-001 production HTML artifacts\n";
