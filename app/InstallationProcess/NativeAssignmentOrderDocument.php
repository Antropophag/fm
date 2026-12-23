<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Fills retained OOXML templates without recreating their layout. */
final class NativeAssignmentOrderDocument
{
    private const W='http://schemas.openxmlformats.org/wordprocessingml/2006/main';
    private const S='http://schemas.openxmlformats.org/spreadsheetml/2006/main';
    public function render(array $input): string
    {
        $root=__DIR__.'/assets/hritov';$dir=sys_get_temp_dir().'/fm-order-'.bin2hex(random_bytes(12));
        if(!mkdir($dir,0700))throw new \RuntimeException('Document workspace unavailable.');
        try{
            $this->order($root.'/'.(($input['previousAssignmentOrder']??null)!==null?'replacement':'initial').'.docx',$dir.'/order.docx',$input);
            $this->appendix($root.'/appendix.xlsx',$dir.'/appendix.xlsx',$input);
            // Every conversion gets its own profile, avoiding cross-request LibreOffice locks.
            $binary=is_executable('/Applications/LibreOffice.app/Contents/MacOS/soffice')?'/Applications/LibreOffice.app/Contents/MacOS/soffice':'libreoffice';
            $this->run([$binary,'-env:UserInstallation=file://'.$dir.'/profile','--headless','--convert-to','pdf','--outdir',$dir,$dir.'/order.docx',$dir.'/appendix.xlsx'],$dir);
            $this->run(['qpdf','--empty','--object-streams=disable','--pages',$dir.'/order.pdf',$dir.'/appendix.pdf','--',$dir.'/packet.pdf'],$dir);
            $bytes=file_get_contents($dir.'/packet.pdf');
            if(!is_string($bytes)||!str_starts_with($bytes,'%PDF-'))throw new \RuntimeException('Document conversion failed.');
            return $bytes;
        }finally{$this->remove($dir);}
    }
    private function order(string $source,string $target,array $input):void
    {
        copy($source,$target);$zip=new \PharData($target);$doc=$this->xml($zip['word/document.xml']->getContent());$xp=new \DOMXPath($doc);$xp->registerNamespace('w',self::W);
        foreach($xp->query('//w:body/w:p') as $p){
            $texts=$xp->query('.//w:t',$p);$text='';foreach($texts as $t)$text.=$t->textContent;
            $replacement=null;
            if(str_contains($text,'20……'))$replacement='«'.substr($input['assignmentOrderDate'],8,2).'» '.['01'=>'января','02'=>'февраля','03'=>'марта','04'=>'апреля','05'=>'мая','06'=>'июня','07'=>'июля','08'=>'августа','09'=>'сентября','10'=>'октября','11'=>'ноября','12'=>'декабря'][substr($input['assignmentOrderDate'],5,2)].' '.substr($input['assignmentOrderDate'],0,4).' г.';
            if(str_contains($text,'Признать утратившим силу')){
                $previous=$input['previousAssignmentOrder'];
                $replacement='Признать утратившим силу распоряжение от '.$this->date($previous['documentDate']).' №'.$previous['externalDocumentNumber'].' с момента издания настоящего распоряжения;';
            }
            if($replacement!==null&&$texts->length){$texts->item(0)->nodeValue=$replacement;for($i=1;$i<$texts->length;$i++)$texts->item($i)->nodeValue='';}
        }
        $zip['word/document.xml']=$doc->saveXML();unset($zip);
    }
    private function appendix(string $source,string $target,array $input):void
    {
        copy($source,$target);$zip=new \PharData($target);$doc=$this->xml($zip['xl/worksheets/sheet1.xml']->getContent());$xp=new \DOMXPath($doc);$xp->registerNamespace('s',self::S);
        $data=$xp->query('//s:sheetData')->item(0);$prototype=$xp->query('//s:row[@r="7"]')->item(0)->cloneNode(true);$offset=count($input['installers'])-1;
        foreach(iterator_to_array($xp->query('//s:row')) as $row){$n=(int)$row->getAttribute('r');if($n===7){$data->removeChild($row);continue;}if($n>=8){$row->setAttribute('r',(string)($n+$offset));foreach($row->childNodes as $cell)if($cell instanceof \DOMElement)$cell->setAttribute('r',preg_replace('/\d+$/',(string)($n+$offset),$cell->getAttribute('r')));}}
        foreach($xp->query('//s:mergeCell') as $merge){$merge->setAttribute('ref',preg_replace_callback('/(\d+)/',fn($m)=>(int)$m[1]>=8?(string)((int)$m[1]+$offset):$m[1],$merge->getAttribute('ref')));}
        $object=$input['installationObjectSnapshot'];$engineer=$input['controlEngineer'];$start=$input['appendixStartDate']??$input['assignmentOrderDate'];
        $anchor=$xp->query('//s:row[@r="'.(8+$offset).'"]')->item(0);
        foreach($input['installers'] as $i=>$worker){
            $n=7+$i;$row=$prototype->cloneNode(true);$row->setAttribute('r',(string)$n);$row->setAttribute('customHeight','1');
            // The imported job title may end with a department and an internal personnel code.
            $position=preg_replace('~(?<=\S)\s*/\s*Монтажный участок\s*/\s*[0-9]+\s*$~iu','',$worker['position']);
            $values=[(string)($i+1),$position,$worker['fullName'],str_pad((string)$worker['tabId'],6,'0',STR_PAD_LEFT),$input['organizationType']==='individual'?'Индивидуальная':'Бригадная',$object['address'],$object['entrance'],$object['objectRegistrationNumber'],$this->date($start),(string)$object['normativePeriodDays'],AssignmentOrderDocumentTemplate::finishDate($start,$object['normativePeriodDays']),$engineer['position'],$engineer['fullName']];
            foreach(iterator_to_array($row->childNodes) as $cell)if($cell instanceof \DOMElement){$col=preg_replace('/\d/','',$cell->getAttribute('r'));$cell->setAttribute('r',$col.$n);$this->cell($doc,$cell,$values[ord($col)-65]);}
            // Preserve the template row minimum; allow longer actual values room to wrap.
            $height=47.25;foreach($values as $k=>$v)$height=max($height,array_sum(array_map(static fn(string $line):float=>max(1,ceil(mb_strwidth($line)/max(1,floor([5,18,21,8,17,20,13,12,18,17,17,17,19][$k]*0.65)))),preg_split('/\R/u',$v)))*16+8);$row->setAttribute('ht',(string)$height);
            $data->insertBefore($row,$anchor);
        }
        $this->cell($doc,$xp->query('//s:c[@r="J5"]')->item(0),'Нормативный период замены лифта по договору (в кал.дн.)');
        $dimension=$xp->query('//s:dimension')->item(0);if($dimension)$dimension->setAttribute('ref','A1:M'.(11+$offset));
        $sheet=$doc->documentElement;$pr=$xp->query('//s:sheetPr')->item(0);if(!$pr){$pr=$doc->createElementNS(self::S,'sheetPr');$sheet->insertBefore($pr,$sheet->firstChild);}$setupPr=$doc->createElementNS(self::S,'pageSetUpPr');$setupPr->setAttribute('fitToPage','1');$pr->appendChild($setupPr);
        $setup=$doc->createElementNS(self::S,'pageSetup');foreach(['paperSize'=>'9','orientation'=>'landscape','fitToWidth'=>'1','fitToHeight'=>'0']as$k=>$v)$setup->setAttribute($k,$v);$sheet->appendChild($setup);
        $footer=$doc->createElementNS(self::S,'headerFooter');$odd=$doc->createElementNS(self::S,'oddHeader');$odd->appendChild($doc->createTextNode('&RПриложение № 1 к распоряжению № ____________ • ФН'.($input['assignmentOrderId']??$input['assignmentOrderVersion']).' от '.$this->date($input['assignmentOrderDate'])));$footer->appendChild($odd);$sheet->appendChild($footer);
        $zip['xl/worksheets/sheet1.xml']=$doc->saveXML();
        $workbook=$this->xml($zip['xl/workbook.xml']->getContent());$wx=new \DOMXPath($workbook);$wx->registerNamespace('s',self::S);$names=$wx->query('//s:definedNames')->item(0);if(!$names){$names=$workbook->createElementNS(self::S,'definedNames');$workbook->documentElement->appendChild($names);}
        $sheetName=$wx->query('//s:sheets/s:sheet')->item(0)->getAttribute('name');foreach(['_xlnm.Print_Titles'=>"'".$sheetName."'!\$5:\$6",'_xlnm.Print_Area'=>"'".$sheetName."'!\$A\$1:\$M\$".(11+$offset)]as$name=>$value){foreach(iterator_to_array($wx->query('//s:definedName[@name="'.$name.'"]'))as$old)$old->parentNode->removeChild($old);$node=$workbook->createElementNS(self::S,'definedName');$node->setAttribute('name',$name);$node->setAttribute('localSheetId','0');$node->appendChild($workbook->createTextNode($value));$names->appendChild($node);}
        $zip['xl/workbook.xml']=$workbook->saveXML();unset($zip);
    }
    private function cell(\DOMDocument $doc,\DOMElement $cell,string $value):void{while($cell->firstChild)$cell->removeChild($cell->firstChild);$cell->setAttribute('t','inlineStr');$is=$doc->createElementNS(self::S,'is');$t=$doc->createElementNS(self::S,'t');$t->appendChild($doc->createTextNode($value));$is->appendChild($t);$cell->appendChild($is);}
    private function xml(string $bytes):\DOMDocument{$doc=new \DOMDocument();if(!$doc->loadXML($bytes,LIBXML_NONET))throw new \RuntimeException('Invalid document template.');return $doc;}
    private function date(string $value):string{return (new \DateTimeImmutable($value))->format('d.m.Y');}
    private function run(array $command,string $dir):void
    {
        $process=proc_open($command,[0=>['file','/dev/null','r'],1=>['file',$dir.'/convert.log','a'],2=>['file',$dir.'/convert.log','a']],$pipes,$dir);
        if(!is_resource($process))throw new \RuntimeException('Document converter unavailable.');$deadline=microtime(true)+60;
        do{$state=proc_get_status($process);if(!$state['running'])break;if(microtime(true)>$deadline){proc_terminate($process,9);proc_close($process);throw new \RuntimeException('Document conversion timed out.');}usleep(100000);}while(true);
        $exit=proc_close($process);if(($state['exitcode']<0?$exit:$state['exitcode'])!==0)throw new \RuntimeException('Document conversion failed.');
    }
    private function remove(string $dir):void{if(!is_dir($dir))return;foreach(new \FilesystemIterator($dir)as$file){if($file->isDir()&&!$file->isLink())$this->remove($file->getPathname());else unlink($file->getPathname());}rmdir($dir);}
}
