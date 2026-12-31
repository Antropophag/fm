<?php
declare(strict_types=1);
namespace FMonitor2\InstallationProcess;

/** Реестр соответствий не редактирует карточку, дело или исходную сверку. */
final class RskrBindingApplication
{
    public function __construct(
        private MariaDbRskrBindingStore $store,
        private string $contract,
        private string $year,
        private string $approvedDigest = '',
    ) {}

    /** Каждое решение атомарно; повтор списка не отменяет ручных решений. */
    public function record(string $document): array
    {
        $input = json_decode($document, true, 12);
        if ($this->contract === '' || !preg_match('/^20[0-9]{2}$/D', $this->year)
            || ($input['contract'] ?? null) !== $this->contract || ($input['year'] ?? null) !== $this->year) {
            return ['status'=>'forbidden'];
        }
        $action = $input['action'] ?? null;
        $rows = $input['rows'] ?? null;
        if (!in_array($action, ['match','confirm','revoke'], true) || !is_array($rows) || !array_is_list($rows)
            || !$rows || count($rows) > 50000 || ($action !== 'match' && count($rows) !== 1)) {
            return ['status'=>'invalid'];
        }
        $digest = hash('sha256', $document);
        $approved = $action === 'match' && hash_equals($this->approvedDigest, $digest);
        $scope = RskrKey::scope($this->contract, $this->year);
        $ids = $keys = [];
        foreach ($rows as $row) {
            if (!is_array($row) || !is_int($row['objectId'] ?? null) || $row['objectId'] <= 0
                || isset($ids[$row['objectId']]) || !is_int($row['expectedRevision'] ?? null) || $row['expectedRevision'] < 0
                || !is_string($row['reg'] ?? null) || trim($row['reg']) === '' || strlen($row['reg']) > 128
                || !is_string($row['unom'] ?? null) || !preg_match('/^[1-9][0-9]{0,63}$/D',$row['unom'])
                || ($action !== 'match' && (!is_string($row['reason'] ?? null) || trim($row['reason']) === '' || strlen($row['reason']) > 512))) {
                return ['status'=>'invalid'];
            }
            $key = RskrKey::object($scope, $row['reg'], $row['unom']);
            $ids[$row['objectId']] = $key;
            $keys[$key] = ($keys[$key] ?? 0) + 1;
        }
        $results = [];
        foreach ($rows as $row) {
            $key = $ids[$row['objectId']];
            $proof = ['reg'=>$row['reg'], 'unom'=>$row['unom'], 'document'=>$digest,
                'reason'=>$action === 'match' ? null : trim($row['reason'])];
            $results[] = $this->store->decide($this->contract, $this->year, $row['objectId'], $key, $row['expectedRevision'],
                $action, $proof, $approved && $keys[$key] === 1);
        }
        $ok = !array_diff(array_column($results,'status'), ['auto','manual','revoked','replayed']);
        return ['status'=>$ok ? 'ok' : 'review','results'=>$results];
    }

    private function cards(): ?array
    {
        if (trim($this->contract) === '' || !preg_match('/^20[0-9]{2}$/D',$this->year)) return null;
        return $this->store->scopedCards($this->contract,$this->year);
    }

    /** Для доверенного адаптера через закрытый канал, не для HTTP или журналов. */
    public function keys(): array
    {
        $cards = $this->cards();
        if ($cards === null) return ['status'=>'forbidden'];
        $rows = [];
        foreach ($cards as $card) {
            $reg = (string)$card['registration_number'];
            $unom = (string)$card['unom'];
            if ($reg === '' || strlen($reg)>128 || !preg_match('/^[1-9][0-9]{0,63}$/D',$unom)) continue;
            $rows[] = ['objectId'=>(int)$card['object_id'],'reg'=>$reg,'unom'=>$unom];
        }
        return ['status'=>'ok','contract'=>$this->contract,'year'=>$this->year,'rows'=>$rows,'review'=>count($cards)-count($rows)];
    }

    /** Повторяем сопоставление по текущим карточкам, даже если пакет ранее записан. */
    public function sync(RskrHistoryApplication $history, array $input): array
    {
        if (($input['format']??null)!==RskrHistoryInput::V3 || ($input['contract']??null)!==$this->contract
            || ($input['year']??null)!==$this->year || !is_array($input['rows']??null)) return ['status'=>'invalid'];
        $cards = $this->cards();
        if ($cards === null) return ['status'=>'forbidden'];
        $scope = RskrKey::scope($this->contract,$this->year);
        $byKey = $matches = [];
        foreach ($cards as $card) {
            if ((int)$card['candidate_count'] !== 1) continue;
            $byKey[RskrKey::object($scope,(string)$card['registration_number'],(string)$card['unom'])] = $card;
        }
        foreach ($input['rows'] as $row) {
            if (($row['status']??null)!=='exact' || !is_string($row['reg']??null) || !is_string($row['unom']??null)
                || ($row['facts']['result']??null)==='conflict') return ['status'=>'review'];
            $key = RskrKey::object($scope,$row['reg'],$row['unom']);
            if (!isset($byKey[$key])) return ['status'=>'review'];
            $matches[$key] = $byKey[$key];
        }
        $result = $history->record($input);
        if (!in_array($result['status'],['applied','replayed'],true)) return $result;
        $counts = [];
        foreach ($matches as $key=>$card) {
            if ($card['decision'] !== null && $card['decision'] !== 'pending') {
                $status = $card['decision']==='auto' && $card['object_hash']===$key ? 'existing' : 'protected';
            } else {
                $proof = ['reg'=>$card['registration_number'],'unom'=>$card['unom'],'reason'=>null,
                    'syncBatch'=>$result['batchId'],'document'=>hash('sha256','sync:'.$result['batchId'].':'.$key)];
                $decision = $this->store->decide($this->contract,$this->year,(int)$card['object_id'],$key,
                    (int)$card['revision'],'match',$proof,true);
                $status = $decision['status'];
            }
            $counts[$status] = ($counts[$status]??0)+1;
        }
        return $result + ['bindings'=>$counts];
    }

    /** Вызывать после серверной проверки доступа к объекту. */
    public function resolve(int $objectId): ?array
    {
        return $this->store->resolve($this->contract, $this->year, $objectId);
    }
}
