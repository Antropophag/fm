<?php

declare(strict_types=1);

namespace FMonitor2\Workforce;

use FMonitor2\InstallationProcess\YiiObjectCardApplicationIntegrity;
use FMonitor2\InstallationProcess\MariaDbEffectiveObjectDetails;
use FMonitor2\InstallationProcess\MariaDbYiiObjectQueue;
use yii\db\Connection;
use yii\db\Expression;
use yii\db\Query;

final class MariaDbInstallerUtilization
{
    private const PAGE_SIZE = 50;

    public function __construct(private readonly Connection $db, private readonly string $processPrefix, private readonly string $legacyPrefix)
    {
        foreach ([$processPrefix, $legacyPrefix] as $prefix) {
            if (strlen($prefix) > 32 || preg_match('/^[A-Za-z0-9_]*$/D', $prefix) !== 1) throw new \RuntimeException('Utilization configuration unavailable.');
        }
    }

    public function directory(array $filters, int $actorId=0):array
    {
        [$ids,$total,$summary]=$this->directoryPage($filters,$actorId);$pages=max(1,(int)ceil($total/self::PAGE_SIZE));if($filters['page']>$pages)throw new \OutOfRangeException('Directory page unavailable.');$projection=$this->projection($actorId,$ids);$byId=[];foreach($projection['directory']as$row)$byId[$row['installer_tab_id']]=$row;$rows=[];foreach($ids as$id)if(isset($byId[$id]))$rows[]=$byId[$id];
        return['summary'=>$summary,'rows'=>$rows,'filters'=>$filters+['total'=>$total,'pages'=>$pages]];
    }

    public function card(int $tabId, int $historyPage, int $actorId=0): array
    {
        $projection = $this->projection($actorId, [$tabId]);
        $installer = null;
        foreach ($projection['directory'] as $candidate) if ($candidate['installer_tab_id'] === $tabId) $installer = $candidate;
        if ($installer === null) throw new \DomainException('Installer not found.');
        $installer['assignments']=$installer['currentWorks'];
        $installer['employment'] = $this->employmentHistory($tabId);
        [$periods,$periodTotal]=$this->historyPage($tabId,$historyPage,$actorId);
        $pages = max(1, (int) ceil($periodTotal / self::PAGE_SIZE));
        if ($historyPage > $pages) throw new \OutOfRangeException('History page unavailable.');
        return $projection + ['installer'=>$installer,'periods'=>$periods,'history'=>['page'=>$historyPage,'pages'=>$pages,'total'=>$periodTotal]];
    }

    private function employmentHistory(int $tabId): array
    {
        $p = $this->processPrefix;
        $rows = $this->db->createCommand(<<<SQL
            SELECT w.employed_from, w.first_observed_dismissed_at, w.employment_status current_status,
                   w.dismissal_effective_at current_dismissal,
                   o.observed_at, o.employment_status, o.dismissal_effective_at
            FROM `{$p}fm2_workforce_catalog` w
            LEFT JOIN `{$p}fm2_workforce_observations` o
              ON o.employee_number = w.installer_tab_id AND o.delivery_system = w.delivery_system
             AND o.delivery_person_id = w.delivery_person_id AND o.reconciliation_state = 'delivered'
            WHERE w.installer_tab_id = :tab
            ORDER BY o.id
            SQL, [':tab' => $tabId])->queryAll();
        $events = [];
        $previous = null;
        foreach ($rows as $row) {
            if ($row['observed_at'] === null) continue;
            $status = $row['employment_status'];
            if ($status !== $previous) {
                $events[] = ['status' => $status, 'seen' => $row['observed_at'], 'effective' => null];
            }
            if ($status === 'dismissed' && $row['dismissal_effective_at'] !== null) {
                $events[array_key_last($events)]['effective'] = $row['dismissal_effective_at'];
            }
            $previous = $status;
        }
        $catalog = $rows[0];
        $first = $events[0]['seen'] ?? null;
        if ($catalog['current_status'] === 'dismissed') {
            if ($previous !== 'dismissed') {
                $events[] = ['status'=>'dismissed', 'effective'=>$catalog['current_dismissal'],
                    'seen'=>$previous === null ? $catalog['first_observed_dismissed_at'] : null];
            } elseif ($catalog['current_dismissal'] !== null) {
                $events[array_key_last($events)]['effective'] = $catalog['current_dismissal'];
            }
        }
        return ['hired'=>$catalog['employed_from'], 'first'=>$first, 'events'=>$events];
    }

    public function compact(array $tabIds,int $actorId=0): array
    {
        $ids=array_values(array_unique(array_filter(array_map('intval',$tabIds),static fn(int$id):bool=>$id>0)));if($ids===[])return[];$wanted=array_fill_keys($ids,true);$result=[];
        foreach($this->projection($actorId,$ids)['installers'] as$row)if(isset($wanted[$row['installer_tab_id']]))$result[$row['installer_tab_id']]=['currentWorkCount'=>$row['currentWorkCount'],'upcomingAssignments'=>array_map(static fn(array$a):array=>['objectId'=>$a['object_id'],'registrationNumber'=>$a['registration_number'],'address'=>$a['address'],'plannedStartDate'=>$a['planned_start']],$row['upcomingAssignments'])];
        return$result;
    }

    public function forecast(string $cutoff, int $actorId=0): array
    {
        return $this->buildForecast($cutoff, true);
    }

    public function forecastSummary(string $cutoff): array
    {
        return $this->buildForecast($cutoff, false);
    }

    private function buildForecast(string $cutoff, bool $includeMembers): array
    {
        if (!$this->date($cutoff)) throw new \InvalidArgumentException('Forecast cutoff unavailable.');
        $zone=new \DateTimeZone('Europe/Moscow');$day=new \DateTimeImmutable($cutoff,$zone);$monday=$day->modify('monday this week');
        $weeks=[];for($i=0;$i<6;$i++){$start=$monday->modify("+$i week");$weeks[]=['start'=>$start->format('Y-m-d'),'end'=>$start->modify('+6 days')->format('Y-m-d'),'denominator'=>0,'busy'=>0,'free'=>0,'unknown'=>0,'releasing'=>0,'conflict'=>0]+($includeMembers ? ['members'=>[]] : []);}
        $p=$this->processPrefix;$l=$this->legacyPrefix;$plannedStart=MariaDbYiiObjectQueue::plannedStartDateExpression('m.workdatestart');$effectiveReg=MariaDbEffectiveObjectDetails::sqlValue('regnumber','m.regnumber','e');$effectiveAddress=MariaDbEffectiveObjectDetails::sqlValue('address','m.ordadr_address','e');
        $gap=(int)$this->db->createCommand("SELECT COUNT(*) FROM `{$p}fm2_installation_cases` c WHERE c.actual_start_date IS NOT NULL AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` pf WHERE pf.installation_case_id=c.id AND pf.fact_type='pto_act') AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_assignment_order_applications` a WHERE a.installation_case_id=c.id) AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_assignment_orders` o JOIN `{$p}fm2_order_installers` oi ON oi.assignment_order_id=o.id AND oi.change_action<>'release' WHERE o.installation_case_id=c.id AND o.status='registered')")->queryScalar();if($gap>0)throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');
        $workforce=$this->db->createCommand("SELECT installer_tab_id,fio,employment_status,reconciliation_state,workforce_source_updated_at FROM `{$p}fm2_workforce_catalog` WHERE employment_status='employed' ORDER BY fio,installer_tab_id")->queryAll();
        if($workforce===[])throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');
        $native=$this->db->createCommand("SELECT a.*,c.actual_start_date,($plannedStart) planned_start_date_snapshot,COALESCE(dc.new_deadline,NULLIF(LEFT(m.workdateendadjusted,10),''),LEFT(m.plan_finish_date,10)) planned_finish_date_snapshot,($effectiveReg) registration_number,($effectiveAddress) address,dc.new_deadline,(SELECT MIN(pf.fact_date) FROM `{$p}fm2_pilot_completion_facts` pf WHERE pf.installation_case_id=c.id AND pf.fact_type='pto_act') pto_date FROM `{$p}fm2_assignment_order_applications` a JOIN (SELECT installation_case_id,MAX(application_sequence) seq FROM `{$p}fm2_assignment_order_applications` GROUP BY installation_case_id) x ON x.installation_case_id=a.installation_case_id AND x.seq=a.application_sequence JOIN `{$p}fm2_installation_cases` c ON c.id=a.installation_case_id JOIN `{$l}fm_maintable` m ON m.id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id LEFT JOIN `{$p}fm2_deadline_certificate_roots` dr ON dr.installation_case_id=c.id LEFT JOIN `{$p}fm2_deadline_certificate_revisions` dc ON dc.id=dr.current_revision_id")->queryAll();
        $legacy=$this->db->createCommand("SELECT oi.installer_tab_id,oi.valid_from,oi.valid_to,c.actual_start_date,($plannedStart) planned_start_date_snapshot,COALESCE(dc.new_deadline,NULLIF(LEFT(m.workdateendadjusted,10),''),LEFT(m.plan_finish_date,10)) planned_finish_date_snapshot,c.legacy_installation_object_id object_id,($effectiveReg) registration_number,($effectiveAddress) address,(SELECT MIN(pf.fact_date) FROM `{$p}fm2_pilot_completion_facts` pf WHERE pf.installation_case_id=c.id AND pf.fact_type='pto_act') pto_date FROM `{$p}fm2_order_installers` oi JOIN `{$p}fm2_assignment_orders` o ON o.id=oi.assignment_order_id JOIN (SELECT installation_case_id,MAX(version_no) version_no FROM `{$p}fm2_assignment_orders` WHERE status='registered' GROUP BY installation_case_id) x ON x.installation_case_id=o.installation_case_id AND x.version_no=o.version_no JOIN `{$p}fm2_installation_cases` c ON c.id=o.installation_case_id JOIN `{$l}fm_maintable` m ON m.id=c.legacy_installation_object_id LEFT JOIN `{$p}fm2_object_detail_edits` e ON e.object_id=m.id LEFT JOIN `{$p}fm2_deadline_certificate_roots` dr ON dr.installation_case_id=c.id LEFT JOIN `{$p}fm2_deadline_certificate_revisions` dc ON dc.id=dr.current_revision_id WHERE oi.change_action<>'release' AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_assignment_order_applications` a WHERE a.installation_case_id=c.id)")->queryAll();
        $intervals=[];
        foreach($native as$row){try{$snapshot=$this->nativeSnapshot($row);}catch(\Throwable){throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');}foreach($snapshot['selectedInstallers']as$member){$tab=(int)($member['tabId']??0);if($tab<1)throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');$intervals[$tab][]=$this->forecastInterval($row,$row['actual_start_date']?:$row['planned_start_date_snapshot']);}}
        foreach($legacy as$row){$tab=(int)$row['installer_tab_id'];if($tab<1)throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');$intervals[$tab][]=$this->forecastInterval($row,$row['actual_start_date']?:$row['planned_start_date_snapshot'],$row['valid_to']??null);}
        // Each week contains every employee. Sort the normalized roster once for all six weeks.
        foreach ($workforce as $index => $employee) {
            $workforce[$index]['fio'] = trim((string) ($employee['fio'] ?? ''));
            $workforce[$index]['installer_tab_id'] = (int) ($employee['installer_tab_id'] ?? 0);
        }
        if ($includeMembers) {
            usort($workforce, static fn(array $a, array $b): int =>
                [$a['fio'], $a['installer_tab_id']] <=> [$b['fio'], $b['installer_tab_id']]);
        }
        foreach($workforce as$row){$tab=$row['installer_tab_id'];$fio=$row['fio'];$known=$tab>0&&$fio!==''&&($row['reconciliation_state']??null)==='delivered';foreach($weeks as&$week){$week['denominator']++;$hits=[];if($known)foreach($intervals[$tab]??[]as$interval)if($interval['start']<=$week['end']&&($interval['end']===null||$interval['end']>=$week['start']))$hits[]=$interval;$bucket=!$known?'unknown':($hits===[]?'free':'busy');$week[$bucket]++;$releasing=false;foreach($hits as$ended){if($ended['end']===null||$ended['end']<$week['start']||$ended['end']>$week['end'])continue;$coveredLater=false;if($ended['end']<$week['end'])foreach($hits as$other)if($other!==$ended&&$other['start']<=$week['end']&&($other['end']===null||$other['end']>$ended['end'])){$coveredLater=true;break;}if(!$coveredLater){$releasing=true;break;}}$conflict=false;for($a=0;$a<count($hits)&&!$conflict;$a++)for($b=$a+1;$b<count($hits);$b++){if(max($hits[$a]['start'],$hits[$b]['start'],$week['start'])<=min($hits[$a]['end']??$week['end'],$hits[$b]['end']??$week['end'],$week['end'])){$conflict=true;break;}}if($releasing)$week['releasing']++;if($conflict)$week['conflict']++;if($includeMembers)$week['members'][]=['installerTabId'=>$tab,'fio'=>$fio,'bucket'=>$bucket,'releasing'=>$releasing,'conflict'=>$conflict,'reasons'=>$hits];}unset($week);}
        return['cutoff'=>$cutoff,'weeks'=>$weeks];
    }

    public function forecastDetail(string $weekStart,string $bucket,int $actorId=0):array
    {
        if(!$this->date($weekStart)||!in_array($bucket,['busy','free','unknown','releasing','conflict'],true))throw new \OutOfBoundsException('Forecast detail unavailable.');
        $forecast=$this->forecast($weekStart,$actorId);$week=$forecast['weeks'][0];$members=array_values(array_filter($week['members'],static fn(array$m):bool=>$bucket==='releasing'?$m['releasing']:($bucket==='conflict'?$m['conflict']:$m['bucket']===$bucket)));
        return['weekStart'=>$week['start'],'weekEnd'=>$week['end'],'bucket'=>$bucket,'count'=>count($members),'denominator'=>$week['denominator'],'members'=>$members];
    }

    private function forecastInterval(array$row,mixed$start,mixed$explicitEnd=null):array
    {
        $start=$this->dateOrNull($start);if($start===null)throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');$ends=[];foreach([$explicitEnd,$row['pto_date']??null,$row['planned_finish_date_snapshot']??null]as$value){$date=$this->dateOrNull($value);if($date!==null)$ends[]=$date;}$end=$ends===[]?null:min($ends);
        return['objectId'=>(int)($row['object_id']??$row['legacy_installation_object_id']??0),'registrationNumber'=>(string)($row['registration_number']??$row['regnumber']??''),'address'=>(string)($row['address']??$row['ordadr_address']??''),'startDate'=>$start,'endDate'=>$end,'start'=>$start,'end'=>$end];
    }

    /** Canonical stage-one projection used by both live UI and immutable observations. */
    public function observationProjection(int $actorId=0):array
    {
        $p=$this->processPrefix;
        $gap=(int)$this->db->createCommand("SELECT COUNT(*) FROM `{$p}fm2_installation_cases` c WHERE c.actual_start_date IS NOT NULL AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_pilot_completion_facts` pf WHERE pf.installation_case_id=c.id AND pf.fact_type='pto_act') AND NOT EXISTS(SELECT 1 FROM `{$p}fm2_assignment_order_applications` a WHERE a.installation_case_id=c.id)")->queryScalar();
        if($gap>0)throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');
        foreach($this->db->createCommand("SELECT selected_snapshot_json FROM `{$p}fm2_assignment_order_applications`")->queryColumn()as$json){try{$snapshot=json_decode((string)$json,true,32,JSON_THROW_ON_ERROR);$ids=array_map(static fn(array$i):int=>(int)($i['tabId']??0),$snapshot['selectedInstallers']??[]);}catch(\Throwable){throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');}if($ids===[]||in_array(0,$ids,true)||count($ids)!==count(array_unique($ids)))throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');}
        try{$projection=$this->projection($actorId);}catch(\Throwable){throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');}
        $members=[];$working=$awaiting=$unassigned=0;
        foreach($projection['installers']as$row){
            if(($row['reconciliation_state']??null)!=='delivered')throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');
            $current=(int)$row['currentWorkCount']>0;$next=($row['upcomingAssignments']??[])!==[];
            if($current)$working++;elseif($next)$awaiting++;else$unassigned++;
            $reasons=[];
            foreach($row['currentWorks']as$a)$reasons[]=['objectId'=>(int)$a['object_id'],'registrationNumber'=>(string)$a['registration_number'],'address'=>(string)$a['address'],'documentIdentity'=>null,'type'=>'current','startDate'=>$a['history_start']??null,'finishDate'=>$a['planned_finish']??null];
            foreach($row['upcomingAssignments']as$a)$reasons[]=['objectId'=>(int)$a['object_id'],'registrationNumber'=>(string)$a['registration_number'],'address'=>(string)$a['address'],'documentIdentity'=>$a['document_identity']??null,'type'=>'upcoming','startDate'=>$a['planned_start']??null,'finishDate'=>null];
            usort($reasons,static fn(array$a,array$b):int=>[$a['objectId'],(string)($a['documentIdentity']??'')]<=>[$b['objectId'],(string)($b['documentIdentity']??'')]);
            $members[]=['installerTabId'=>(int)$row['installer_tab_id'],'fio'=>(string)$row['fio'],'employmentStatus'=>(string)$row['employment_status'],'state'=>$current?'working':($next?'awaiting_start':'unassigned'),'without_current'=>!$current,'without_next'=>!$current&&!$next,'reasons'=>$reasons];
        }
        usort($members,static fn(array$a,array$b):int=>[$a['fio'],$a['installerTabId']]<=>[$b['fio'],$b['installerTabId']]);
        if($members===[]||trim((string)$projection['updatedAt'])==='')throw new \RuntimeException('UTILIZATION_SOURCE_UNAVAILABLE');
        return['sourceUpdatedAt'=>(string)$projection['updatedAt'],'sourceCoverage'=>'complete','working'=>$working,'awaiting_start'=>$awaiting,'unassigned'=>$unassigned,'without_current'=>$awaiting+$unassigned,'without_next'=>$unassigned,'denominator'=>count($members),'members'=>$members];
    }

    /** Effective assignments only, not the pending selections shown alongside them in the directory. */
    public function directoryAssignments(array $filters, int $actorId): iterable
    {
        [$with, $base, $predicate, $params] = $this->directoryFilter($filters);
        $ids = $this->db->createCommand(
            "$with SELECT x.installer_tab_id FROM ($base) x WHERE $predicate AND x.assigned_count>0 ORDER BY x.fio,x.installer_tab_id",
            $params
        )->queryColumn();
        foreach (array_chunk($ids, self::PAGE_SIZE) as $tabs) {
            $projection = $this->projection($actorId, $tabs, true);
            foreach ($projection['directory'] as $worker) {
                foreach ($worker['assignments'] as $assignment) {
                    yield $assignment + ['fio'=>$worker['fio'], 'installer_tab_id'=>$worker['installer_tab_id']];
                }
            }
        }
    }

    private function directoryFilter(array $filters): array
    {
        $today=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        [$with,$base,$sourceParams]=$this->directoryStatsSql($today);
        $where=["x.reconciliation_state='delivered'"];$params=$sourceParams;if($filters['status']!==''){$where[]='x.employment_status=:status';$params[':status']=$filters['status'];}if($filters['availability']==='assigned')$where[]='x.assigned_count>0';elseif($filters['availability']==='free')$where[]='x.assigned_count=0';if($filters['current']==='present')$where[]='x.current_count>0';elseif($filters['current']==='absent')$where[]='x.current_count=0';if($filters['upcoming']==='present')$where[]='x.upcoming_count>0';elseif($filters['upcoming']==='absent')$where[]='x.upcoming_count=0';if($filters['q']!==''){$search='LOCATE(LOWER(:q),LOWER(x.fio))>0';$params[':q']=$filters['q'];if($filters['tab']!==''){$search.=' OR LOCATE(:tab,CAST(x.installer_tab_id AS CHAR))>0';$params[':tab']=$filters['tab'];}$where[]="($search)";}$predicate=implode(' AND ',$where);
        return [$with, $base, $predicate, $params];
    }

    private function directoryPage(array$filters,int$actorId):array
    {
        [$with, $base, $predicate, $params] = $this->directoryFilter($filters);
        $summaryRow=$this->db->createCommand("$with SELECT SUM(CASE WHEN $predicate THEN 1 ELSE 0 END) filtered_total,SUM(x.reconciliation_state='delivered') total,SUM(x.reconciliation_state='delivered' AND x.employment_status='employed') working,SUM(x.reconciliation_state='delivered' AND x.assigned_count>0) assigned,MAX(CASE WHEN x.reconciliation_state='delivered' THEN x.workforce_source_updated_at END) updated_at FROM ($base) x",$params)->queryOne();if(!is_array($summaryRow))throw new \RuntimeException('Directory summary unavailable.');$total=(int)$summaryRow['filtered_total'];$offset=($filters['page']-1)*self::PAGE_SIZE;$ids=array_map('intval',$this->db->createCommand("$with SELECT x.installer_tab_id FROM ($base) x WHERE $predicate ORDER BY x.fio,x.installer_tab_id LIMIT ".self::PAGE_SIZE." OFFSET ".$offset,$params)->queryColumn());$summaryTotal=(int)$summaryRow['total'];return[$ids,$total,['total'=>$summaryTotal,'working'=>(int)$summaryRow['working'],'dismissed'=>$summaryTotal-(int)$summaryRow['working'],'assigned'=>(int)$summaryRow['assigned'],'updatedAt'=>$summaryRow['updated_at']]];
    }

    /** @return array{0:string,1:string,2:array<string,string>} */
    private function directoryStatsSql(string $today):array
    {
        $p=$this->processPrefix;$catalog="`{$p}fm2_workforce_catalog`";$cases="`{$p}fm2_installation_cases`";$apps="`{$p}fm2_assignment_order_applications`";$orders="`{$p}fm2_assignment_orders`";$members="`{$p}fm2_order_installers`";$selections="`{$p}fm2_assignment_order_selections`";$selectionMembers="`{$p}fm2_assignment_order_selection_members`";$roots="`{$p}fm2_assignment_order_original_roots`";$pto="`{$p}fm2_pilot_completion_facts`";
        $with="WITH latest_app_sequence AS (SELECT installation_case_id,MAX(application_sequence) application_sequence FROM $apps GROUP BY installation_case_id),latest_app AS (SELECT a.* FROM $apps a JOIN latest_app_sequence la ON la.installation_case_id=a.installation_case_id AND la.application_sequence=a.application_sequence),native_members AS (SELECT DISTINCT w.installer_tab_id,a.installation_case_id FROM latest_app a CROSS JOIN JSON_TABLE(a.selected_snapshot_json,'$.selectedInstallers[*]' COLUMNS(candidate_tab VARCHAR(32) PATH '$.tabId')) jt JOIN $catalog w ON CAST(jt.candidate_tab AS UNSIGNED)=w.installer_tab_id AND JSON_CONTAINS(a.selected_snapshot_json,JSON_OBJECT('tabId',w.installer_tab_id),'$.selectedInstallers')=1),latest_order_version AS (SELECT installation_case_id,MAX(version_no) version_no FROM $orders GROUP BY installation_case_id),legacy_members AS (SELECT DISTINCT oi.installer_tab_id,ao.installation_case_id FROM $orders ao JOIN latest_order_version lo ON lo.installation_case_id=ao.installation_case_id AND lo.version_no=ao.version_no JOIN $members oi ON oi.assignment_order_id=ao.id LEFT JOIN latest_app a ON a.installation_case_id=ao.installation_case_id WHERE a.installation_case_id IS NULL AND ao.status='registered' AND oi.change_action<>'release' AND oi.valid_from<=:directoryToday AND (oi.valid_to IS NULL OR oi.valid_to>=:directoryToday)),case_members AS (SELECT installer_tab_id,installation_case_id FROM native_members UNION SELECT installer_tab_id,installation_case_id FROM legacy_members),pto_cases AS (SELECT DISTINCT installation_case_id FROM $pto WHERE fact_type='pto_act'),member_counts AS (SELECT cm.installer_tab_id,SUM(c.actual_start_date IS NOT NULL AND pf.installation_case_id IS NULL) current_count,SUM(pf.installation_case_id IS NULL) assigned_count FROM case_members cm JOIN $cases c ON c.id=cm.installation_case_id LEFT JOIN pto_cases pf ON pf.installation_case_id=c.id GROUP BY cm.installer_tab_id),latest_selection_revision AS (SELECT installation_case_id,MAX(selection_revision) selection_revision FROM $selections GROUP BY installation_case_id),upcoming_cases AS (SELECT s.installation_case_id,s.assignment_order_id FROM $selections s JOIN latest_selection_revision ls ON ls.installation_case_id=s.installation_case_id AND ls.selection_revision=s.selection_revision JOIN $roots r ON r.installation_case_id=s.installation_case_id AND r.assignment_order_id=s.assignment_order_id AND r.composition_identity=s.composition_identity AND r.composition_sha256=s.composition_sha256 JOIN $cases c ON c.id=s.installation_case_id WHERE c.actual_start_date IS NULL),upcoming_members AS (SELECT nm.installer_tab_id,uc.installation_case_id FROM upcoming_cases uc JOIN native_members nm ON nm.installation_case_id=uc.installation_case_id UNION SELECT sm.installer_tab_id,uc.installation_case_id FROM upcoming_cases uc JOIN $selectionMembers sm ON sm.assignment_order_id=uc.assignment_order_id LEFT JOIN latest_app a ON a.installation_case_id=uc.installation_case_id WHERE a.installation_case_id IS NULL),upcoming_counts AS (SELECT installer_tab_id,COUNT(DISTINCT installation_case_id) upcoming_count FROM upcoming_members GROUP BY installer_tab_id)";
        $base="SELECT w.installer_tab_id,w.fio,w.employment_status,COALESCE(mc.current_count,0) current_count,COALESCE(uc.upcoming_count,0) upcoming_count,COALESCE(mc.assigned_count,0) assigned_count,w.workforce_source_updated_at,w.reconciliation_state FROM $catalog w LEFT JOIN member_counts mc ON mc.installer_tab_id=w.installer_tab_id LEFT JOIN upcoming_counts uc ON uc.installer_tab_id=w.installer_tab_id";
        return[$with,$base,[':directoryToday'=>$today]];
    }

    private function projection(int $actorId=0,?array$onlyTabs=null, bool $includeOrder=false): array
    {
        $onlyTabs=$onlyTabs===null?null:array_values(array_unique(array_filter(array_map('intval',$onlyTabs),static fn(int$id):bool=>$id>0)));
        if($onlyTabs===[])return['summary'=>['total'=>0,'free'=>0,'assigned'=>0,'overloaded'=>0,'unknown'=>0],'installers'=>[],'directory'=>[],'directorySummary'=>['total'=>0,'working'=>0,'dismissed'=>0,'assigned'=>0,'updatedAt'=>null],'sources'=>[],'updatedAt'=>null];
        $catalog = $this->processPrefix . 'fm2_workforce_catalog';
        $applications = $this->processPrefix . 'fm2_assignment_order_applications';
        $orders = $this->processPrefix . 'fm2_assignment_orders';
        $members = $this->processPrefix . 'fm2_order_installers';
        $cases = $this->processPrefix . 'fm2_installation_cases';
        $objects = $this->legacyPrefix . 'fm_maintable';
        $edits=$this->processPrefix.'fm2_object_detail_edits';$effectiveReg=MariaDbEffectiveObjectDetails::sqlValue('regnumber','m.regnumber','e');$effectiveAddress=MariaDbEffectiveObjectDetails::sqlValue('address','m.ordadr_address','e');$plannedStart=MariaDbYiiObjectQueue::plannedStartDateExpression('m.workdatestart');
        $workforceSelect=['installer_tab_id','fio','position','employment_status','dismissal_effective_at','workforce_source','workforce_source_updated_at','reconciliation_state'];if($onlyTabs!==null)$workforceSelect['invalid_current_applications']=new Expression("(SELECT COUNT(*) FROM `$applications` ia JOIN (SELECT installation_case_id,MAX(application_sequence) application_sequence FROM `$applications` GROUP BY installation_case_id) il ON il.installation_case_id=ia.installation_case_id AND il.application_sequence=ia.application_sequence WHERE JSON_VALID(ia.selected_snapshot_json)=0 OR JSON_TYPE(JSON_EXTRACT(ia.selected_snapshot_json,'$'))<>'OBJECT' OR JSON_EXTRACT(ia.selected_snapshot_json,'$.selectedInstallers') IS NULL OR JSON_TYPE(JSON_EXTRACT(ia.selected_snapshot_json,'$.selectedInstallers'))<>'ARRAY' OR JSON_LENGTH(JSON_EXTRACT(ia.selected_snapshot_json,'$.selectedInstallers'))=0 OR EXISTS(SELECT 1 FROM JSON_TABLE(ia.selected_snapshot_json,'$.selectedInstallers[*]' COLUMNS(inst JSON PATH '$')) roster WHERE JSON_TYPE(roster.inst)<>'OBJECT' OR JSON_EXTRACT(roster.inst,'$.tabId') IS NULL OR JSON_TYPE(JSON_EXTRACT(roster.inst,'$.tabId'))<>'INTEGER' OR CAST(JSON_UNQUOTE(JSON_EXTRACT(roster.inst,'$.tabId')) AS UNSIGNED)<1) OR (SELECT COUNT(*) FROM JSON_TABLE(ia.selected_snapshot_json,'$.selectedInstallers[*]' COLUMNS(inst JSON PATH '$')) roster_all)<>(SELECT COUNT(DISTINCT JSON_UNQUOTE(JSON_EXTRACT(roster_distinct.inst,'$.tabId'))) FROM JSON_TABLE(ia.selected_snapshot_json,'$.selectedInstallers[*]' COLUMNS(inst JSON PATH '$')) roster_distinct))");$workforceQuery=(new Query())->select($workforceSelect)->from($catalog)->orderBy(['fio'=>SORT_ASC,'installer_tab_id'=>SORT_ASC]);if($onlyTabs!==null)$workforceQuery->andWhere(['installer_tab_id'=>array_map('intval',$onlyTabs)]);$workforce=$workforceQuery->all($this->db);if($onlyTabs!==null&&$workforce!==[]&&(int)($workforce[0]['invalid_current_applications']??0)>0)throw new \RuntimeException('Utilization projection unavailable.');
        $latestApplications=(new Query())->select(['installation_case_id','application_sequence'=>new Expression('MAX([[application_sequence]])')])->from($applications)->groupBy('installation_case_id');
        $released="EXISTS(SELECT 1 FROM `{$this->processPrefix}fm2_pilot_completion_facts` release_fact WHERE release_fact.installation_case_id=c.id AND release_fact.fact_type='pto_act')";
        $nativeBase=(new Query())
            ->select([
                'a.application_id','a.installation_case_id','a.application_sequence','a.object_id','a.assignment_order_id','a.order_version','a.composition_identity','a.composition_sha256','a.control_engineer_user_id','a.selected_snapshot_json','a.document_date',
                'planned_finish'=>new Expression('NULL'),
                'registration_number'=>new Expression($effectiveReg),
                'address'=>new Expression($effectiveAddress),
                'is_active'=>new Expression("NOT($released)"),
                'is_current'=>new Expression("c.actual_start_date IS NOT NULL AND NOT($released)"),
            ])
            ->from(['a'=>$applications])
            ->innerJoin(['la'=>$latestApplications],'la.installation_case_id=a.installation_case_id AND la.application_sequence=a.application_sequence')
            ->innerJoin(['c'=>$cases],'c.id=a.installation_case_id')
            ->innerJoin(['m'=>$objects],'m.id=a.object_id')
            ->leftJoin(['e'=>$edits],'e.object_id=a.object_id');
        if($onlyTabs!==null){$membership=['or'];foreach($onlyTabs as$tabId)$membership[]=new Expression("JSON_CONTAINS([[a.selected_snapshot_json]],JSON_OBJECT('tabId',:nativeTab{$tabId}),'$.selectedInstallers')=1",[":nativeTab{$tabId}"=>$tabId]);$nativeBase->andWhere($membership);}
        if ($includeOrder) {
            $restored = \FMonitor2\AssignmentOrderOriginal\MariaDbRestoredOrderNumber::expression($this->processPrefix, 'ov');
            $nativeBase->addSelect(['order_number'=>new Expression("COALESCE(os.external_document_number,{$restored})")])
                ->leftJoin(['ov'=>$this->processPrefix.'fm2_assignment_order_original_revisions'], 'ov.revision_id=a.original_revision_id')
                ->leftJoin(['os'=>$this->processPrefix.'fm2_assignment_order_original_starts'], 'os.request_id=ov.request_id AND os.installation_case_id=a.installation_case_id AND os.assignment_order_id=a.assignment_order_id');
        }
        $nativeRows=$nativeBase->all($this->db);
        $nativeApplied=array_values(array_filter($nativeRows,static fn(array $row):bool => (bool)$row['is_active']));
        $native=array_values(array_filter($nativeRows,static fn(array $row):bool => (bool)$row['is_current']));
        $latestOrders = (new Query())->select(['installation_case_id','version_no'=>new Expression('MAX([[version_no]])')])->from($orders)->groupBy('installation_case_id');
        $today=(new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow')))->format('Y-m-d');
        $legacyBase=(new Query())->select([
            'oi.installer_tab_id','object_id'=>'c.legacy_installation_object_id',
            'registration_number'=>new Expression("CONCAT([[ao.registration_number]], ' · ', $effectiveReg)"),
            'address'=>new Expression($effectiveAddress),'start'=>'oi.valid_from','end'=>'oi.valid_to',
            'planned_finish'=>'ao.planned_finish_date_snapshot',
            'is_active'=>new Expression("NOT($released)"),
            'is_current'=>new Expression("c.actual_start_date IS NOT NULL AND NOT($released)"),
        ])->from(['oi'=>$members])->innerJoin(['ao'=>$orders],'ao.id=oi.assignment_order_id')->innerJoin(['lo'=>$latestOrders],'lo.installation_case_id=ao.installation_case_id AND lo.version_no=ao.version_no')->innerJoin(['c'=>$cases],'c.id=ao.installation_case_id')->innerJoin(['m'=>$objects],'m.id=c.legacy_installation_object_id')->leftJoin(['e'=>$edits],'e.object_id=c.legacy_installation_object_id')->where(['ao.status'=>'registered'])->andWhere(['<>','oi.change_action','release'])->andWhere(['<=','oi.valid_from',$today])->andWhere(['or',['oi.valid_to'=>null],['>=','oi.valid_to',$today]])->andWhere(['not exists',(new Query())->from(['x'=>$applications])->where(new Expression('[[x.installation_case_id]]=[[ao.installation_case_id]]'))]);if($onlyTabs!==null)$legacyBase->andWhere(['oi.installer_tab_id'=>$onlyTabs]);
        if ($includeOrder) {
            $legacyBase->addSelect(['order_number'=>'ao.registration_number', 'ao.organization_form', 'object_number'=>new Expression($effectiveReg)]);
        }
        $legacyRows=$legacyBase->all($this->db);
        $legacyApplied=array_values(array_filter($legacyRows,static fn(array $row):bool => (bool)$row['is_active']));
        $legacy=array_values(array_filter($legacyRows,static fn(array $row):bool => (bool)$row['is_current']));

        $current = [];
        $selections=$this->processPrefix.'fm2_assignment_order_selections';$selectionMembers=$this->processPrefix.'fm2_assignment_order_selection_members';$roots=$this->processPrefix.'fm2_assignment_order_original_roots';
        $latestSelections=(new Query())->select(['installation_case_id','selection_revision'=>new Expression('MAX([[selection_revision]])')])->from($selections)->groupBy('installation_case_id');
        $upcomingSql="SELECT sm.installer_tab_id,a.selected_snapshot_json,c.legacy_installation_object_id object_id,CASE WHEN JSON_CONTAINS_PATH(e.values_json,'one','$.regnumber') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.regnumber')),'null') ELSE m.regnumber END registration_number,CASE WHEN JSON_CONTAINS_PATH(e.values_json,'one','$.address') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.address')),'null') ELSE m.ordadr_address END address,($plannedStart) planned_start,(a.application_id IS NOT NULL) is_applied FROM `$selections` s JOIN (SELECT installation_case_id,MAX(selection_revision) selection_revision FROM `$selections` GROUP BY installation_case_id) ls ON ls.installation_case_id=s.installation_case_id AND ls.selection_revision=s.selection_revision JOIN `$selectionMembers` sm ON sm.assignment_order_id=s.assignment_order_id JOIN `$roots` r ON r.installation_case_id=s.installation_case_id AND r.assignment_order_id=s.assignment_order_id AND r.composition_identity=s.composition_identity AND r.composition_sha256=s.composition_sha256 JOIN `$cases` c ON c.id=s.installation_case_id LEFT JOIN `$applications` a ON a.installation_case_id=c.id AND a.application_sequence=(SELECT MAX(ax.application_sequence) FROM `$applications` ax WHERE ax.installation_case_id=c.id) JOIN `$objects` m ON m.id=c.legacy_installation_object_id LEFT JOIN `$edits` e ON e.object_id=c.legacy_installation_object_id WHERE c.actual_start_date IS NULL";$upcomingParams=[];if($onlyTabs!==null){$clauses=[];foreach($onlyTabs as$index=>$tabId){$memberKey=":upcomingMember{$index}";$snapshotKey=":upcomingSnapshot{$index}";$upcomingParams[$memberKey]=$tabId;$upcomingParams[$snapshotKey]=$tabId;$clauses[]="sm.installer_tab_id=$memberKey";$clauses[]="JSON_CONTAINS(a.selected_snapshot_json,JSON_OBJECT('tabId',$snapshotKey),'$.selectedInstallers')=1";}$upcomingSql.=' AND ('.implode(' OR ',$clauses).')';}$upcomingRows=$this->db->createCommand($upcomingSql,$upcomingParams)->queryAll();
        foreach ($native as $row) {
            $snapshot = $this->nativeSnapshot($row);
            $ids = array_map(static fn(array $installer): int => (int) $installer['tabId'], $snapshot['selectedInstallers']);
            foreach($ids as$tabId)$current[$tabId][]=$this->assignment($row)+['source'=>'native','history_start'=>(string)$row['document_date']];
        }
        foreach ($legacy as $row) {
            $this->validateAssignment($row);
            $tabId = (int) $row['installer_tab_id'];
            $assignment = ['object_id'=>(int)$row['object_id'],'registration_number'=>(string)$row['registration_number'],'address'=>(string)$row['address'],'planned_finish'=>$this->dateOrNull($row['planned_finish'] ?? null),'source'=>'legacy','history_start'=>(string)$row['start']];
            $current[$tabId][] = $assignment;
        }
        $applied = [];
        foreach ($nativeApplied as $row) {
            $snapshot = $this->nativeSnapshot($row);
            $item = $this->assignment($row) + ['source'=>'native', 'history_start'=>(string)$row['document_date']];
            if ($includeOrder) {
                $item['order_number'] = $row['order_number'];
                $item['organization_form'] = count($snapshot['selectedInstallers']) === 1 ? 'individual' : 'brigade';
            }
            foreach ($snapshot['selectedInstallers'] as $installer) {
                $applied[(int)$installer['tabId']][] = $item;
            }
        }
        foreach ($legacyApplied as $row) {
            $this->validateAssignment($row);
            $item = $this->assignment($row) + ['source'=>'legacy', 'history_start'=>(string)$row['start']];
            if ($includeOrder) {
                $item['registration_number'] = $row['object_number'];
                $item['order_number'] = $row['order_number'];
                $item['organization_form'] = $row['organization_form'];
            }
            $applied[(int)$row['installer_tab_id']][] = $item;
        }
        foreach($applied as&$items)usort($items,static fn(array$a,array$b):int=>[$a['object_id'],$a['history_start']]<=>[$b['object_id'],$b['history_start']]);unset($items);
        $documents=[];$objectIds=array_values(array_unique(array_map(static fn(array$row):int=>(int)$row['object_id'],$upcomingRows)));if($objectIds!==[]){$ranked=(new Query())->select(['object_id'=>'c.legacy_installation_object_id','r.current_revision_id','r.created_at_utc'])->from(['r'=>$roots])->innerJoin(['c'=>$cases],'c.id=r.installation_case_id')->where(['c.legacy_installation_object_id'=>$objectIds])->orderBy(['c.legacy_installation_object_id'=>SORT_ASC,'r.created_at_utc'=>SORT_DESC])->all($this->db);foreach($ranked as$row){$object=(int)$row['object_id'];if(!array_key_exists($object,$documents))$documents[$object]=$row['current_revision_id'];}}
        $upcoming=[];$appliedCases=[];$addUpcoming=function(int$tabId,array$row)use(&$upcoming,$documents):void{if($tabId<1)throw new \RuntimeException('Utilization projection unavailable.');$object=(int)$row['object_id'];$upcoming[$tabId][]=['object_id'=>$object,'registration_number'=>(string)$row['registration_number'],'registrationNumber'=>(string)$row['registration_number'],'address'=>(string)$row['address'],'planned_start'=>$this->dateOrNull($row['planned_start']??null),'plannedStartDate'=>$this->dateOrNull($row['planned_start']??null),'is_applied'=>(bool)$row['is_applied'],'document_identity'=>$documents[$object]??null];};
        foreach($upcomingRows as$row){if($row['selected_snapshot_json']!==null){$object=(int)$row['object_id'];if(isset($appliedCases[$object]))continue;$appliedCases[$object]=true;$snapshot=json_decode((string)$row['selected_snapshot_json'],true,512,JSON_THROW_ON_ERROR);if(!is_array($snapshot)||array_keys($snapshot)!==['selectedInstallers','selectedEngineer']||!is_array($snapshot['selectedInstallers']))throw new \RuntimeException('Utilization projection unavailable.');$seen=[];foreach($snapshot['selectedInstallers']as$installer){$tab=(int)($installer['tabId']??0);if(isset($seen[$tab]))throw new \RuntimeException('Utilization projection unavailable.');$seen[$tab]=true;$addUpcoming($tab,$row);}}else $addUpcoming((int)$row['installer_tab_id'],$row);}

        $summary = ['total'=>0,'free'=>0,'assigned'=>0,'overloaded'=>0,'unknown'=>0];
        $installers = [];$directory=[];$directorySummary=['total'=>0,'working'=>0,'dismissed'=>0,'assigned'=>0,'updatedAt'=>null];
        $latestUpdate = null;$sources=[];
        foreach ($workforce as $row) {
            $this->validateWorkforce($row);
            $tabId = (int) $row['installer_tab_id'];
            $assignments = $current[$tabId] ?? [];
            $load = $row['reconciliation_state'] !== 'delivered' ? 'unknown' : (count($assignments) === 0 ? 'free' : (count($assignments) === 1 ? 'assigned' : 'overloaded'));
            $release = 'now';
            if ($assignments !== []) {
                $finishes = array_column($assignments, 'planned_finish');
                $release = in_array(null, $finishes, true) ? null : max($finishes);
            }
            $enriched=$row+['installer_tab_id'=>$tabId,'load'=>$load,'assignments'=>$applied[$tabId]??[],'currentWorks'=>$assignments,'currentWorkCount'=>count($assignments),'upcomingAssignments'=>$upcoming[$tabId]??[],'planned_release'=>$release];$directory[]=$enriched;
            if($row['reconciliation_state']==='delivered'){$directorySummary['total']++;$directorySummary[$row['employment_status']==='employed'?'working':'dismissed']++;if(($applied[$tabId]??[])!==[])$directorySummary['assigned']++;$directorySummary['updatedAt']=$directorySummary['updatedAt']===null||$row['workforce_source_updated_at']>$directorySummary['updatedAt']?$row['workforce_source_updated_at']:$directorySummary['updatedAt'];}
            if($row['employment_status']!=='employed')continue;
            $summary['total']++; $summary[$load]++;
            $sources[(string)$row['workforce_source']]=true;
            $latestUpdate = $latestUpdate === null || $row['workforce_source_updated_at'] > $latestUpdate ? $row['workforce_source_updated_at'] : $latestUpdate;
            $installers[] = $enriched;
        }
        return ['summary'=>$summary,'installers'=>$installers,'directory'=>$directory,'directorySummary'=>$directorySummary,'sources'=>array_keys($sources),'updatedAt'=>$latestUpdate];
    }

    private function historyPage(int $tabId,int $page,int$actorId=0):array
    {
        $p=$this->processPrefix;$l=$this->legacyPrefix;$applications=$p.'fm2_assignment_order_applications';$orders=$p.'fm2_assignment_orders';$members=$p.'fm2_order_installers';$cases=$p.'fm2_installation_cases';$objects=$l.'fm_maintable';$edits=$p.'fm2_object_detail_edits';
        $historyReg="CASE WHEN JSON_CONTAINS_PATH(e.values_json,'one','$.regnumber') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.regnumber')),'null') ELSE m.regnumber END";$historyAddress="CASE WHEN JSON_CONTAINS_PATH(e.values_json,'one','$.address') THEN NULLIF(JSON_UNQUOTE(JSON_EXTRACT(e.values_json,'$.address')),'null') ELSE m.ordadr_address END";
        $candidate=$this->db->quoteValue(json_encode(['tabId'=>$tabId],JSON_THROW_ON_ERROR));$today=$this->db->quoteValue((new \DateTimeImmutable('now',new \DateTimeZone('Europe/Moscow')))->format('Y-m-d'));
        $contains="JSON_CONTAINS(a.selected_snapshot_json,$candidate,'$.selectedInstallers')=1";
        $previous="SELECT MAX(p.application_sequence) FROM `$applications` p WHERE p.installation_case_id=a.installation_case_id AND p.application_sequence<a.application_sequence";
        $replacementEnd="(SELECT n.document_date FROM `$applications` n WHERE n.installation_case_id=a.installation_case_id AND n.application_sequence>a.application_sequence AND JSON_CONTAINS(n.selected_snapshot_json,$candidate,'$.selectedInstallers')=0 ORDER BY n.application_sequence ASC LIMIT 1)";$ptoEnd="(SELECT MIN(pf.fact_date) FROM `{$p}fm2_pilot_completion_facts` pf WHERE pf.installation_case_id=a.installation_case_id AND pf.fact_type='pto_act' AND pf.fact_date>=a.document_date)";$end="COALESCE(LEAST($replacementEnd,$ptoEnd),$replacementEnd,$ptoEnd)";
        $legacyPtoEnd="(SELECT MIN(lpf.fact_date) FROM `{$p}fm2_pilot_completion_facts` lpf WHERE lpf.installation_case_id=c.id AND lpf.fact_type='pto_act' AND lpf.fact_date>=oi.valid_from)";$legacyEnd="COALESCE(LEAST(oi.valid_to,$legacyPtoEnd),oi.valid_to,$legacyPtoEnd)";
        $native="SELECT a.application_sequence,a.installation_case_id,a.object_id,a.document_date start,$end end,CONVERT(($historyReg) USING utf8mb4) COLLATE utf8mb4_unicode_ci registration_number,CONVERT(($historyAddress) USING utf8mb4) COLLATE utf8mb4_unicode_ci address,o.planned_finish_date_snapshot planned_finish FROM `$applications` a JOIN `$orders` o ON o.id=a.assignment_order_id JOIN `$cases` hc ON hc.id=a.installation_case_id JOIN `$objects` m ON m.id=a.object_id LEFT JOIN `$edits` e ON e.object_id=a.object_id WHERE $contains AND NOT EXISTS(SELECT 1 FROM `$applications` pp WHERE pp.installation_case_id=a.installation_case_id AND pp.application_sequence=($previous) AND JSON_CONTAINS(pp.selected_snapshot_json,$candidate,'$.selectedInstallers')=1)";
        $legacy="SELECT 0 application_sequence,c.id installation_case_id,c.legacy_installation_object_id object_id,oi.valid_from start,$legacyEnd end,CONVERT(CONCAT(ao.registration_number,' · ',($historyReg)) USING utf8mb4) COLLATE utf8mb4_unicode_ci registration_number,CONVERT(($historyAddress) USING utf8mb4) COLLATE utf8mb4_unicode_ci address,ao.planned_finish_date_snapshot planned_finish FROM `$members` oi JOIN `$orders` ao ON ao.id=oi.assignment_order_id JOIN `$cases` c ON c.id=ao.installation_case_id JOIN `$objects` m ON m.id=c.legacy_installation_object_id LEFT JOIN `$edits` e ON e.object_id=c.legacy_installation_object_id WHERE oi.installer_tab_id=".(int)$tabId." AND ao.status='registered' AND oi.change_action<>'release' AND oi.valid_from<=$today AND ao.version_no=(SELECT MAX(lo.version_no) FROM `$orders` lo WHERE lo.installation_case_id=ao.installation_case_id) AND NOT EXISTS(SELECT 1 FROM `$applications` x WHERE x.installation_case_id=ao.installation_case_id)";
        if ($page < 1 || $page > intdiv(PHP_INT_MAX, self::PAGE_SIZE)) {
            throw new \OutOfRangeException('History page unavailable.');
        }
        $offset = ($page - 1) * self::PAGE_SIZE;
        $rows = $this->db->createCommand("SELECT combined_history.*, COUNT(*) OVER () AS period_total
            FROM ($native UNION ALL $legacy) combined_history
            ORDER BY start DESC, object_id DESC, application_sequence DESC
            LIMIT ".self::PAGE_SIZE." OFFSET $offset")->queryAll();
        $total = (int)($rows[0]['period_total'] ?? 0);
        $periods=[];foreach($rows as$row){$this->validateAssignment($row);$periods[]=$this->assignment($row)+['start'=>(string)$row['start'],'end'=>$this->dateOrNull($row['end']??null),'sequence'=>(int)$row['application_sequence'],'case_id'=>(int)$row['installation_case_id']];}return[$periods,$total];
    }

    private function nativeSnapshot(array $row): array
    {
        try {$snapshot = json_decode((string) ($row['selected_snapshot_json'] ?? ''), true, 512, JSON_THROW_ON_ERROR);}
        catch (\Throwable) {throw new \RuntimeException('Utilization projection unavailable.');}
        if ((int)($row['application_sequence']??0)<1||!is_array($snapshot)||array_keys($snapshot)!==['selectedInstallers','selectedEngineer']) throw new \RuntimeException('Utilization projection unavailable.');
        try {YiiObjectCardApplicationIntegrity::validateComposition($row, $snapshot);} catch (\Throwable) {throw new \RuntimeException('Utilization projection unavailable.');}
        $this->validateAssignment($row);
        return $snapshot;
    }

    private function assignment(array $row): array {return ['object_id'=>(int)$row['object_id'],'registration_number'=>(string)$row['registration_number'],'address'=>(string)$row['address'],'planned_finish'=>$this->dateOrNull($row['planned_finish']??null)];}
    private function validateWorkforce(array $row): void {if ((int)($row['installer_tab_id']??0)<1 || trim((string)($row['fio']??''))==='' || trim((string)($row['position']??''))==='' || trim((string)($row['workforce_source']??''))==='' || !in_array($row['employment_status']??null,['employed','dismissed'],true) || (($row['dismissal_effective_at']??null)!==null&&!$this->date((string)$row['dismissal_effective_at'])) || !in_array($row['reconciliation_state']??null,['delivered','missing_from_delivery'],true) || !$this->timestamp((string)($row['workforce_source_updated_at']??''))) throw new \RuntimeException('Utilization workforce unavailable.');}
    private function validateAssignment(array $row): void {if ((int)($row['object_id']??0)<1 || trim((string)($row['registration_number']??''))==='' || trim((string)($row['address']??''))==='' || !$this->date((string)($row['document_date']??$row['start']??''))) throw new \RuntimeException('Utilization assignment unavailable.');}
    private function dateOrNull(mixed $value): ?string {if ($value===null || $value==='') return null; if (!$this->date((string)$value)) throw new \RuntimeException('Utilization date unavailable.'); return (string)$value;}
    private function date(string $value): bool {$date=\DateTimeImmutable::createFromFormat('!Y-m-d',$value,new \DateTimeZone('Europe/Moscow'));return $date!==false&&$date->format('Y-m-d')===$value;}
    private function timestamp(string $value): bool {try {new \DateTimeImmutable($value); return $value!=='';} catch (\Throwable) {return false;}}
}
