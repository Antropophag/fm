<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
$input=['assignmentOrderId'=>10001,'appendixStartDate'=>'2026-09-11','assignmentOrderVersion'=>1,'assignmentOrderDate'=>'2026-09-01','organizationType'=>'individual','installationObjectSnapshot'=>['address'=>'Тестовая улица, 1','entrance'=>'2','objectRegistrationNumber'=>'TEST-4512','plannedStartDate'=>'2026-09-10','plannedFinishDate'=>'2099-01-01','contractStartDate'=>'2026-09-01','contractFinishDate'=>'2026-09-20','normativePeriodDays'=>20,'actualStartDate'=>'2026-09-12'],'installers'=>[['tabId'=>7001,'fullName'=>'Иванов Иван Иванович','position'=>'Монтажник']],'controlEngineer'=>['userId'=>73,'fullName'=>'Петров Пётр Петрович','position'=>'Инженер']];
$artifacts=(new \FMonitor2\InstallationProcess\ProductionPdfAssignmentOrderRenderer())->renderAssignmentOrder($input);
preg_match_all('/stream\R(.*?)\Rendstream/s',$artifacts[0]['bytes'],$matches);$bytes='';foreach($matches[1]as$s){$d=@gzuncompress($s);$bytes.=is_string($d)?$d:$s;}
// Owner16.12 supersedes the former exclusion: normative column and inclusive finish are now required.
$text=\FMonitor2\Tests\Support\ContractNormFixture::pdfText($artifacts[0]['bytes']);
foreach(['ФН10001','Фактическая','11.09.2026','30.09.2026','Иванов Иван Иванович','TEST-4512','Нормативный период замены']as$marker)assertSameValue(true,str_contains($text,$marker),'new order retains '.$marker);
foreach(['10.09.2026','01.01.2099','12.09.2026','Статус работника']as$marker)assertSameValue(false,str_contains($text,$marker),'new form excludes stale planned/historical '.$marker);
assertSameValue(true,preg_match('/Приложение\s*(?:№\s*)?1\s+к распоряжению\s*№\s*_{6,}/u',$text)===1,'appendix reserves external document number');
assertSameValue(true,str_contains($text,'ФН10001'),'internal identifier retained in appendix header');
assertSameValue(false,str_contains($text,'FMonitor'),'source letterhead has no invented footer');
$htmlInput=$input;$htmlInput['installers'][0]+=['status'=>'employed','source'=>'test'];
$html=(new \FMonitor2\InstallationProcess\ProductionHtmlAssignmentOrderRenderer())->renderAssignmentOrder($htmlInput)[1]['bytes'];
assertSameValue(true,str_contains($html,'11.09.2026')&&str_contains($html,'30.09.2026'),'HTML uses selected actual date and AP norm');
assertSameValue(false,str_contains($html,'01.01.2099'),'HTML has no adjusted-plan fallback');
if($preview=getenv('FMONITOR_PDF_PREVIEW'))file_put_contents($preview,$artifacts[0]['bytes']);
echo "PASS ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001 superseded former PDF dates\n";
