<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Publication builds the read model once; web reads never invoke the matcher. */
final class MariaDbFactoryNumberProjection
{
    public static function create(MariaDbFactoryNumberReconciliationStore $store):self{return new self($store);}
    public function __construct(private MariaDbFactoryNumberReconciliationStore $store) {}
    public function publish(string $scope,string $run,array $input,array $preview,string $now):void
    {
        $s=$this->store;
        $houses=array_column($input['targets']['houses'],null,'id');
        $objects=array_column($input['targets']['objects'],null,'objectId');
        $sources=array_column($input['source']['rows'],null,'surveyId');
        $addresses=array_column($preview['sourceRows'],null,'surveyId');
        $reservations=[];foreach($s->rows('SELECT object_id,factory_number FROM '.$s->table('fm2_factory_number_link_reservations').' WHERE scope_key=?',[$scope])as$reservation)$reservations[(string)$reservation['object_id']]=$reservation['factory_number'];
        $history=[];$current=[];
        foreach($s->histories($scope) as$list)foreach($list as$event)foreach(array_unique(array_merge(isset($event['surveyId'])?[$event['surveyId']]:[],$event['affectedSurveyIds']??[]))as$id)$history[$id][]=$event;
        foreach($s->currentEvents($scope)as$event)foreach(array_unique(array_merge(isset($event['surveyId'])?[$event['surveyId']]:[],$event['affectedSurveyIds']??[]))as$id)$current[$id]=$event;
        $coverage=['total'=>count($preview['objects']),'found'=>0,'missing'=>0];$excluded=0;
        $insert=$s->db->prepare('INSERT INTO '.$s->table('fm2_factory_projection_rows').'(run_id,view_kind,row_key,sort_priority,sort_id,status,display_status,reason,program,start_year,has_address,number_missing,search_text,row_json) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $issues = FactoryNumberExistingIssues::collect($objects, $preview['objects'], $sources, $addresses);
        $counts = [];
        foreach($preview['objects']as$row){
            $fm=$objects[$row['objectId']]??[];$row['fm']=$fm;$row['program']=$fm['program']??'';$row['house']=$houses[$fm['houseId']??'']??null;
            foreach(['candidates','otherEntranceCandidates']as$key)foreach($row[$key]??[]as$i=>$candidate){$sid=$candidate['surveyId'];$row[$key][$i]=array_replace($candidate,['rawAddress'=>$sources[$sid]['rawAddress']??null,'entrance'=>$addresses[$sid]['entrance']??null,'entranceKind'=>$addresses[$sid]['entranceKind']??null,'addressStatus'=>$addresses[$sid]['addressStatus']??null]);}
            $found=($row['candidates']??[])!==[];$coverage[$found?'found':'missing']++;
            $assigned=isset($reservations[(string)$row['objectId']])&&!FactoryNumberTargetValue::isMissing($fm['factoryNumber']??null)&&hash_equals((string)$reservations[(string)$row['objectId']],(string)$fm['factoryNumber']);
            $row['displayStatus']=$assigned?'assigned':self::displayStatus($row);$row['reason']=$row['reasonCode']??$row['status'];
            $priority=match($row['displayStatus']){'review'=>0,'insufficient'=>1,'not_found'=>2,'ready'=>3,default=>4};
            $date=(string)($fm['plannedStartDate']??'');$year=preg_match('/^[1-9][0-9]{3}-/D',$date)?substr($date,0,4):'undated';
            // Include source ids for direct diagnostic links; never index secrets or arbitrary payloads.
            $search=[$fm['readableAddress']??$fm['address']??'',$fm['entrance']??'',$fm['registrationNumber']??'',$fm['factoryNumber']??''];
            if (isset($issues[$row['objectId']])) {
                $issue = $issues[$row['objectId']];
                $kind = $issue['kind'];
                $counts[$kind] = ($counts[$kind] ?? 0) + 1;
                $issueSearch = self::search(implode(' ', [...$search, $issue['sourceAddress'] ?? '']));
                $insert->execute([$run, 'issues', (string)$row['objectId'], FactoryNumberExistingIssues::PRIORITY[$kind],
                    (int)$row['objectId'], $kind, 'review', $issue['check'], (string)$row['program'], $year,
                    (int)$found, 0, $issueSearch, $s::json($issue)]);
            }
            foreach($row['candidates']??[]as$c)$search=array_merge($search,[$c['rawAddress']??'',$c['factoryNumber']??'',$c['surveyId']??'']);
            $insert->execute([$run,'objects',(string)$row['objectId'],$priority,(int)$row['objectId'],$row['status'],$row['displayStatus'],$row['reason'],(string)$row['program'],$year,(int)$found,(int)FactoryNumberTargetValue::isMissing($fm['factoryNumber']??null),self::search(implode(' ',$search)),$s::json($row)]);
        }
        $entrances = [];
        foreach($preview['sourceRows']as$row){
            if(($row['scopeStatus']??'unknown')==='outside_moscow'){$excluded++;continue;}
            $id=(string)$row['surveyId'];$row=array_replace($sources[$id]??[],$row);$row['correction']=$current[$id]??null;$row['history']=$history[$id]??[];$row['correctedHouse']=$houses[$row['correction']['houseId']??'']??null;
            if (isset($row['houseId'], $row['entranceKey'])) {
                $entrances[$row['houseId']][] = [
                    'entranceKey' => $row['entranceKey'],
                    'rawAddress' => $row['rawAddress'] ?? null,
                    'factoryNumber' => $row['factoryNumber'] ?? null,
                ];
            }
            $insert->execute([$run,'source',$id,0,0,$row['addressStatus'],$row['addressStatus'],$row['addressStatus'],'','undated',(int)isset($row['houseId']),0,self::search(implode(' ',[$id,$row['rawAddress']??'',$row['factoryNumber']??'',$row['entrance']??''])),$s::json($row)]);
        }
        // One diagnostic list per house, never a copy per lift. Not a public view_kind.
        foreach ($entrances as $houseId => $list) {
            $insert->execute([$run, 'entrance', $houseId, 0, 0, '', '', '', '', '', 0, 0, '', $s::json($list)]);
        }
        $insert=$s->db->prepare('INSERT INTO '.$s->table('fm2_factory_projection_houses').'(run_id,house_id,search_text,house_json) VALUES(?,?,?,?)');
        foreach($houses as$h)$insert->execute([$run,$h['id'],self::search($s::json($h)),$s::json($h)]);
        $metadata=['issueCounts'=>$counts,'observedAt'=>$input['source']['observedAt']??null,'publishedAt'=>$now,'sourceStatus'=>$preview['sourceStatus'],'label'=>$input['source']['scopeVersion']??'ФКР Москвы','programs'=>array_values(array_unique(array_map(static fn($o)=>(string)($o['program']??''),$objects))),'addressCoverage'=>$coverage,'excludedSourceCount'=>$excluded+(int)($input['source']['scopeStatistics']['outsideMoscow']??0),'unresolvedSourceCount'=>count($preview['unresolvedCandidates']??[])];
        $s->db->prepare('INSERT INTO '.$s->table('fm2_factory_projection_meta').'(run_id,metadata_json) VALUES(?,?)')->execute([$run,$s::json($metadata)]);
    }
    public function read(string $scope,array $filters):array
    {
        $allowed=['view','q','status','program','page','pageSize','startYear','reason','number'];
        foreach($filters as$k=>$v)if(!in_array($k,$allowed,true)||!is_scalar($v))return['status'=>'invalid'];
        $page=$filters['page']??1;$size=$filters['pageSize']??25;$view=$filters['view']??'objects';
        if(!is_int($page)||$page<1||$page>1000000||!is_int($size)||$size<1||$size>100||!in_array($view,['objects','source','issues'],true)||mb_strlen((string)($filters['q']??''))>200)return['status'=>'invalid'];
        $head=$this->store->head($scope);if(!$head||!is_string($head['run_id']))return['status'=>'not_found'];
        $run=$head['run_id'];$meta=$this->metadata($run);if($meta===null)return['status'=>'projection_pending','rows'=>[]];
        $where=['run_id=?','view_kind=?'];$args=[$run,$view];$status=(string)($filters['status']??'');
        if ($view === 'issues' && $status !== '' && !isset(FactoryNumberExistingIssues::PRIORITY[$status])) return ['status'=>'invalid'];
        if($view==='objects'&&in_array($status,['with_address','without_address'],true)){$where[]='has_address=?';$args[]=(int)($status==='with_address');}
        elseif($status!==''){$where[]=in_array($status,['review','insufficient','not_found','ready','filled','assigned'],true)?'display_status=?':'status=?';$args[]=$status;}
        if(($filters['program']??'')!==''){
            if($view!=='source'){$where[]='program=?';$args[]=(string)$filters['program'];}
            elseif(!in_array((string)$filters['program'],$meta['programs'],true))$where[]='1=0';
        }
        foreach(['startYear'=>'start_year','reason'=>'reason']as$key=>$column)if(($filters[$key]??'')!==''){$where[]=$column.'=?';$args[]=(string)$filters[$key];}
        if(($filters['number']??'')!==''){if(!in_array($filters['number'],['empty','filled'],true))return['status'=>'invalid'];$where[]='number_missing=?';$args[]=(int)($filters['number']==='empty');}
        foreach(preg_split('/\s+/u',self::search((string)($filters['q']??'')),-1,PREG_SPLIT_NO_EMPTY)as$term){$where[]="search_text LIKE ? ESCAPE '!'";$args[]='%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
        $from=$this->store->table('fm2_factory_projection_rows').' WHERE '.implode(' AND ',$where);
        $total=(int)$this->store->rows('SELECT COUNT(*) n FROM '.$from,$args)[0]['n'];$page=min($page,max(1,(int)ceil($total/$size)));$offset=($page-1)*$size;
        $rows=array_map(static fn($r)=>json_decode($r['row_json'],true,512,JSON_THROW_ON_ERROR),$this->store->rows('SELECT row_json FROM '.$from.' ORDER BY sort_priority,sort_id,row_key LIMIT '.$size.' OFFSET '.$offset,$args));
        if ($view === 'objects') {
            $rows = array_map(self::currentObjectRow(...), $rows);
            $this->addNeighbouringEntrances($run, $rows);
        }
        $rematch=$this->store->rows('SELECT requested_revision,completed_revision FROM '.$this->store->table('fm2_factory_match_rematch').' WHERE scope_key=?',[$scope]);$pending=$rematch!==[]&&(int)$rematch[0]['requested_revision']>(int)$rematch[0]['completed_revision'];
        $attempt=json_decode($head['attempt_json'],true,64,JSON_THROW_ON_ERROR);$daily=$this->store->rows('SELECT source_observed_at,last_attempt_at_utc,last_success_at_utc,last_status,failure_code FROM '.$this->store->table('fm2_factory_daily_state').' WHERE scope_key=?',[$scope])[0]??null;
        $dailyState=$daily===null?['status'=>'not_started','lastAttemptAt'=>null,'lastSuccessAt'=>null,'sourceObservedAt'=>null,'failureCode'=>null]:['status'=>$daily['last_status'],'lastAttemptAt'=>self::instant($daily['last_attempt_at_utc']),'lastSuccessAt'=>self::instant($daily['last_success_at_utc']),'sourceObservedAt'=>self::instant($daily['source_observed_at']),'failureCode'=>$daily['failure_code']];
        $dailyState['running']=$this->store->rows("SELECT job_id FROM ".$this->store->table('fm2_jobs')." WHERE job_type='erp.factory-number.reconcile' AND status='leased' AND JSON_UNQUOTE(JSON_EXTRACT(payload_json,'$.scopeKey'))=? AND lease_expires_at_utc>? LIMIT 1",[$scope,(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z')])!==[];
        return array_merge($meta,['status'=>'ok','revision'=>(int)$head['revision'],'runId'=>$run,'publicationStatus'=>$pending?'pending_rematch':'current','attempt'=>$attempt,'dailyState'=>$dailyState,'nextRunLabel'=>'ежедневно в 02:00 по Москве','rows'=>$rows,'total'=>$total,'page'=>$page,'pageSize'=>$size]);
    }
    private function addNeighbouringEntrances(string $run, array &$rows): void
    {
        $houses = [];
        foreach ($rows as $row) {
            if (($row['otherEntranceCount'] ?? 0) > 0 && isset($row['fm']['houseId'], $row['entranceKey'])) {
                $houses[$row['fm']['houseId']] = [];
            }
        }
        if (!$houses) return; // Also preserves older publications with inline candidates.
        $keys = implode(',', array_fill(0, count($houses), '?'));
        $sql = 'SELECT row_key,row_json FROM '.$this->store->table('fm2_factory_projection_rows')
            ." WHERE run_id=? AND view_kind='entrance' AND row_key IN ($keys)";
        foreach ($this->store->rows($sql, [$run, ...array_keys($houses)]) as $saved) {
            $houses[$saved['row_key']] = json_decode($saved['row_json'], true, 64, JSON_THROW_ON_ERROR);
        }
        foreach ($rows as &$row) {
            if (($row['otherEntranceCount'] ?? 0) < 1 || !isset($row['entranceKey'])) continue;
            foreach ($houses[$row['fm']['houseId']] ?? [] as $candidate) {
                if ($candidate['entranceKey'] !== $row['entranceKey']) {
                    $row['otherEntranceCandidates'][] = $candidate;
                }
            }
        }
    }

    public function houses(string$scope,string$q):array
    {
        if(mb_strlen($q)>300)return['status'=>'invalid'];$head=$this->store->head($scope);if(!$head||!is_string($head['run_id']))return['status'=>'not_found'];
        $where='run_id=?';$args=[$head['run_id']];foreach(preg_split('/\s+/u',self::search($q),-1,PREG_SPLIT_NO_EMPTY)as$t){$where.=" AND search_text LIKE ? ESCAPE '!'";$args[]='%'.strtr($t,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';}
        $rows=$this->store->rows('SELECT house_json FROM '.$this->store->table('fm2_factory_projection_houses').' WHERE '.$where.' ORDER BY house_id LIMIT 50',$args);
        return['status'=>'ok','houses'=>array_map(static fn($r)=>json_decode($r['house_json'],true,64,JSON_THROW_ON_ERROR),$rows)];
    }
    /** Trusted Jobs read: complete bounded current object set for assignment and notifications. */
    public function dailyWork(string$scope):array
    {
        $head=$this->store->head($scope);if(!$head||!is_string($head['run_id']))return['status'=>'not_found','rows'=>[]];$run=$head['run_id'];
        $raw=$this->store->rows("SELECT row_json FROM ".$this->store->table('fm2_factory_projection_rows')." WHERE run_id=? AND view_kind='objects' ORDER BY sort_id LIMIT 100001",[$run]);
        if(count($raw)>100000)throw new \LengthException('FACTORY_NUMBER_DAILY_WORK_TOO_LARGE');
        return['status'=>'ok','revision'=>(int)$head['revision'],'runId'=>$run,'rows'=>array_map(static fn($r)=>self::currentObjectRow(json_decode($r['row_json'],true,512,JSON_THROW_ON_ERROR)),$raw)];
    }

    /** Older saved projections can still contain proposals until the next rematch. */
    private static function currentObjectRow(array $row): array
    {
        if (ObjectDetailsFieldRegistry::validStops($row['fm']['stopsCount'] ?? null)) return $row;
        $result = FactoryNumberTargetValue::stopsRequired($row['fm']);
        $result['reason'] = $result['status'];
        $result['displayStatus'] = ($row['displayStatus'] ?? null) === 'assigned' ? 'assigned' : self::displayStatus($result);
        return $result + array_intersect_key($row, array_flip(['fm', 'house', 'program']));
    }
    private function metadata(string$run):?array{$r=$this->store->rows('SELECT metadata_json FROM '.$this->store->table('fm2_factory_projection_meta').' WHERE run_id=?',[$run]);return$r===[]?null:json_decode($r[0]['metadata_json'],true,64,JSON_THROW_ON_ERROR);}
    private static function search(string$v):string{return str_replace('ё','е',mb_strtolower(trim($v)));}
    private static function instant(mixed$v):?string{return is_string($v)&&preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}(?:\.\d{1,6})?$/D',$v)===1?str_replace(' ','T',$v).'Z':null;}
    private static function displayStatus(array$row):string
    {
        if(!($row['numberMissing']??true))return'filled';
        if($row['status']==='stops_required')return'insufficient';
        if(($row['candidates']??[])===[])return'not_found';
        return match($row['status']){'qualified_unique'=>'ready','source_not_ready','dictionary_unknown','parameter_unknown','order_not_qualified','waiting_order'=>'insufficient',default=>'review'};
    }
}
