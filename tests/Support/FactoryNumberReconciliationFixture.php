<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/Yii2/PreopeningFixture.php';
require_once __DIR__.'/FactoryNumberPreviewFixture.php';
final class FactoryNumberReconciliationFixture
{
 public PreopeningFixture $web;public string $scope;public array $input;public object $publisher;
 public static function id(int$n):string{return sprintf('99999999-9999-4999-8999-%012d',$n);}
 public function __construct(bool$publish=true){
  $this->web=new PreopeningFixture(dirname(__DIR__,2));$db=$this->web->db;$p=$this->web->p;$this->scope=hash('sha256','synthetic-ui-fkr');
  FMonitor2\InstallationProcess\FactoryNumberAddressCorrectionPermissionProvisioning::apply($db,$p);$role=(int)$db->query("SELECT role_id FROM {$p}fm2_pilot_roles WHERE code='erp_factory_reconciler'")->fetch_column();
  foreach([18,94]as$actor)$db->query("INSERT INTO {$p}fm2_pilot_user_roles(user_id,role_id,origin,assigned_at) VALUES($actor,$role,'fixture','2026-12-14T12:00:00Z')");
  $this->input=factoryFixture();$this->input['now']=gmdate('Y-m-d\TH:i:s\Z');$this->input['source']['observedAt']=gmdate('Y-m-d\TH:i:s\Z',time()-60);$this->input['targets']['objects'][0]['objectId']=4512;$this->input['targets']['objects'][0]['registrationNumber']='TEST-4512';$this->input['source']['rows'][0]['capacityRef']='capacity-630';
  $this->input['targets']['objects'][0]['factoryNumber']='0';$this->input['targets']['objects'][0]['readableAddress']='Москва, Тестовая, д. 10, корп. 1, стр. 2';$object=$this->input['targets']['objects'][0];$object['objectId']=4513;$object['registrationNumber']='TEST-4513';$object['capacityKg']=630;$object['entrance']='2';$this->input['targets']['objects']=[$object,$this->input['targets']['objects'][0]];
  $row=$this->input['source']['rows'][0];$row['surveyId']='survey-2';$row['orderId']='order-2';$row['unitId']='unit-2';$row['factoryNumber']='00124.26';$row['orderAddress']=$row['rawAddress']=str_replace('подъезд 1а','подъезд 2',$row['rawAddress']);$this->input['source']['rows'][]=$row;
  $this->publisher=FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory::publisher($db,$p,static fn():string=>gmdate('Y-m-d\TH:i:s\Z'));
  if($publish)assertSameValue('applied',$this->publisher->publish($this->scope,self::id(1),0,$this->input)['status'],'UI publication fixture');
 }
 public function close():void{$this->web->close();}
}
