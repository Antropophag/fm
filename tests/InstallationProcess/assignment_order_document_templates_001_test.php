<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap.php';
use FMonitor2\InstallationProcess\{ProductionPdfAssignmentOrderRenderer as Pdf,ProductionHtmlAssignmentOrderRenderer as Html};
use FMonitor2\Tests\Support\ContractNormFixture as N;
// ASSIGNMENT-ORDER-DOCUMENT-TEMPLATES-001 A1-A6. Expected text/dates from owner evidence.
function normDocumentInput():array{return['assignmentOrderId'=>312,'assignmentOrderVersion'=>7,'assignmentOrderDate'=>'2026-12-16','appendixStartDate'=>'2026-08-13','organizationType'=>'brigade','installationObjectSnapshot'=>['address'=>'Москва, Тестовая улица, дом 15','entrance'=>'2','objectRegistrationNumber'=>'TEST-37419','plannedStartDate'=>'2026-01-01','plannedFinishDate'=>'2026-12-31','normativePeriodDays'=>50],'installers'=>[['tabId'=>15199,'fullName'=>'Тестов Николай Петрович','position'=>'Монтажник','status'=>'employed','source'=>'synthetic'],['tabId'=>15200,'fullName'=>'Тестов Иван Петрович','position'=>'Помощник','status'=>'employed','source'=>'synthetic']],'controlEngineer'=>['userId'=>73,'fullName'=>'Инженеров Сергей Тестович','position'=>'Инженер строительного контроля'],'previousAssignmentOrder'=>null];}
function documentWords(string$text):string{return preg_replace('/[^\p{L}\p{N}]+/u','',str_replace('ё','е',mb_strtolower($text)));}
function assertOrdinaryDocumentPages(string$bytes,string$kind):void
{
 $pages=N::pdfPages($bytes);
 assertSameValue(3,count($pages),$kind.' ordinary packet has two order pages plus appendix');
 foreach($pages as$index=>$page){
  [$width,$height]=[$page['width'],$page['height']];
  assertSameValue(true,$index<2?$width<$height:$width>$height,$kind.' effective portrait/portrait/landscape (including rotation)');
  assertSameValue(true,abs(min($width,$height)-595.28)<1&&abs(max($width,$height)-841.89)<1,'A4 page size');
 }
 assertSameValue(true,str_contains($pages[2]['text'],'Перечень монтажников')&&str_contains($pages[2]['text'],'Тестов Николай Петрович'),'third page is actual populated appendix');
 assertSameValue(false,str_contains($pages[0]['text'].$pages[1]['text'],'Тестов Николай Петрович'),'crew table does not leak onto order pages');
}
function assertOrderSigner(array$artifacts,string$kind,array$oracle):void
{
 $order=$kind==='pdf'?implode(' ',array_column(array_slice(N::pdfPages($artifacts[0]['bytes']),0,2),'text')):html_entity_decode(strip_tags($artifacts[0]['bytes']),ENT_QUOTES,'UTF-8');
 assertSameValue(true,str_contains(documentWords($order),documentWords($oracle['signerBlock'])),$kind.' complete director signature belongs to order, not appendix');
}
function assertHtmlLeafHeadings(string$html,array$oracle):void
{
 $dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$html);$xp=new DOMXPath($dom);$grid=[];$rowNumber=0;
 foreach($xp->query('//thead/tr')as$row){$column=0;foreach($xp->query('./th',$row)as$th){while(isset($grid[$rowNumber][$column]))$column++;$colspan=max(1,(int)$th->getAttribute('colspan'));$rowspan=max(1,(int)$th->getAttribute('rowspan'));for($r=0;$r<$rowspan;$r++)for($c=0;$c<$colspan;$c++)$grid[$rowNumber+$r][$column+$c]=trim($th->textContent);$column+=$colspan;}$rowNumber++;}
 $last=$grid[$rowNumber-1]??[];ksort($last);assertSameValue(array_map('documentWords',$oracle['columns']),array_map('documentWords',array_values($last)),'exact ordered13leaf headings including calendar-day unit');
 assertSameValue(documentWords('Данные о закрепленном за объектом и монтажниками производителе работ'),documentWords($grid[0][11]??''),'last position/FIO headers are explicitly grouped as producer');
}
$oracle=json_decode(file_get_contents(dirname(__DIR__,2).'/specs/fixtures/assignment-order-templates-20261216.json'),true,flags:JSON_THROW_ON_ERROR);
// TCPDF 7 ships no compiled fonts. Use the same local Fira Sans as the document templates.
require_once dirname(__DIR__,2).'/vendor/autoload.php';
$fontDir=sys_get_temp_dir().'/fm-tcpdf-'.bin2hex(random_bytes(12)).'/';
mkdir($fontDir,0700);
try {
    $font=new Com\Tecnick\Pdf\Font\Import(dirname(__DIR__,2).'/deploy/dependencies/fonts/FiraSans-Regular.ttf',$fontDir);
    define('K_TCPDF_EXTERNAL_CONFIG',true);
    define('K_PATH_FONTS',$fontDir);
    define('PDF_FONT_NAME_MAIN',$font->getFontName());
    $probe=new class extends TCPDF {
        public function allowsResource(string $url):bool { return $this->engine()->file->isAllowedUrl($url); }
    };
    foreach(['http','https'] as $scheme) {
        assertSameValue(false,$probe->allowsResource($scheme.'://example.org/logo.png'),'remote images denied before any redirect');
    }
    $probe->setPrintHeader(false);
    $probe->setPrintFooter(false);
    $probe->AddPage();
    $probe->SetFont($font->getFontName(),'',10);
    $probe->Write(5,'Проверка кириллицы');
    $probeBytes=$probe->Output('','S');
    assertSameValue(true,str_contains(N::pdfText($probeBytes),'Проверка кириллицы'),'independent PDF text observation works');
    assertSameValue(true,str_contains(N::pdfPages($probeBytes)[0]['text'],'Проверка кириллицы'),'page-scoped content observer works');
} finally {
    foreach(glob($fontDir.'*') as $file)unlink($file);
    rmdir($fontDir);
}
if(getenv('FMONITOR_FIXTURE_REACHABILITY')==='document-forms-fixture'){
 assertSameValue(true,is_file(dirname(__DIR__,2).'/app/InstallationProcess/assets/shlz-logo.jpg.base64'),'logo fixture');
 assertSameValue(13,count($oracle['columns']),'XLSX header oracle');
 assertSameValue(true,count($oracle['clauses']['initial'])>20&&count($oracle['clauses']['change'])>20,'full two-source clause oracle');
 echo "FIXTURE_REACHABLE: document-forms-fixture\n";exit(0);
}
$failed=0;
foreach(['pdf'=>new Pdf(),'html'=>new Html()]as$kind=>$renderer){try{
 $get=static function(array$i)use($renderer,$kind):string{$art=$renderer->renderAssignmentOrder($i);return$kind==='pdf'?N::pdfText($art[0]['bytes']):preg_replace('/\s+/u',' ',html_entity_decode(strip_tags(implode(' ',array_column($art,'bytes'))),ENT_QUOTES,'UTF-8'));};
 $i=normDocumentInput();$text=$get($i);
 foreach(['initialHeading','initialIntroduction','signer']as$key)assertSameValue(true,str_contains(documentWords($text),documentWords($oracle[$key])),"INTENDED_RED $kind complete initial front matter/signature $key");
 assertOrderSigner($renderer->renderAssignmentOrder($i),$kind,$oracle);
 if($kind==='pdf')assertOrdinaryDocumentPages($renderer->renderAssignmentOrder($i)[0]['bytes'],'initial');
 foreach(['Нормативный период замены лифта по договору','01.10.2026','13.08.2026','Тестов Николай Петрович','3 (трех) рабочих дней']as$marker)assertSameValue(true,str_contains($text,$marker),"INTENDED_RED $kind required marker $marker");
 foreach(['02.10.2026','01.01.2026','31.12.2026','Статус работника','Кадровый факт','Признать утратившим силу','Прекратить действие ранее']as$marker)assertSameValue(false,str_contains($text,$marker),"$kind initial excludes $marker");
 foreach($oracle['clauses']['initial']as$clause)assertSameValue(true,str_contains(documentWords($text),documentWords($clause)),"$kind full initial clause: ".$clause);
 foreach(['Данные по объекту','Данные о закрепленном за объектом и монтажниками производителе работ','Перечень монтажников лифтового оборудования, объектов и производителей работ','015199','Руководитель отдела монтажа лифтового оборудования по г. Москве','Директор по работе с региональными операторами капитального ремонта']as$label)assertSameValue(true,str_contains(documentWords($text),documentWords($label)),"$kind source appendix item ".$label);
 foreach($oracle['columns']as$column)assertSameValue(true,str_contains(documentWords($text),documentWords($column)),"$kind every source column ".$column);
 if($kind==='html'){$appendix=$renderer->renderAssignmentOrder($i)[1]['bytes'];assertHtmlLeafHeadings($appendix,$oracle);$dom=new DOMDocument();@$dom->loadHTML('<?xml encoding="UTF-8">'.$appendix);$xp=new DOMXPath($dom);$first=$xp->query('//tbody/tr[1]/td');assertSameValue(13,$first->length,'13 leaf columns in actual HTML row');$vals=array_map(static fn($n)=>trim($n->textContent),iterator_to_array($first));assertSameValue(['015199','Бригадная','Москва, Тестовая улица, дом 15','2','TEST-37419','13.08.2026','50','01.10.2026'],array_slice($vals,3,8),'exact ordered data columns');assertSameValue(2,$xp->query('//thead//th[@colspan="2"]')->length,'two grouped headings');}
 $single=$i;$single['installers']=[$i['installers'][0]];$single['organizationType']='individual';assertSameValue(true,str_contains($get($single),'Индивидуальная'),'single worker labor form');
 $i['documentInstallers']=[...$i['installers'],['tabId'=>99999,'fullName'=>'Удалённый Монтажник','position'=>'Монтажник','workStatus'=>'Перемещён']];assertSameValue(false,str_contains($get($i),'Удалённый Монтажник'),'selected-only rows');
 $i['previousAssignmentOrder']=['assignmentOrderId'=>300,'externalDocumentNumber'=>'0007-Р/ДО','documentDate'=>'2026-07-12'];$change=$get($i);
 foreach(['changeHeading','changeIntroduction','signer']as$key)assertSameValue(true,str_contains(documentWords($change),documentWords($oracle[$key])),"$kind complete change front matter/signature $key");
 assertSameValue(true,str_contains(documentWords($change),documentWords('Признать утратившим силу распоряжение от 12.07.2026 №0007-Р/ДО с момента издания настоящего распоряжения')),"$kind entire cancellation sentence binds the prior original");
 assertOrderSigner($renderer->renderAssignmentOrder($i),$kind,$oracle);
 if($kind==='pdf')assertOrdinaryDocumentPages($renderer->renderAssignmentOrder($i)[0]['bytes'],'change');
 foreach(['и отмене отдельных распоряжений','В связи с изменением организационных условий','Признать утратившим силу','12.07.2026','0007-Р/ДО','1 (одного) рабочего дня','Контроль исполнения']as$marker)assertSameValue(true,str_contains($change,$marker),"$kind replacement $marker");
 foreach($oracle['clauses']['change']as$clause){if(str_contains($clause,'Признать утратившим силу'))continue;assertSameValue(true,str_contains(documentWords($change),documentWords($clause)),"$kind full change clause: ".$clause);}
 foreach([['2026-12-31',1,'31.12.2026'],['2028-02-28',2,'29.02.2028']]as[$start,$days,$finish]){$j=normDocumentInput();$j['appendixStartDate']=$start;$j['installationObjectSnapshot']['normativePeriodDays']=$days;assertSameValue(true,str_contains($get($j),$finish),'inclusive boundary '.$finish);}
 foreach([null,0,-1,'50',1.5]as$bad){$j=normDocumentInput();$j['installationObjectSnapshot']['normativePeriodDays']=$bad;$denied=false;try{$renderer->renderAssignmentOrder($j);}catch(InvalidArgumentException|DomainException){$denied=true;}assertSameValue(true,$denied,'required norm validation');}
 $j=normDocumentInput();unset($j['installationObjectSnapshot']['normativePeriodDays']);$denied=false;try{$renderer->renderAssignmentOrder($j);}catch(InvalidArgumentException|DomainException){$denied=true;}assertSameValue(true,$denied,'no fallback to contract date pair');
 $j=normDocumentInput();$j['installers'][0]['fullName']='<script>alert(1)</script>';if($kind==='html')foreach($renderer->renderAssignmentOrder($j)as$a)assertSameValue(false,str_contains($a['bytes'],'<script>'),'HTML escapes values');
 if($kind==='pdf'){$j=normDocumentInput();$j['installers']=[];for($n=1;$n<=20;$n++)$j['installers'][]=['tabId'=>20000+$n,'fullName'=>'Длиннофамильский Тестовый Монтажник '.str_pad((string)$n,2,'0',STR_PAD_LEFT),'position'=>'Монтажник'];$bytes=$renderer->renderAssignmentOrder($j)[0]['bytes'];$large=N::pdfText($bytes);
 require_once dirname(__DIR__,2).'/app/AssignmentOrderOriginal/AssignmentOrderOriginalRuntime.php';
 assertSameValue(FMonitor2\AssignmentOrderOriginal\AssignmentOrderOriginalPdfStatus::PASSIVE_PDF,(new FMonitor2\AssignmentOrderOriginal\FMonitorPassivePdfInspector())->inspect($bytes)->status,'passive complete PDF');
 foreach(['URI','OpenAction','JavaScript']as$token)assertSameValue(0,preg_match('~/'.preg_quote($token,'~').'\\b~',$bytes),'no active token');
 assertSameValue(true,str_contains($bytes,'/Subtype /Image'),'logo image retained');
 assertSameValue(true,substr_count($large,'Фактическая')>=2,'appendix headings repeat on continuation');
 assertSameValue(true,str_contains(N::pdfPages($bytes)[count(N::pdfPages($bytes))-1]['text'],'Руководитель отдела монтажа'),'signature block is on final appendix page');
 assertSameValue(true,str_contains($bytes,'FiraSans'),'source Fira Sans embedded');
 assertSameValue(false,str_contains($large,'FMonitor'),'invented footer removed');
foreach($j['installers']as$worker)assertSameValue(true,str_contains($large,$worker['fullName']),'all rows survive pagination');assertSameValue(true,preg_match_all('/\/Type\s*\/Page\b/',$bytes)>=4,'large appendix paginates');if($out=getenv('FMONITOR_DOCUMENT_PREVIEW_DIR')){if(!is_dir($out))mkdir($out,0700,true);file_put_contents($out.'/large.pdf',$bytes);file_put_contents($out.'/initial.pdf',$renderer->renderAssignmentOrder(normDocumentInput())[0]['bytes']);file_put_contents($out.'/change.pdf',$renderer->renderAssignmentOrder($i)[0]['bytes']);}}
 echo "PASS $kind new document forms\n";
}catch(Throwable$e){$failed++;echo "FAIL $kind: ".$e->getMessage()."\n";}}
exit($failed?1:0);
