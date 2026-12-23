<?php
declare(strict_types=1);

require dirname(__DIR__) . '/bootstrap.php';

use FMonitor2\InstallationProcess\ProductionPdfAssignmentOrderRenderer;

function pdfInput(): array
{
    return [
        'assignmentOrderVersion'=>7,
        'appendixStartDate'=>'2026-10-05',
        'assignmentOrderDate'=>'2026-08-27',
        'organizationType'=>'brigade',
        'installationObjectSnapshot'=>[
            'address'=>'Москва, ул. Проверочная, д. 10',
            'entrance'=>'2',
            'objectRegistrationNumber'=>'77-000123',
            'plannedStartDate'=>'2026-10-05',
            'plannedFinishDate'=>'2026-12-20',
            'normativePeriodDays'=>77,
        ],
        'installers'=>[
            ['tabId'=>1042,'fullName'=>'Иванов Иван Иванович','position'=>'Электромеханик по лифтам'],
            ['tabId'=>1043,'fullName'=>'Сидоров Сергей Сергеевич','position'=>'Помощник электромеханика'],
        ],
        'controlEngineer'=>['userId'=>73,'fullName'=>'Петров Пётр Петрович','position'=>'Инженер строительного контроля'],
    ];
}

/** @return list<string> */
function pdfDecodedStreams(string $pdf): array
{
    return [\FMonitor2\Tests\Support\ContractNormFixture::pdfText($pdf)];
}

/** Read Unicode text-showing operands independently of TCPDF line wrapping. */
function pdfVisibleText(array $streams): string
{
    return implode(' ',$streams);
}
function assertPdfTextMarker(array $streams,string $marker): void
{
    assertSameValue(true,str_contains(pdfVisibleText($streams),$marker),'Combined PDF visible text must contain: '.$marker);
}
function pdfMarkerPosition(array $streams,string $marker): int
{
    $position=strpos(pdfVisibleText($streams),$marker);if($position===false)throw new TestFailure('PDF marker absent: '.$marker);return $position;
}
function assertPdfTextMarkerAbsent(array $streams,string $marker):void
{
    assertSameValue(false,str_contains(pdfVisibleText($streams),$marker),'PDF must not contain marker: '.$marker);
}

$renderer=new ProductionPdfAssignmentOrderRenderer();
$printInput=pdfInput();
$printInput['installers'][0]['position']='Монтажник лифтового оборудования /Монтажный участок/000000420138';
$artifacts=$renderer->renderAssignmentOrder($printInput);
assertSameValue(1,count($artifacts),'PDF renderer must return one combined artifact.');
$artifact=$artifacts[0];
assertSameValue('order',$artifact['type'],'Combined artifact must use the order type.');
assertSameValue('Распоряжение о закреплении монтажников.pdf',$artifact['filename'],'Combined artifact must expose the Unicode production filename.');
assertSameValue('application/pdf',$artifact['mediaType'],'Combined artifact must expose the PDF media type.');
assertSameValue('%PDF-',substr($artifact['bytes'],0,5),'Renderer must return PDF bytes.');
assertSameValue(3,preg_match_all('/\/Type\s*\/Page\b/',$artifact['bytes']),'Combined PDF must contain two order pages and one appendix page.');
$streams=pdfDecodedStreams($artifact['bytes']);
foreach(['РАСПОРЯЖЕНИЕ','Перечень монтажников','Москва, ул. Проверочная, д. 10','Иванов Иван Иванович','Петров Пётр Петрович'] as $marker)assertPdfTextMarker($streams,$marker);

assertPdfTextMarker($streams,'Монтажник лифтового оборудования');
$compact=[preg_replace('/\s+/u','',pdfVisibleText($streams))];
assertPdfTextMarkerAbsent($compact,'/Монтажныйучасток');
assertPdfTextMarkerAbsent($compact,'000000420138');
assertPdfTextMarker($streams,'001042');

$changeInput=pdfInput();
$removed=$changeInput['installers'][0];
$changeInput['installers']=[$changeInput['installers'][1]];
$changeInput['organizationType']='individual';
$changeInput['documentInstallers']=[$changeInput['installers'][0]+['workStatus'=>'Работа'],$removed+['workStatus'=>'Перемещён']];
$changeStreams=pdfDecodedStreams($renderer->renderAssignmentOrder($changeInput)[0]['bytes']);
assertPdfTextMarker($changeStreams,'Сидоров Сергей Сергеевич');
foreach(['Перемещён','Статус работника','Иванов Иван Иванович']as$marker)assertPdfTextMarkerAbsent($changeStreams,$marker);

$invalidCases=[
    'zero version'=>static function(array &$input):void{$input['assignmentOrderVersion']=0;},
    'impossible order date'=>static function(array &$input):void{$input['assignmentOrderDate']='2026-02-30';},
    'unknown organization type'=>static function(array &$input):void{$input['organizationType']='crew';},
    'missing object field'=>static function(array &$input):void{unset($input['installationObjectSnapshot']['objectRegistrationNumber']);},
    'impossible planned date'=>static function(array &$input):void{$input['installationObjectSnapshot']['plannedFinishDate']='2026-13-01';},
    'empty installers'=>static function(array &$input):void{$input['installers']=[];},
    'invalid installer tab id'=>static function(array &$input):void{$input['installers'][0]['tabId']=0;},
    'missing engineer name'=>static function(array &$input):void{unset($input['controlEngineer']['fullName']);},
];
foreach($invalidCases as $case=>$mutate){$input=pdfInput();$mutate($input);$error=null;try{$renderer->renderAssignmentOrder($input);}catch(Throwable $caught){$error=$caught;}assertSameValue(InvalidArgumentException::class,$error===null?null:$error::class,"{$case} must fail with the stable input exception type.");assertSameValue('Invalid assignment order document input.',$error?->getMessage(),"{$case} must fail with the stable redacted message.");}

echo "PASS: ProductionPdfAssignmentOrderRenderer semantic contract\n";
