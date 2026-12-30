<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Deterministic preparation over retained exports; no network or model dependency. */
final class FactoryNumberSnapshotPreparation
{
    public function prepare(array $input,array $current,array $bindings,array $legacy=[],?array $orders=null):array
    {
        $input['targets']['complete']=false;unset($input['targets']['inventoryCount'],$input['targets']['inventoryIdSha256']);
        $previous=array_column($input['targets']['objects'],null,'objectId');$oldHouses=array_column($input['targets']['houses'],null,'id');
        $bindingMap=array_column($bindings,null,'object_id');$legacyByReg=[];
        foreach($legacy as$r)$legacyByReg[$this->text($r['regnumber']??null)][]=$r;
        $houses=[];$objects=[];
        foreach($current as$o){
            $id=(int)$o['objectId'];$prior=$previous[$id]??[];$address=(string)($o['address']??'');$reg=(string)($o['registrationNumber']??'');
            $reference=null;$house=null;$binding=$bindingMap[$id]??null;
            if($binding!==null){
                $payload=$this->json($binding['source_json']??null);$fields=$payload['fields']??[];
                if($this->same($fields['address']??null,$address)&&$this->same($binding['registration_number']??null,$reg)&&self::uuid($binding['house_fias_id']??null)){
                    $reference=['fiasId'=>strtolower($binding['house_fias_id']),'address'=>$address,'registrationNumber'=>$reg,'origin'=>'fm_address_import'];
                    $e=$payload['evidence']??[];
                    if(is_array($e)&&strtolower((string)($e['house_fias_id']??''))===$reference['fiasId'])$house=$this->providerHouse($e,$reference['fiasId'],$address);
                }
            }
            if($reference===null&&$binding===null){
                $saved=$prior['houseReference']??null;
                if(is_array($saved)&&self::uuid($saved['fiasId']??null)&&$this->same($saved['address']??null,$address)&&$this->same($saved['registrationNumber']??null,$reg))$reference=$saved;
                elseif($this->same($prior['readableAddress']??null,$address)&&$this->same($prior['registrationNumber']??null,$reg)&&isset($oldHouses[$prior['houseId']??''])){
                    $old=$oldHouses[$prior['houseId']];if(self::uuid($old['fiasId']??null))$reference=['fiasId'=>strtolower($old['fiasId']),'address'=>$address,'registrationNumber'=>$reg,'origin'=>'retained_fm_binding'];
                }
                if($reference===null&&$this->text($reg)!==''&&$this->text($address)!==''){$refs=$legacyByReg[$this->text($reg)]??[];if(count($refs)===1&&$this->same($refs[0]['ordadr_address']??null,$address)&&self::uuid($refs[0]['ordadr']??null))$reference=['fiasId'=>strtolower($refs[0]['ordadr']),'address'=>$address,'registrationNumber'=>$reg,'origin'=>'legacy_fm_binding','sourceRowId'=>$refs[0]['id']??null,'sourceSha256'=>$refs[0]['sourceSha256']??null];}
            }
            $houseId='unresolved-object-'.$id;
            if($reference!==null){
                $houseId='legacy-fias-'.$reference['fiasId'];
                if($house===null){$retained=$oldHouses[$houseId]??null;$house=$retained??$this->textHouse($address,$reference['fiasId']);}
                $house['id']=$houseId;
                if(!isset($houses[$houseId])||($house['provenance']==='saved_fm_components'&&$houses[$houseId]['provenance']!=='saved_fm_components'))$houses[$houseId]=$house;
            }
            $speed=$o['speedMps']??null;$speed=match((string)$speed){'44'=>'1.0','134'=>'1.6',default=>$speed===null?null:(string)$speed};
            $objects[]=array_replace($prior,['objectId'=>$id,'houseId'=>$houseId,'houseReference'=>$reference,'houseEvidenceStatus'=>$reference===null?'unresolved':'known_fias',
                'readableAddress'=>$address,'registrationNumber'=>$reg,'entrance'=>$this->nullable($o['entrance']??null),'factoryNumber'=>$o['factoryNumber']??null,
                'capacityKg'=>$this->positiveInt($o['capacityKg']??null),'speedMps'=>$speed,'stopsCount'=>FactoryNumberTargetValue::stopsCount($o['stopsCount']??null),'floors'=>$o['floors']??null,'detailsRevision'=>$o['detailsRevision']??0,
                'actualStartDate'=>$o['actualStartDate']??null,'plannedStartDate'=>$o['plannedStartDate']??null,'program'=>(string)($payload['fields']['year']??$prior['program']??'')]);
            unset($payload);
        }
        ksort($houses,SORT_STRING);usort($objects,static fn($a,$b)=>$a['objectId']<=>$b['objectId']);
        $input['targets']['houses']=array_values($houses);$input['targets']['objects']=$objects;
        $input['targets']['catalogRevision']=hash('sha256',json_encode(array_values($houses),JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
        if($orders!==null)$input['source']['rows']=$this->orderEvidence($input['source']['rows'],$orders,(string)$input['source']['snapshotId']);
        $input['corrections']=[];
        return $input;
    }

    private function providerHouse(array $e,string $guid,string $raw):array
    {
        $blockType=$this->text($e['block_type']??null);$house=$this->emptyHouse($guid,$raw);
        $house=array_replace($house,['provenance'=>'saved_fm_components','region'=>$e['region']??null,'city'=>$e['city']??(($e['region']??'')==='Москва'?'Москва':null),
            'street'=>$e['street']??null,'streetType'=>$e['street_type']??'ул','house'=>$e['house']??null,'houseType'=>$e['house_type']??'д',
            'corpus'=>in_array($blockType,['к','корп','корпус'],true)?$this->nullable($e['block']??null):null,'building'=>in_array($blockType,['с','стр','строение'],true)?$this->nullable($e['block']??null):null,
            'area'=>$this->nullable($e['area']??null),'settlement'=>$this->nullable($e['settlement']??null),'readableAddress'=>$e['result']??$raw]);
        return $house;
    }
    private function emptyHouse(string $guid,string $raw):array
    {return ['id'=>'legacy-fias-'.$guid,'fiasId'=>$guid,'provenance'=>'retained_fm_house_id','region'=>'77','city'=>'Москва','street'=>null,'streetType'=>'ул','house'=>null,'houseType'=>'д','corpus'=>null,'building'=>null,'area'=>null,'settlement'=>null,'readableAddress'=>$raw];}
    private function textHouse(string $raw,string $guid):array
    {
        $house=$this->emptyHouse($guid,$raw);$text=preg_replace('/\s*\(подъезд[^)]*\)\s*$/ui','',trim($raw));
        if(preg_match('/^(?:г(?:ород)?\.?\s+)?Москва\s*,\s*(.+)$/ui',$text,$city)===1)$text=$city[1];
        elseif(preg_match('/^(?:г(?:ород)?\.?\s+)([^,]+),/ui',$text)===1)return $house;
        foreach(['building'=>'(?:строение|стр\.?|с\.?)','corpus'=>'(?:корпус|корп\.?|к\.?)']as$key=>$marker){if(preg_match('/(?:,|\s)'.$marker.'\s*([0-9]+(?:[\/-][0-9]+)*[а-яё]?)$/ui',$text,$m)){$house[$key]=$m[1];$text=trim(substr($text,0,-strlen($m[0])),' ,');}}
        if(!preg_match('/(?:,|\s)(?:д\.?\s*|дом\s*)?([0-9]+(?:[\/-][0-9]+)*[а-яё]?)$/ui',$text,$m))return $house;
        $house['house']=$m[1];$text=trim(substr($text,0,-strlen($m[0])),' ,');
        $types=['ул'=>'ул','улица'=>'ул','пер'=>'переулок','переулок'=>'переулок','бульв'=>'бульвар','бул'=>'бульвар','б-р'=>'бульвар','бульвар'=>'бульвар','просп'=>'проспект','пр-кт'=>'проспект','проспект'=>'проспект','проезд'=>'проезд','пр-д'=>'проезд','ш'=>'шоссе','шоссе'=>'шоссе','наб'=>'набережная','набережная'=>'набережная'];
        foreach($types as$marker=>$type){$q=preg_quote($marker,'/');if(preg_match('/^(.+?)\s+'.$q.'\.?$/ui',$text,$m)||preg_match('/^'.$q.'\.?\s+(.+)$/ui',$text,$m)){$house['street']=$m[1];$house['streetType']=$type;break;}}
        return $house;
    }
    private function orderEvidence(array $rows,array $orders,string $snapshot):array
    {
        $index=[];
        foreach($orders as$order){
            if(!in_array($order['deleted']??null,[0,false,'0'],true)||!self::sourceId($order['erp_id']??null))continue;
            $address=$order['address']??null;$number=$order['number']??null;$v=$this->json($order['address_value']??null);
            if(!is_string($address)||!is_string($number)||!self::uuid($v['houseId']??null)||!$this->same($v['value']??null,$address))continue;
            if(FactoryNumberMoscowScope::classify($address)==='outside_moscow')continue;
            $key=hash('sha256',json_encode([rtrim($number,' '),$this->text($address)],JSON_THROW_ON_ERROR));
            $index[$key][]=['houseFiasId'=>strtolower($v['houseId']),'orderId'=>strtolower($order['erp_id']),'payloadSha256'=>hash('sha256',(string)$order['address_value'])];
        }
        foreach($rows as&$row){
            unset($row['houseEvidence']);$key=hash('sha256',json_encode([$row['factoryNumber']??null,$this->text($row['rawAddress']??null)],JSON_THROW_ON_ERROR));$found=$index[$key]??[];
            if($found===[]||count(array_unique(array_column($found,'houseFiasId')))!==1)continue;
            usort($found,static fn($a,$b)=>[$a['orderId'],$a['payloadSha256']]<=>[$b['orderId'],$b['payloadSha256']]);
            $row['houseEvidence']=['kind'=>'erp_order_delivery_house_v1','houseFiasId'=>$found[0]['houseFiasId'],'rawAddressSha256'=>hash('sha256',(string)$row['rawAddress']),'factoryNumber'=>$row['factoryNumber'],'snapshotId'=>$snapshot,'orders'=>$found];
        }unset($row);return $rows;
    }
    public static function sourceId(mixed $v):bool{return is_string($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/Di',$v)===1&&str_replace(['0','-'],'',$v)!=='';}
    public static function uuid(mixed $v):bool{return is_string($v)&&preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/Di',$v)===1;}
    private function json(mixed $v):array{if(!is_string($v))return[];try{$out=json_decode($v,true,64,JSON_THROW_ON_ERROR);return is_array($out)?$out:[];}catch(\JsonException){return[];}}
    private function text(mixed $v):string{return mb_strtolower(trim((string)($v??'')));}
    private function same(mixed $a,mixed $b):bool{return $a!==null&&$b!==null&&$this->text($a)===$this->text($b);}
    private function nullable(mixed $v):?string{return $v===null||trim((string)$v)===''?null:trim((string)$v);}
    private function positiveInt(mixed $v):?int{return (is_int($v)||is_string($v))&&ctype_digit((string)$v)&&(int)$v>0?(int)$v:null;}
}
