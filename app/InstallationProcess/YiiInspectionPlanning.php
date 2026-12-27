<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

final readonly class YiiInspectionPlanning
{
    public function __construct(private MariaDbYiiInspectionPlanning$store,private \Closure$clock){}
    public function scheduleInspection(int$actorId,int$objectId,string$date):array
    {
        $current=$this->currentPlan($actorId,$objectId);
        if($current===null){$request=$this->uuidFrom(hash('sha256',implode('|',['legacy-create',$actorId,$objectId,$date])));return$this->legacyResult($this->createInspectionPlan($actorId,$objectId,0,$date,$request));}
        if($current['inspectionDate']===$date)return['status'=>'scheduled','scheduleId'=>$current['scheduleId']];
        $request=$this->uuidFrom(hash('sha256',implode('|',['legacy-reschedule',$actorId,$objectId,$date])));$result=$this->rescheduleInspectionPlan($actorId,$objectId,$current['scheduleId'],$current['version'],$date,$request);
        if($result['status']==='stale_plan'){$latest=$this->currentPlan($actorId,$objectId);if($latest!==null&&$latest['inspectionDate']===$date)return['status'=>'scheduled','scheduleId'=>$latest['scheduleId']];if($latest!==null)$result=$this->rescheduleInspectionPlan($actorId,$objectId,$latest['scheduleId'],$latest['version'],$date,$request);}
        return$this->legacyResult($result);
    }
    public function createInspectionPlan(int$actor,int$object,int$expected,string$date,string$request):array{return$this->command('create',$actor,$object,null,$expected,$date,$request);}
    public function rescheduleInspectionPlan(int$actor,int$object,int$id,int$expected,string$date,string$request):array{return$this->command('reschedule',$actor,$object,$id,$expected,$date,$request);}
    public function cancelInspectionPlan(int$actor,int$object,int$id,int$expected,string$request):array{return$this->command('cancel',$actor,$object,$id,$expected,null,$request);}

    public function currentPlan(int $actor, int $object): ?array
    {
        return $this->withLockedCase($object, false, function (?array $case) use ($actor, $object): ?array {
            if (!$this->store->actorCanSchedule($actor) || $case === null) return null;
            $owner = $this->planOwner($actor, $case);
            if ($owner === null) return null;
            $plan = $this->store->currentForCase($case['caseId'], $owner, $this->now()->format('Y-m-d'));
            return $plan ? [
                'objectId'=>$object, 'scheduleId'=>(int)$plan['id'], 'version'=>(int)$plan['event_version'],
                'inspectionDate'=>$plan['inspection_date'],
            ] : null;
        });
    }

    public function setPersonalObject(
        int $actor, int $object, bool $added, int $expectedVersion, ?int $planId, int $planVersion, string $request
    ): array {
        return $this->withLockedCase($object, true, function (?array $case) use (
            $actor, $object, $added, $expectedVersion, $planId, $planVersion, $request
        ): array {
            if (!$this->store->actorIsEngineer($actor)) return ['status'=>'access_denied'];
            if ($case === null) return ['status'=>'not_found'];
            if ($case['engineerId'] === $actor) return ['status'=>'access_denied'];
            if ($request === '' || strlen($request) > 64) return ['status'=>'request_conflict'];
            $finger = hash('sha256', json_encode([
                'personal', $actor, $object, $added, $expectedVersion, $planId, $planVersion,
            ], JSON_THROW_ON_ERROR));
            $receipt = $this->store->personalReceipt($request);
            if ($receipt) {
                if (!hash_equals((string)$receipt['request_fingerprint'], $finger)) return ['status'=>'request_conflict'];
                return ['status'=>$receipt['added'] ? 'added' : 'removed'];
            }
            if ($this->store->receipt($request)) return ['status'=>'request_conflict'];
            $state = $this->store->personalState($case['caseId'], $actor);
            if ($state['version'] !== $expectedVersion || $state['added'] === $added) return ['status'=>'conflict'];
            $now = $this->now();
            $stamp = $now->format(DATE_ATOM);
            $plan = $added ? null : $this->store->currentForCase($case['caseId'], $actor, $now->format('Y-m-d'));
            if ($plan === null) {
                if ($planId !== null || $planVersion !== 0) return ['status'=>'stale_plan'];
            } else {
                if (!$this->store->actorCanSchedule($actor)) return ['status'=>'access_denied'];
                if (!$this->matchesPlan($plan, $object, $planId, $planVersion)) return ['status'=>'stale_plan'];
                // Schedule receipts have a shorter legacy key than list receipts.
                $cancelRequest = strlen($request) <= 36 ? $request : $this->uuidFrom(hash('sha256', 'remove:'.$request));
                $this->cancel($plan, $case['caseId'], $actor, $cancelRequest, $finger, $stamp);
            }
            $this->store->appendPersonalEvent($case['caseId'], $actor, $expectedVersion+1, $added, $request, $finger, $stamp);
            return ['status'=>$added ? 'added' : 'removed'];
        });
    }

    private function planOwner(int $actor, array $case): ?int
    {
        if ($case['engineerId'] === $actor) return $actor;
        if ($this->store->actorIsEngineer($actor)) {
            return $this->store->visibleInQueue($case['caseId']) ? $actor : null;
        }
        return $this->store->actorHasGlobalScope($actor) ? $case['engineerId'] : null;
    }

    private function command(string $kind, int $actor, int $object, ?int $id, int $expected, ?string $date, string $request): array
    {
        return $this->withLockedCase($object, false, function (?array $case) use (
            $kind, $actor, $object, $id, $expected, $date, $request
        ): array {
            if (!$this->store->actorCanSchedule($actor)) return ['status'=>'access_denied'];
            $finger = $this->fingerprint($kind, $actor, $object, $id, $expected, $date);
            $receipt = $this->store->receipt($request);
            if ($receipt) {
                return hash_equals((string)$receipt['request_fingerprint'], $finger)
                    ? $this->resultFromReceipt($receipt) : ['status'=>'request_conflict'];
            }
            if ($this->store->personalReceipt($request)) return ['status'=>'request_conflict'];
            $now = $this->now();
            if ($date !== null && !$this->validDate($date, $now)) return ['status'=>'invalid_date'];
            if ($case === null || ($owner = $this->planOwner($actor, $case)) === null) return ['status'=>'not_found'];
            $caseId = $case['caseId'];
            $plan = $this->store->currentForCase($caseId, $owner, $now->format('Y-m-d'));
            $stamp = $now->format(DATE_ATOM);
            if ($kind === 'create') {
                if ($expected !== 0) return ['status'=>'stale_plan'];
                if ($plan !== null) return ['status'=>'conflict'];
                $id = $this->store->createRoot($caseId, $owner, $object, $date, $actor, $stamp);
                $payload = ['scheduleId'=>$id, 'inspectionDate'=>$date];
                $this->store->appendEvent($id, $caseId, 'inspection_scheduled', 1, $request, $finger, $payload, $actor, $stamp);
                if ($owner !== $case['engineerId']) {
                    $state = $this->store->personalState($caseId, $owner);
                    if (!$state['added']) {
                        $this->store->appendPersonalEvent($caseId, $owner, $state['version']+1, true, $request, $finger, $stamp);
                    }
                }
                return ['status'=>'scheduled', 'scheduleId'=>$id, 'version'=>1, 'inspectionDate'=>$date];
            }
            if (!$this->matchesPlan($plan, $object, $id, $expected)) return ['status'=>'stale_plan'];
            if ($kind === 'cancel') return $this->cancel($plan, $caseId, $actor, $request, $finger, $stamp);
            $payload = ['scheduleId'=>$id, 'oldDate'=>$plan['inspection_date'], 'newDate'=>$date];
            $this->store->appendEvent($id, $caseId, 'inspection_rescheduled', $expected+1, $request, $finger, $payload, $actor, $stamp);
            return ['status'=>'scheduled', 'scheduleId'=>$id, 'version'=>$expected+1, 'inspectionDate'=>$date];
        }, $kind === 'create' ? 'conflict' : 'stale_plan');
    }

    private function matchesPlan(?array $plan, int $object, ?int $id, int $expected): bool
    {
        return $plan !== null && (int)$plan['id'] === $id && (int)$plan['legacy_object_id'] === $object
            && (int)$plan['event_version'] === $expected;
    }

    private function cancel(array $plan, int $case, int $actor, string $request, string $finger, string $stamp): array
    {
        $id = (int)$plan['id'];
        $version = (int)$plan['event_version']+1;
        $payload = ['scheduleId'=>$id, 'inspectionDate'=>$plan['inspection_date']];
        $this->store->appendEvent($id, $case, 'inspection_cancelled', $version, $request, $finger, $payload, $actor, $stamp);
        return ['status'=>'cancelled', 'scheduleId'=>$id, 'version'=>$version];
    }

    private function withLockedCase(int $object, bool $personal, \Closure $operation, string $conflict = 'conflict'): ?array
    {
        $tx = $this->store->begin();
        try {
            $this->store->assertReady();
            $result = $operation($this->store->lockCase($object, $personal));
            $tx->commit();
            return $result;
        } catch (\yii\db\IntegrityException $error) {
            if ($tx->isActive) $tx->rollBack();
            return ['status'=>$conflict];
        } catch (\Throwable $error) {
            if ($tx->isActive) $tx->rollBack();
            throw $error;
        }
    }

    private function resultFromReceipt(array$r):array{$p=json_decode((string)$r['payload_json'],true,flags:JSON_THROW_ON_ERROR);if(is_string($p))$p=json_decode($p,true,flags:JSON_THROW_ON_ERROR);$base=['status'=>$r['event_type']==='inspection_cancelled'?'cancelled':'scheduled','scheduleId'=>(int)$r['schedule_id'],'version'=>(int)$r['event_version']];if($r['event_type']!=='inspection_cancelled')$base['inspectionDate']=(string)($p['newDate']??$p['inspectionDate']);return$base;}
    private function legacyResult(array$r):array{return isset($r['scheduleId'])?['status'=>$r['status'],'scheduleId'=>$r['scheduleId']]:['status'=>$r['status']==='not_found'?'ineligible':$r['status']];}
    private function fingerprint(string$kind,int$actor,int$object,?int$id,int$expected,?string$date):string{return hash('sha256',json_encode([$kind,$actor,$object,$id,$expected,$date],JSON_THROW_ON_ERROR));}
    private function now():\DateTimeImmutable{$v=($this->clock)();if(!$v instanceof \DateTimeInterface)throw new \RuntimeException('Clock unavailable.');return(new \DateTimeImmutable($v->format(DATE_ATOM)))->setTimezone(new \DateTimeZone('Europe/Moscow'));}
    private function validDate(string$v,\DateTimeImmutable$n):bool{$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$v,new \DateTimeZone('Europe/Moscow'));return$d!==false&&$d->format('Y-m-d')===$v&&$v>=$n->format('Y-m-d');}
    private function uuidFrom(string$h):string{return substr($h,0,8).'-'.substr($h,8,4).'-4'.substr($h,13,3).'-8'.substr($h,17,3).'-'.substr($h,20,12);}
}
