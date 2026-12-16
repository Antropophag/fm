<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;
final class ContractNormImportApplication
{
 public function __construct(private ContractNormApplication $owner){}
 public function run(array$input,int$actor,bool$apply=false):array
 {
  $hash=$input['sourceSha256']??null;$rows=$input['rows']??null;if(!is_string($hash)||preg_match('/^[a-f0-9]{64}$/D',$hash)!==1||!is_array($rows)||$rows===[])return['status'=>'rejected','rows'=>[]];$commands=[];
  foreach($rows as$n=>$row){if(!is_array($row)||array_key_exists('actorId',$row)||array_key_exists('sourceSha256',$row))return['status'=>'rejected','reasonCode'=>'reserved_field','rows'=>[['row'=>$n+1,'status'=>'rejected','reasonCode'=>'reserved_field']]];$c=array_merge($row,['actorId'=>$actor,'sourceSha256'=>$hash]);if(ContractNormCommand::normalize($c)===null)return['status'=>'rejected','reasonCode'=>'invalid_row','rows'=>[['row'=>$n+1,'status'=>'rejected','reasonCode'=>'invalid_row']]];$commands[]=$c;}
  if(!$apply)return['status'=>'preview','rows'=>array_map(static fn($c,$n)=>['row'=>$n+1,'status'=>'valid','objectId'=>$c['objectId'],'days'=>$c['days']],$commands,array_keys($commands))];
  $out=[];foreach($commands as$n=>$c)$out[]=['row'=>$n+1]+$this->owner->record($c);$statuses=array_column($out,'status');$complete=count(array_filter($statuses,static fn($s)=>in_array($s,['applied','replayed'],true)))===count($statuses);$status=!$complete?'partial':(count(array_filter($statuses,static fn($s)=>$s==='applied'))>0?'applied':'replayed');return['status'=>$status,'rows'=>$out];
 }
}
