<?php
declare(strict_types=1);
namespace FMonitor2\InspectionEvidence;

trait MariaDbYiiChecklistRead
{
        public function offlineManifest(int $actorId,int $page=1,int $size=50):array
        {
            if($page<1||$size<1||$size>50)throw new \OutOfBoundsException();
            $first=$this->queue($actorId,1,50,'mine','',true);$pages=(int)($first[0]['_pagination']['pages']??1);$rows=$first;
            for($current=2;$current<=$pages;$current++)$rows=array_merge($rows,$this->queue($actorId,$current,50,'mine','',true));
            $items=[];
            foreach($rows as$row){$objectId=(int)$row['id'];$access=$this->access($actorId,$objectId);if(!($access['read']??false)||!($access['assigned']??false))continue;
                $items[$objectId]=['objectId'=>$objectId,'checklistUrl'=>'/pilot/construction-control/objects/'.$objectId.'/checklist','address'=>(string)$row['address'],'registrationNumber'=>(string)$row['registrationNumber'],'entrance'=>(string)$row['entrance'],'completed'=>(bool)$row['completed']];}
            ksort($items,SORT_NUMERIC);$items=array_values($items);$total=count($items);$manifestPages=max(1,(int)ceil($total/$size));if($page>$manifestPages)throw new \OutOfBoundsException();
            $setVersion=hash('sha256',implode(',',array_map(static fn(array$item):string=>(string)$item['objectId'],$items)));
            return['userId'=>$actorId,'page'=>$page,'pages'=>$manifestPages,'total'=>$total,'setVersion'=>$setVersion,'items'=>array_slice($items,($page-1)*$size,$size)];
        }

        public function access(int $actorId,int $objectId):array
        {
            $case=$this->case($objectId,false);
    if($case===null)return['exists'=>false];
            $factoryNumber=\FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::sqlValue('zavnumber','m.zavnumber','details');
            $profile=$this->one("SELECT u.status,u.activation_state,m.ordadr_address address,m.entrance,m.regnumber registration_number,{$factoryNumber} order_number FROM {$this->t('fm2_pilot_users')} u JOIN {$this->t('fm2_installation_cases')} c ON c.legacy_installation_object_id=? JOIN {$this->tLegacy('fm_maintable')} m ON m.id=c.legacy_installation_object_id LEFT JOIN {$this->t('fm2_object_detail_edits')} details ON details.object_id=c.legacy_installation_object_id WHERE u.user_id=?",[$objectId,$actorId]);
            if($profile===null||!in_array($profile['status'],[1,'1'],true)||$profile['activation_state']!=='active')return['exists'=>true,'read'=>false,'active'=>false];
    $permissions=$this->permissions($actorId);
    $role=$this->roleAccess($actorId);
    $read=$role||in_array('checklist.read',$permissions,true)||in_array('inspection.item.complete',$permissions,true);
    $assignment=$this->currentEngineerAssignment($objectId);if($assignment['status']==='unavailable')throw new \RuntimeException();$engineer=$assignment['status']==='found'?$assignment['engineer']:null;
    $card=in_array($case['process_state'],['working','completed'],true)?null:$this->authoritativeCard($actorId,$objectId);
    $ready=($card['status']??null)==='Готов к открытию'&&!($card['hasPtoAct']??false);
            return['exists'=>true,'read'=>$read,'active'=>true,'opened'=>$case['process_state']==='working','ready'=>$ready,'openingIntent'=>$ready?($card['confirmedOriginal']??null):null,'roleAccess'=>$role,'itemComplete'=>in_array('inspection.item.complete',$permissions,true),'assigned'=>(int)($engineer['userId']??0)===$actorId,'photoRevoke'=>in_array('inspection.photo.revoke',$permissions,true),'address'=>$profile['address'],'entrance'=>$profile['entrance'],'registrationNumber'=>$profile['registration_number'],'orderNumber'=>$profile['order_number'],'engineer'=>$engineer,'technicalDocuments'=>$this->technicalDocuments($profile['order_number']??null)];
        }

        public function projection(int $objectId):array
        {
            $case=$this->case($objectId,false);
    if($case===null)throw new \OutOfBoundsException();
    $id=(int)$case['id'];
    $revision=(int)($this->one("SELECT revision_no FROM {$this->t('fm2_checklist_revisions')} WHERE installation_case_id=?",[$id])['revision_no']??0);
            $crew=$this->crew($id,$objectId);
    $current=[];
    foreach($crew as$x)$current[(string)$x['tabId']]=$x;
    $assigned=[];
    foreach($this->all("SELECT oi.* FROM {$this->t('fm2_checklist_operation_installers')} oi JOIN {$this->t('fm2_checklist_operations')} o ON o.client_operation_id=oi.client_operation_id WHERE o.installation_case_id=? ORDER BY oi.installer_tab_id",[$id])as$r){
        $currentInstaller=$current[(string)$r['installer_tab_id']]??null;
        $assigned[$r['client_operation_id']][]=[
            'tabId'=>(string)$r['installer_tab_id'],'fio'=>$r['fio_snapshot'],'position'=>$r['position_snapshot'],
            'employmentStatus'=>$currentInstaller!==null?$currentInstaller['employmentStatus']:$r['employment_status_snapshot'],
            'employmentStatusSnapshot'=>$r['employment_status_snapshot'],
            'dismissalEffectiveAt'=>$currentInstaller!==null?$currentInstaller['dismissalEffectiveAt']:$r['dismissal_effective_at_snapshot'],
            'sourceUpdatedAt'=>$r['workforce_source_updated_at_snapshot'],
            'currentlyAssigned'=>$currentInstaller!==null,'assignmentSource'=>$r['assignment_source'],
        ];
    }
            $items=[];
    $sections=[];
    foreach($this->all("SELECT * FROM {$this->t('fm2_checklist_operations')} WHERE installation_case_id=? ORDER BY id",[$id])as$r)
        {$template=['snapshotId'=>$r['template_snapshot_id']===null?null:(int)$r['template_snapshot_id'],'version'=>$r['template_snapshot_version'],'contentSha256'=>$r['template_content_sha256']];
    if(in_array($r['operation_type'],['item_completed','item_installers_changed'],true))$items[(string)$r['item_id']]=['clientOperationId'=>$r['client_operation_id'],'actorUserId'=>(int)$r['actor_user_id'],'deviceTime'=>$r['device_time'],'serverReceivedAt'=>$r['server_received_at'],'revision'=>(int)$r['accepted_revision'],'template'=>$template,'installers'=>$assigned[$r['client_operation_id']]??[]];
    if($r['operation_type']==='completion_retracted')
        {unset($items[(string)$r['item_id']],$sections[(string)$r['section_id']]);
    }if($r['operation_type']==='section_completed')$sections[(string)$r['section_id']]=['clientOperationId'=>$r['client_operation_id'],'serverReceivedAt'=>$r['server_received_at'],'revision'=>(int)$r['accepted_revision'],'template'=>$template];
    }
            $photos=[];
    foreach($this->all("SELECT id,section_id,upload_operation_id,sha256,mime_type,byte_size,original_name,actor_user_id,device_time,server_received_at FROM {$this->t('fm2_checklist_photos')} WHERE installation_case_id=? AND revoked_at IS NULL ORDER BY id",[$id])as$r)$photos[]=['id'=>(int)$r['id'],'sectionId'=>(int)$r['section_id'],'clientOperationId'=>$r['upload_operation_id'],'sha256'=>$r['sha256'],'mime'=>$r['mime_type'],'size'=>(int)$r['byte_size'],'originalName'=>$r['original_name'],'actorUserId'=>(int)$r['actor_user_id'],'deviceTime'=>$r['device_time'],'serverReceivedAt'=>$r['server_received_at']];
            return['revision'=>$revision,'crew'=>$crew,'items'=>$items,'photos'=>$photos,'completedSections'=>$sections];
        }

        public function photo(int $objectId,int $photoId):?array
        {
            $case=$this->case($objectId,false);
            if($case===null)return null;
            $row=$this->one("SELECT storage_name,sha256,mime_type,byte_size FROM {$this->t('fm2_checklist_photos')} WHERE id=? AND installation_case_id=? AND revoked_at IS NULL",[$photoId,(int)$case['id']]);
            if($row===null)return null;
            return['storageName'=>(string)$row['storage_name'],'sha256'=>(string)$row['sha256'],'mime'=>(string)$row['mime_type'],'size'=>(int)$row['byte_size']];
        }

        public function queue(int $actorId,int $page=1,int $size=50,string$ownership='mine',string$query='',bool$includeCompleted=false):array
        {
            $permissions=$this->permissions($actorId);
            if(!in_array('construction_control.read',$permissions,true))throw new \DomainException();
            $canSchedule=in_array('inspection.schedule',$permissions,true);
    $hasPtoAct="EXISTS(SELECT 1 FROM {$this->t('fm2_pilot_completion_facts')} f WHERE f.installation_case_id=c.id AND f.fact_type='pto_act')";
    $hasDeclaration="EXISTS(SELECT 1 FROM {$this->t('fm2_pilot_completion_facts')} f WHERE f.installation_case_id=c.id AND f.fact_type='declaration')";
    $hasOriginalRoot="EXISTS(SELECT 1 FROM {$this->t('fm2_assignment_order_original_roots')} original_root JOIN {$this->t('fm2_assignment_order_selections')} selected ON selected.installation_case_id=c.id AND selected.assignment_order_id=original_root.assignment_order_id WHERE original_root.installation_case_id=c.id AND selected.selection_revision=(SELECT MAX(latest.selection_revision) FROM {$this->t('fm2_assignment_order_selections')} latest WHERE latest.installation_case_id=c.id) AND BINARY selected.composition_identity=BINARY original_root.composition_identity AND BINARY selected.composition_sha256=BINARY original_root.composition_sha256)";
    $completed="($hasPtoAct AND $hasDeclaration)";$active="((c.process_state='working' AND (NOT $hasPtoAct OR $hasDeclaration)) OR ".($includeCompleted?"(c.process_state='completed' AND $completed) OR ":'')."(c.process_state IN('needs_assignment_order','assignment_order_prepared') AND NOT $hasPtoAct AND $hasOriginalRoot))";
    $address=\FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::sqlValue('address','m.ordadr_address','details');$entrance=\FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::sqlValue('entrance','m.entrance','details');$registration=\FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::sqlValue('regnumber','m.regnumber','details');$factoryNumber=\FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails::sqlValue('zavnumber','m.zavnumber','details');
    $where=[$active];$params=[];
    if(!$includeCompleted)$where[]="NOT $completed";
    if($ownership==='mine'){$where[]="EXISTS(SELECT 1 FROM {$this->t('fm2_control_engineer_assignments')} own WHERE own.installation_case_id=c.id AND own.assignment_sequence=(SELECT MAX(latest.assignment_sequence) FROM {$this->t('fm2_control_engineer_assignments')} latest WHERE latest.installation_case_id=c.id) AND own.engineer_user_id=?)";$params[]=$actorId;}
    $currentPlans=\FMonitor2\InstallationProcess\MariaDbYiiInspectionPlanning::currentProjectionSql($this->prefix,'?');
    $from=" FROM {$this->t('fm2_installation_cases')} c JOIN {$this->tLegacy('fm_maintable')} m ON m.id=c.legacy_installation_object_id LEFT JOIN {$this->t('fm2_object_detail_edits')} details ON details.object_id=c.legacy_installation_object_id LEFT JOIN ($currentPlans) inspection_plan ON inspection_plan.installation_case_id=c.id";$today=(new \DateTimeImmutable($this->now))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d');
    if($query!==''){$scope=implode(' AND ',$where);$candidates=$this->all("SELECT c.legacy_installation_object_id object_id,$address address,$entrance entrance,$registration registration_number,$factoryNumber factory_number{$from} WHERE $scope ORDER BY c.legacy_installation_object_id",array_merge([$today],$params));$ids=\FMonitor2\AddressRegister\Search::ids(array_map(static fn(array$r):array=>['id'=>(int)$r['object_id'],'address'=>(string)$r['address'],'entrance'=>(string)$r['entrance'],'extra'=>[(string)$r['registration_number'],(string)$r['factory_number']]],$candidates),$query);$where[]='c.legacy_installation_object_id IN('.($ids===[]?'0':implode(',',array_map('intval',$ids))).')';}
    $predicate=implode(' AND ',$where);array_unshift($params,$today);
    $sql="SELECT c.id case_id,c.process_state,c.legacy_installation_object_id object_id,$factoryNumber order_number,$address address,$entrance entrance,$registration registration_number,e.first_shipment_date,e.full_shipment_date,$hasPtoAct has_pto_act,$hasDeclaration has_declaration,(SELECT MAX(device_time) FROM {$this->t('fm2_checklist_operations')} o WHERE o.installation_case_id=c.id) last_activity_at,inspection_plan.schedule_id inspection_schedule_id,inspection_plan.inspection_date,inspection_plan.inspection_version,inspection_plan.inspection_count,(inspection_plan.inspection_date=?) inspection_today".$from." LEFT JOIN {$this->t('fm2_equipment_fact_current')} e ON e.object_id=c.legacy_installation_object_id WHERE $predicate ORDER BY inspection_today DESC,has_pto_act AND has_declaration,last_activity_at IS NOT NULL,last_activity_at,c.legacy_installation_object_id";
    if((int)($this->one("SELECT MAX(COALESCE(inspection_plan.inspection_count,0)) n".$from." WHERE $predicate",$params)['n']??0)>1)throw new \RuntimeException('Multiple current inspection plans.');
    $total=(int)($this->one("SELECT COUNT(*) n".$from." WHERE $predicate",$params)['n']??0);$offset=($page-1)*$size;
    $pages=max(1,(int)ceil($total/$size));
    if($page>$pages)throw new \OutOfBoundsException();
    $rows=$this->all($sql.' LIMIT '.(int)$size.' OFFSET '.(int)$offset,array_merge([$today],$params));
    $documents=$this->effectiveTechnicalDocuments(array_column($rows,'order_number'));
    foreach($rows as&$r)
        {if((int)$r['inspection_count']>1)throw new \RuntimeException('Multiple current inspection plans.');$completed=(bool)$r['has_pto_act']&&(bool)$r['has_declaration'];$assignment=$this->currentEngineerAssignment((int)$r['object_id']);if($assignment['status']==='unavailable')throw new \RuntimeException();$engineer=$assignment['status']==='found'?$assignment['engineer']:null;if($completed&&$engineer===null)$engineer=$this->engineer((int)$r['case_id']);$r['ready']=in_array($r['process_state'],['needs_assignment_order','assignment_order_prepared'],true);$r['controlEngineer']=$engineer;$r['id']=(int)$r['object_id'];
    $r['registrationNumber']=$r['registration_number'];
    $r['factoryNumber']=$r['order_number'];
    $r['canSchedule']=$canSchedule&&in_array($r['process_state'],['working','needs_assignment_change','needs_assignment_order','assignment_order_prepared'],true)&&$engineer!==null;
    $r['completed']=$completed;
    $r['lastChecklistActivityAt']=$r['last_activity_at'];
    $r['inspectionToday']=(bool)$r['inspection_today'];$r['inspectionPlan']=$r['inspection_schedule_id']===null?null:['scheduleId'=>(int)$r['inspection_schedule_id'],'version'=>(int)$r['inspection_version'],'inspectionDate'=>(string)$r['inspection_date']];
    $r['firstShipmentDate']=$r['first_shipment_date'];
    $r['fullShipmentDate']=$r['full_shipment_date'];
    $orderNumber=$r['order_number']??null;
    if($orderNumber===null||$orderNumber===''){$r['technicalDocumentStatus']='order_number_missing';$r['technicalDocument']=null;}
    elseif($documents===null){$r['technicalDocumentStatus']='unavailable';$r['technicalDocument']=null;}
    else{$document=$documents[(string)$orderNumber]??null;$r['technicalDocumentStatus']=$document===null?'empty':($document===false?'unavailable':'available');$r['technicalDocument']=is_array($document)?$document:null;}
    $r['_pagination']=['page'=>$page,'pages'=>$pages,'total'=>$total,'pageSize'=>$size];
    }return$rows;
        }

        private function technicalDocuments(mixed$orderNumber):array
        {
            if($orderNumber===null||$orderNumber==='')return['status'=>'order_number_missing','links'=>[]];
            $orderNumber=(string)$orderNumber;
            try{$rows=$this->all("SELECT DISTINCT source_folder_name,url FROM {$this->t('fm2_bitrix_order_document_links')} WHERE BINARY order_number=BINARY ? ORDER BY source_folder_name,url",[$orderNumber]);}
            catch(\Throwable){return['status'=>'unavailable','links'=>[]];}
            if(count($rows)!==1)return['status'=>$rows===[]?'empty':'unavailable','links'=>[]];
            return['status'=>'available','links'=>[['name'=>(string)$rows[0]['source_folder_name'],'url'=>(string)$rows[0]['url']]]];
        }

        private function effectiveTechnicalDocuments(array$orderNumbers):?array
        {
            $orders=[];foreach($orderNumbers as$value)if($value!==null&&$value!=='')$orders[(string)$value]=true;$orders=array_keys($orders);
            if($orders===[])return[];
            try{$rows=$this->all("SELECT DISTINCT order_number,source_folder_name,url FROM {$this->t('fm2_bitrix_order_document_links')} WHERE BINARY order_number IN (".implode(',',array_fill(0,count($orders),'?')).") ORDER BY order_number,source_folder_name,url",$orders);}
            catch(\Throwable){return null;}
            $documents=[];foreach($rows as$row){$order=(string)$row['order_number'];$document=['name'=>(string)$row['source_folder_name'],'url'=>(string)$row['url']];$documents[$order]=array_key_exists($order,$documents)?false:$document;}return$documents;
        }

        public function completion(int $objectId):array{$case=$this->case($objectId,false);
    if(!$case)return['cap'=>85,'complete'=>false];
    $facts=$this->all("SELECT fact_type FROM {$this->t('fm2_pilot_completion_facts')} WHERE installation_case_id=?",[(int)$case['id']]);
    $types=array_column($facts,'fact_type');
    $complete=in_array('pto_act',$types,true)&&in_array('declaration',$types,true);
    return['cap'=>$complete?100:85,'complete'=>$complete];
    }

        private function application(int$case):?array{try{$row=$this->one("SELECT application_id,application_sequence,control_engineer_user_id,selected_snapshot_json,eligibility_snapshot_json FROM {$this->t('fm2_assignment_order_applications')} WHERE installation_case_id=? ORDER BY application_sequence DESC LIMIT 1",[$case]);
    if(!$row)return null;
    $selected=json_decode($row['selected_snapshot_json'],true,32,JSON_THROW_ON_ERROR);
    $eligibility=json_decode($row['eligibility_snapshot_json'],true,32,JSON_THROW_ON_ERROR);
    $ids=array_column($selected['selectedInstallers'],'tabId');
    return['application'=>['caseId'=>$case,'applicationId'=>(int)$row['application_id'],'sequence'=>(int)$row['application_sequence'],'engineerUserId'=>(int)$row['control_engineer_user_id'],'installerTabIds'=>array_map('intval',$ids)],'selectedInstallers'=>$selected['selectedInstallers'],'selectedEngineer'=>$selected['selectedEngineer'],'eligibility'=>$eligibility];
    } catch(\mysqli_sql_exception)
        {return null;
    }}

        private function case(int$id,bool$lock):?array{return$this->one("SELECT id,process_state FROM {$this->t('fm2_installation_cases')} WHERE legacy_installation_object_id=? LIMIT 2".($lock?' FOR UPDATE':''),[$id]);
    }

        private function permissions(int$id):array{return array_column($this->all("SELECT DISTINCT rp.permission FROM {$this->t('fm2_pilot_users')} u JOIN {$this->t('fm2_pilot_user_roles')} ur ON ur.user_id=u.user_id JOIN {$this->t('fm2_pilot_roles')} r ON r.role_id=ur.role_id JOIN {$this->t('fm2_pilot_role_permissions')} rp ON rp.role_id=r.role_id WHERE u.user_id=? AND u.status=1 AND u.activation_state='active' AND r.status=1",[$id]),'permission');
    }

        private function roleAccess(int$id):bool{return$this->one("SELECT 1 FROM {$this->t('fm2_pilot_users')} u JOIN {$this->t('fm2_pilot_user_roles')} ur ON ur.user_id=u.user_id JOIN {$this->t('fm2_pilot_roles')} r ON r.role_id=ur.role_id WHERE u.user_id=? AND u.status=1 AND u.activation_state='active' AND r.status=1 AND r.code IN('construction_control_engineer','manager') LIMIT 1",[$id])!==null;
    }

        private function engineer(int$case):?array{$r=$this->one("SELECT COALESCE(aa.control_engineer_user_id,CAST(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.engineer.userId')) AS UNSIGNED),NULLIF(m.responsstroicontrol,0)) id,COALESCE(JSON_UNQUOTE(JSON_EXTRACT(aa.selected_snapshot_json,'$.selectedEngineer.fullName')),JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.engineer.fullName')),pu.full_name) name FROM {$this->t('fm2_installation_cases')} c JOIN {$this->tLegacy('fm_maintable')} m ON m.id=c.legacy_installation_object_id LEFT JOIN {$this->t('fm2_assignment_order_applications')} aa ON aa.application_id=(SELECT latest.application_id FROM {$this->t('fm2_assignment_order_applications')} latest WHERE latest.installation_case_id=c.id ORDER BY latest.application_sequence DESC LIMIT 1) LEFT JOIN {$this->t('fm2_process_events')} e ON e.id=(SELECT MAX(latest.id) FROM {$this->t('fm2_process_events')} latest WHERE latest.installation_case_id=c.id AND latest.event_type='control_engineer_changed') LEFT JOIN {$this->t('fm2_pilot_users')} pu ON pu.user_id=COALESCE(aa.control_engineer_user_id,CAST(JSON_UNQUOTE(JSON_EXTRACT(e.payload_json,'$.engineer.userId')) AS UNSIGNED),NULLIF(m.responsstroicontrol,0)) WHERE c.id=?",[$case]);
    if(!$r||!(int)$r['id'])return null;
    return['userId'=>(int)$r['id'],'fullName'=>(string)$r['name']];
    }

        private function selectedEngineer(int$case):?array{$r=$this->one("SELECT control_engineer_user_id id,control_engineer_fio_snapshot name FROM {$this->t('fm2_assignment_order_selections')} WHERE installation_case_id=? ORDER BY selection_revision DESC LIMIT 1",[$case]);if(!$r||!(int)$r['id'])return$this->engineer($case);return['userId'=>(int)$r['id'],'fullName'=>(string)$r['name']];}

        private function authoritativeCard(int$actorId,int$objectId):?array{if(!$this->yii instanceof \yii\db\Connection)return null;return \FMonitor2\YiiRuntime\InstallationProcessFactory::card($this->yii,$this->prefix,$this->legacyPrefix)->read($actorId,$objectId);}

        private function crew(int$case,?int$object=null):array{if($application=$this->application($case))
        {$proof=[];
    foreach($application["eligibility"]as$x)$proof[(string)$x["tabId"]]=$x;
    $rows=[];
    foreach($application["selectedInstallers"]as$x)
        {$p=$proof[(string)$x["tabId"]]??[];
    $rows[]=["tabId"=>(string)$x["tabId"],"fio"=>$x["fullName"],"position"=>$x["position"],"employmentStatus"=>$p["employmentStatus"]??"unknown","dismissalEffectiveAt"=>$p["employedTo"]??null,"sourceUpdatedAt"=>$p["sourceUpdatedAt"]??"","currentlyAssigned"=>true];
    }return$rows;
    }$rows=$this->all("SELECT oi.installer_tab_id tabId,COALESCE(w.fio,oi.fio_snapshot) fio,COALESCE(w.position,oi.position_snapshot) position,COALESCE(w.employment_status,oi.employment_status_snapshot) employmentStatus,w.dismissal_effective_at dismissalEffectiveAt,COALESCE(w.workforce_source_updated_at,oi.workforce_source_updated_at_snapshot) sourceUpdatedAt FROM {$this->t('fm2_assignment_orders')} o JOIN {$this->t('fm2_order_installers')} oi ON oi.assignment_order_id=o.id LEFT JOIN {$this->t('fm2_workforce_catalog')} w ON w.installer_tab_id=oi.installer_tab_id WHERE o.installation_case_id=? AND o.status='registered' AND o.version_no=(SELECT MAX(x.version_no) FROM {$this->t('fm2_assignment_orders')} x WHERE x.installation_case_id=o.installation_case_id AND x.status='registered') ORDER BY oi.installer_tab_id",[$case]);
    foreach($rows as&$r)
        {$r['tabId']=(string)$r['tabId'];
    $r['currentlyAssigned']=true;
    }return$rows;
    }

        private function selected(int$case,mixed$ids):?array{if(!is_array($ids)||$ids===[]||count($ids)!==count(array_unique(array_map('strval',$ids))))return null;
    $crew=[];
    foreach($this->crew($case)as$x)$crew[(string)$x['tabId']]=$x;
    $out=[];
    foreach($ids as$id)
        {if(!isset($crew[(string)$id]))return null;
    $out[]=$crew[(string)$id];
    }return$out;
    }

}
