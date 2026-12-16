<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\YiiRuntime\InstallationProcessFactory;
use FMonitor2\YiiRuntime\ReadOnlySession;
use FMonitor2\Workforce\MariaDbYiiInstallerDirectory;
use FMonitor2\YiiRuntime\PreopeningResources;
use FMonitor2\InstallationProcess\MariaDbYiiCompletionQuery;
use FMonitor2\InstallationProcess\ControlEngineerAssignmentCommand;
use FMonitor2\IdentityAccess\MariaDbYiiLocalIdentityStore;
use FMonitor2\InspectionEvidence\MariaDbYiiChecklist;
use FMonitor2\DeadlineTransferCertificate\{DeadlineTransferCertificates, MariaDbDeadlineCertificatePageQuery};
use FMonitor2\EquipmentReclamation\EquipmentReclamations;
use FMonitor2\Otiz\{ContractualReplacementPeriod,ReclamationDeadline};
use Yii;
use yii\filters\VerbFilter;
use yii\web\Response;
use FMonitor2\InstallationProcess\{ObjectDetailsEditCommand,ObjectDetailsFieldRegistry};

final class ObjectCardController extends PreopeningController
{
    private ?array $detailsValidation=null;
    private ?array $normForm=null;
    private ?array $commentValidation=null;
    private ?array $completionFormState=null;
    public function beforeAction($action):bool { if(in_array($action->id,['assignment','details'],true))$this->enableCsrfValidation=false;return parent::beforeAction($action); }
    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), ['verbs' => [
            'class' => VerbFilter::class,
            'actions' => ['view' => ['GET', 'HEAD'], 'contract-norm' => ['POST'], 'assignment' => ['POST'], 'details'=>['POST'], 'details-method'=>['POST'], 'prepare' => ['GET', 'HEAD'], 'gone' => ['GET', 'HEAD', 'POST'], 'method' => ['GET', 'HEAD']],
        ]]);
    }

    public function actionContractNorm(string $id): string|Response
    {
        $objectId=$this->canonicalId($id);
        if($objectId===null)return $this->status(404);
        if(!$this->cap('objects.read')||!$this->processCap('objects.details.edit'))return $this->status(403);
        $input=Yii::$app->request->post();
        $values=[];
        foreach(['requestId','expectedRevision','days','contractNumber','reason'] as $key){
            $value=$input[$key]??null;
            if(!is_string($value))return $this->status(422);
            $values[$key]=trim($value);
        }
        $error='Укажите целое число дней от 1 до 36600, номер договора и основание.';
        $valid=preg_match('/^[1-9][0-9]{0,4}$/D',$values['days'])===1&&(int)$values['days']<=36600
            &&preg_match('/^(0|[1-9][0-9]{0,8})$/D',$values['expectedRevision'])===1
            &&$values['contractNumber']!==''&&mb_strlen($values['contractNumber'])<=255
            &&$values['reason']!==''&&mb_strlen($values['reason'])<=200;
        $code=422;
        if($valid){
            try{
                $resources=new PreopeningResources(Yii::$app->db);
                $command=['requestId'=>$values['requestId'],'objectId'=>$objectId,'actorId'=>$this->actor(),
                    'expectedRevision'=>(int)$values['expectedRevision'],'days'=>(int)$values['days'],
                    'contractNumber'=>$values['contractNumber'],'sourceRow'=>'Ручной ввод: '.$values['reason']];
                // For manual entry this digest identifies the declaration, not an uploaded AP file.
                $command['sourceSha256']=hash('sha256',json_encode($command,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
                try{$result=(new \FMonitor2\InstallationProcess\ContractNormApplication($resources->db,$resources->prefix))->record($command);}
                finally{$resources->db->close();}
                if(in_array($result['status'],['applied','replayed'],true))return $this->redirect303('/pilot/objects/'.$objectId.'#contract-norm');
                if(($result['reasonCode']??'')==='forbidden')return $this->status(403);
                $code=$result['status']==='conflict'?409:503;
                $error=$code===409?'Норматив уже изменён. Обновите карточку и проверьте актуальное значение.':'Сохранение не подтверждено. Повторите отправку этой формы; повтор не создаст вторую запись.';
            }catch(\Throwable){$code=503;$error='Норматив временно недоступен. Повторите отправку формы позже.';}
        }
        $this->normForm=$values+['error'=>$error];
        Yii::$app->response->statusCode=$code;
        return $this->actionView($id);
    }

    public function actionView(string $id): string|Response
    {
        $id = $this->canonicalId($id);
        if ($id === null) return $this->status(404);
        if (!$this->cap('objects.read')) return $this->status(403);
        try {
            $identity=Yii::$app->user->identity;
            $actor=$this->actor();
            $csrf=Yii::$app->request->csrfToken;
            $canEditDetails=$this->processCap('objects.details.edit');
            $canSelect=$this->processCap('assignment_order.composition.select');
            $canAssignEngineer=$this->processCap('control_engineer.assign');
            $canOpen=$this->cap('installation.open');
            $canReadDeadlineCertificate=$this->cap('deadline_certificate.read');
            $canWriteReclamation=$this->cap('deadline_certificate.write');
            if(Yii::$app->request->getIsGet()||Yii::$app->request->getIsHead())ReadOnlySession::release();
            $card = InstallationProcessFactory::card(
                Yii::$app->db,
                (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX'),
                (string) getenv('FMONITOR_LEGACY_TABLE_PREFIX'),
            )->read($actor, $id,is_string(Yii::$app->request->get('history'))?Yii::$app->request->get('history'):null);
            if ($card === null) return $this->status(404);
            $card['detailEditor']['allowed']=$canEditDetails;
            $card['commentEditor']=['allowed'=>$card['detailEditor']['allowed']];
            if($this->detailsValidation!==null){$card['detailEditor']['values']=$this->detailsValidation['values'];$card['detailEditor']['errors']=$this->detailsValidation['errors'];$card['detailEditor']['open']=true;}
            if($this->commentValidation!==null)$card['commentEditor']+=$this->commentValidation;
            $card = $this->withCurrentInstallerStatuses($card);
            $documentAccess = $this->documentAccess($id);
            if ($documentAccess['status'] === 'unavailable') return $this->status(503, true);
            $completionQuery = new MariaDbYiiCompletionQuery(Yii::$app->db, (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX'));
            $completion = $completionQuery->read($id);
            $deadlineCertificate = null;
            $reclamations=null;$reclamationDeadline=null;
            if ($canReadDeadlineCertificate) {
                $deadlineResources = new PreopeningResources(Yii::$app->db);
                try {
                    $pageQuery = new MariaDbDeadlineCertificatePageQuery(
                        Yii::$app->db,
                        $deadlineResources->db,
                        $deadlineResources->prefix,
                        (string) getenv('FMONITOR_LEGACY_TABLE_PREFIX'),
                    );
                    $deadlineObject = $pageQuery->object($id);
                    if ($deadlineObject === null) throw new \RuntimeException('Deadline certificate object unavailable.');
                    $deadlineService = Yii::createObject(DeadlineTransferCertificates::class, [
                        $deadlineResources->db,
                        $deadlineResources->prefix,
                        static fn (): string => gmdate('Y-m-d\TH:i:s\Z'),
                    ]);
                    try {
                        $deadlineCertificate = $deadlineService->read($actor, $deadlineObject['caseId'])['current'];
                    } catch (\DomainException $error) {
                        if ($error->getMessage() === 'FORBIDDEN') throw $error;
                        throw new \RuntimeException('Deadline certificate evidence unavailable.', 0, $error);
                    }
                    try {
                        $reclamationService=new EquipmentReclamations($deadlineResources->db,$deadlineResources->prefix,static fn():string=>gmdate('Y-m-d\TH:i:s\Z'));
                        $reclamations=$reclamationService->read($actor,(int)$deadlineObject['caseId']);
                        $normativeDeadline=null;
                        if(is_string($card['actualStartDate']??null)&&is_int($card['contractNorm']['days']??null))try{$normativeDeadline=ContractualReplacementPeriod::allowanceFinish($card['actualStartDate'],$card['contractNorm']['days']);}catch(\Throwable){}
                        $certificateEvidence=$deadlineService->currentEvidence((int)$deadlineObject['caseId']);
                        if($normativeDeadline!==null||$certificateEvidence!==null)$reclamationDeadline=ReclamationDeadline::resolve($normativeDeadline,$certificateEvidence,$reclamations);
                    } catch (\DomainException $error) {
                        if ($error->getMessage() === 'FORBIDDEN') throw $error;
                        throw new \RuntimeException('Reclamation deadline evidence unavailable.', 0, $error);
                    }
                } finally {
                    $deadlineResources->close();
                }
            }
            $checklistAccess = $this->checklistOwner()->access($actor, $id);
            $identityStore = Yii::$app->localIdentity;
            if (!$identityStore instanceof MariaDbYiiLocalIdentityStore) throw new \RuntimeException('Identity store unavailable.');
            $resources=new PreopeningResources(Yii::$app->db);try{$assignment=$resources->assignmentReader()->read($id);}finally{$resources->close();}
            if($assignment['status']==='unavailable')return $this->status(503,true);
            $engineers=Yii::$app->db->createCommand("SELECT u.user_id,u.full_name FROM `".(string)getenv('FMONITOR_PROCESS_TABLE_PREFIX')."fm2_pilot_users` u JOIN `".(string)getenv('FMONITOR_PROCESS_TABLE_PREFIX')."fm2_pilot_user_roles` ur ON ur.user_id=u.user_id JOIN `".(string)getenv('FMONITOR_PROCESS_TABLE_PREFIX')."fm2_pilot_roles` r ON r.role_id=ur.role_id WHERE u.status=1 AND BINARY u.activation_state='active' AND r.status=1 AND BINARY r.code='construction_control_engineer' ORDER BY u.user_id")->queryAll();
            return $this->render('@app/app/YiiRuntime/Views/object-card', $card + [
                'identity' => $identity,
                'canSelect' => $canSelect,
                'normForm' => $this->normForm,
                'currentEngineerAssignment'=>$assignment,'canAssignEngineer'=>$canAssignEngineer,'eligibleEngineers'=>$engineers,
                'canOpen' => $canOpen,
                'canUpload' => $documentAccess['canUpload'],
                'canCorrect' => $documentAccess['canCorrect'],
                'canReadOriginal' => $documentAccess['canRead'],
                'canReadChecklist' => (bool) ($checklistAccess['read'] ?? false),
                'completion' => $completion,
                'canReadDeadlineCertificate' => $canReadDeadlineCertificate,
                'deadlineCertificate' => $deadlineCertificate,
                'reclamations'=>$reclamations,'reclamationDeadline'=>$reclamationDeadline,'canWriteReclamation'=>$canWriteReclamation,
                'initialTab' => Yii::$app->request->get('tab') === 'team' ? 'team' : 'readiness',
                // Completion capabilities are not yet in the canonical RBAC registry; grants() is the existing exact active-grant read seam.
                'canRecordPto' => $card['completionWritable'] && $identityStore->grants($actor, 'installation.completion.pto.record'),
                'canRecordDeclaration' => $card['completionWritable'] && $identityStore->grants($actor, 'installation.completion.declaration.record'),
                'canCorrectPto' => $card['completionCorrectable'] && $identityStore->grants($actor, 'installation.completion.pto.correct'),
                'canCorrectDeclaration' => $card['completionCorrectable'] && $identityStore->grants($actor, 'installation.completion.declaration.correct'),
                'today' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))->format('Y-m-d'),
                'csrf' => $csrf,
                'reconciliationReturn' => $this->reconciliationFields(Yii::$app->request->get()),
                'completionFormState' => $this->completionFormState,
            ]);
        } catch (\DomainException) {
            return $this->status(403);
        } catch (\Throwable) {
            return $this->status(503, true);
        }
    }

    public function renderCompletionFormState(int $id, array $state, int $status): string|Response
    {
        $this->completionFormState = $state;
        Yii::$app->response->statusCode = $status;
        return $this->actionView((string) $id);
    }

    public function actionPrepare(string $id): Response
    {
        $id = $this->canonicalId($id);
        return $id === null ? $this->status(404) : $this->redirect303('/pilot/objects/'.$id.'/assignment-order/selection');
    }

    public function actionGone(): Response { return $this->status(410); }

    public function actionAssignment(string$id):Response
    {
        $id=$this->canonicalId($id);if($id===null)return$this->status(404);if(!$this->processCap('control_engineer.assign'))return$this->status(403);
        if(preg_match('~^application/x-www-form-urlencoded(?:\s*;\s*charset=utf-8)?$~iD',(string)Yii::$app->request->contentType)!==1)return$this->status(415);
        $body=Yii::$app->request->rawBody;if(strlen($body)>32768)return$this->status(413);parse_str($body,$f);
        if(!Yii::$app->request->validateCsrfToken((string)($f['_csrf']??'')))return$this->status(400);
        try{if(array_diff(array_keys($f),['_csrf','requestId','engineerUserId','expectedRevision'])!==[])throw new \InvalidArgumentException();$command=new ControlEngineerAssignmentCommand((string)($f['requestId']??''),$id,filter_var($f['engineerUserId']??null,FILTER_VALIDATE_INT)?:0,filter_var($f['expectedRevision']??null,FILTER_VALIDATE_INT,['options'=>['min_range'=>0]])===false?-1:(int)$f['expectedRevision'],$this->actor());}catch(\Throwable){return$this->status(400);}
        $resources=new PreopeningResources(Yii::$app->db);try{$result=$resources->assignEngineer($command);}finally{$resources->close();}
        if(in_array($result['status'],['assigned','replayed'],true))return$this->redirect303('/pilot/objects/'.$id);
        $code=match($result['reasonCode']){'authorization_denied'=>403,'object_not_found'=>404,'assignment_changed','request_id_conflict'=>409,'engineer_not_eligible','no_changes'=>422,default=>503};return$this->status($code,$code===503);
    }

    public function actionDetails(string$id):string|Response
    {
        $id=$this->canonicalId($id);if($id===null)return$this->status(404);if(!$this->cap('objects.read'))return$this->status(403);
        if(preg_match('~^application/x-www-form-urlencoded(?:\s*;\s*charset=utf-8)?$~iD',(string)Yii::$app->request->contentType)!==1)return$this->status(415);
        $body=Yii::$app->request->rawBody;if(strlen($body)>32768)return$this->status(413);$wireKeys=[];foreach(explode('&',$body)as$pair){$key=rawurldecode(str_replace('+',' ',explode('=',$pair,2)[0]));if($key===''||str_contains($key,'[')||isset($wireKeys[$key]))return$this->status(400);$wireKeys[$key]=true;}parse_str($body,$fields);if(!Yii::$app->request->validateCsrfToken((string)($fields['_csrf']??'')))return$this->status(400);
        $returnKeys=['reconcileScope','reconcileView','reconcileQ','reconcileStatus','reconcileProgram','reconcilePage','reconcilePageSize'];$meta=['_csrf','requestId','expectedRevision',...$returnKeys];$patch=array_diff_key($fields,array_flip($meta));foreach(['floors','weight','speed','pittype','pitmaterial','lift_type','paired']as$key)if(($patch[$key]??null)==='')unset($patch[$key]);if(array_diff(['_csrf','requestId','expectedRevision'],array_keys($fields))!==[])return$this->status(400);
        $commentOnly=count($fields)===4&&array_diff(array_keys($fields),['_csrf','requestId','expectedRevision','comment'])===[];
        try{$expected=filter_var($fields['expectedRevision'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($expected===false)throw new \InvalidArgumentException();$registry=new ObjectDetailsFieldRegistry();$definitions=$registry->definitions();$errors=[];foreach($patch as$field=>$value){try{$registry->normalizePatch([$field=>$value]);}catch(\InvalidArgumentException){$errors[isset($definitions[$field])?$field:'_form']=$field==='comment'?'Введите не более 2000 символов без служебных знаков.':'Некорректное значение. Проверьте поле.';}}if($errors!==[])return$commentOnly?$this->commentValidation($id,(string)($patch['comment']??''),$errors['comment']??$errors['_form'],422):$this->detailsValidation($id,$patch,$errors);$command=new ObjectDetailsEditCommand((string)$fields['requestId'],$id,$this->actor(),(int)$expected,$patch);
            $resources=new PreopeningResources(Yii::$app->db);try{$result=$resources->editObjectDetails($command);}finally{$resources->close();}
        }catch(\InvalidArgumentException){return$this->status(400);}catch(\Throwable){return$this->status(503,true);}
        if($commentOnly)return match($result['status']){'applied','replayed','noop'=>$this->redirect303('/pilot/objects/'.$id.'#object-comment'),'invalid'=>$this->commentValidation($id,(string)($patch['comment']??''),'Проверьте введённый комментарий.',422),'rejected'=>$this->status(403),'conflict'=>$this->commentValidation($id,(string)($patch['comment']??''),'Данные объекта изменились. Сверьте текущий комментарий и повторите сохранение.',409),default=>$this->status(503,true)};
        $return=$this->reconciliationReturn($id,$fields);return match($result['status']){'applied','replayed','noop'=>$this->redirect303($return??'/pilot/objects/'.$id.'#history'),'invalid'=>$this->detailsValidation($id,$patch,['_form'=>'Проверьте введённые значения.']),'rejected'=>$this->status(403),'conflict'=>$this->status(409),default=>$this->status(503,true)};
    }
    public function actionDetailsMethod(string$id):Response{return$this->canonicalId($id)===null?$this->status(404):$this->methodNotAllowed('POST');}

    private function reconciliationReturn(int$id,array$fields):?string
    {
        $fields=$this->reconciliationFields($fields);if($fields===null)return null;
        $query=['scope'=>$fields['reconcileScope'],'view'=>$fields['reconcileView'],'q'=>$fields['reconcileQ'],'status'=>$fields['reconcileStatus'],'program'=>$fields['reconcileProgram'],'page'=>$fields['reconcilePage'],'pageSize'=>$fields['reconcilePageSize']];return'/pilot/admin/factory-number-reconciliation?'.http_build_query($query,'','&',PHP_QUERY_RFC3986).'#object-'.$id;
    }
    private function reconciliationFields(array$fields):?array{foreach(['reconcileScope','reconcileView','reconcileQ','reconcileStatus','reconcileProgram','reconcilePage','reconcilePageSize']as$name)if(!isset($fields[$name])||!is_string($fields[$name]))return null;if(strlen($fields['reconcileScope'])!==64||!ctype_xdigit($fields['reconcileScope'])||!in_array($fields['reconcileView'],['objects','source'],true)||mb_strlen($fields['reconcileQ'])>200||preg_match('/^[1-9]\d*$/D',$fields['reconcilePage'])!==1||!in_array($fields['reconcilePageSize'],['25','50','100'],true))return null;return array_intersect_key($fields,array_flip(['reconcileScope','reconcileView','reconcileQ','reconcileStatus','reconcileProgram','reconcilePage','reconcilePageSize']));}

    private function detailsValidation(int$id,array$values,array$errors):string|Response
    {
        $this->detailsValidation=['values'=>$values,'errors'=>$errors];Yii::$app->response->statusCode=422;return$this->actionView((string)$id);
    }
    private function commentValidation(int$id,string$value,string$error,int$status):string|Response
    {
        $this->commentValidation=['value'=>$value,'error'=>$error];Yii::$app->response->statusCode=$status;return$this->actionView((string)$id);
    }

    private function documentAccess(int $id): array
    {
        $resources = new PreopeningResources(Yii::$app->db);
        try { return $resources->originalAccess()->readAccess($this->actor(), $id); }
        finally { $resources->close(); }
    }
    private function checklistOwner(): MariaDbYiiChecklist
    {
        return new MariaDbYiiChecklist(
            Yii::$app->db,
            (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX'),
            (string) getenv('FMONITOR_LEGACY_TABLE_PREFIX'),
            (string) (getenv('FMONITOR_ARTIFACT_STORAGE_ROOT') ?: getenv('FMONITOR_DEMO_PRIVATE_ROOT')),
            (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))->format(DATE_ATOM),
        );
    }

    private function withCurrentInstallerStatuses(array $card): array
    {
        $installers = array_merge(
            $card['order']['installers'] ?? [],
            $card['pendingComposition']['installers'] ?? [],
        );
        if ($installers === []) return $card;
        $tabIds = array_values(array_unique(array_map(
            static fn (array $installer): int => (int) ($installer['tabId'] ?? 0),
            $installers,
        )));
        $directory = new MariaDbYiiInstallerDirectory(
            Yii::$app->db,
            (string) getenv('FMONITOR_PROCESS_TABLE_PREFIX'),
            (string) getenv('FMONITOR_LEGACY_TABLE_PREFIX'),
        );
        $statuses = $directory->employmentStatuses($tabIds);
        foreach ($tabIds as $tabId) if (!isset($statuses[$tabId])) throw new \RuntimeException('Object card workforce status unavailable.');
        $withStatuses = static function (array $installer) use ($statuses): array {
            $installer['employmentStatus'] = $statuses[(int) $installer['tabId']];
            return $installer;
        };
        if (($card['order']['installers'] ?? []) !== []) {
            $card['order']['installers'] = array_map($withStatuses, $card['order']['installers']);
        }
        if (($card['pendingComposition']['installers'] ?? []) !== []) {
            $card['pendingComposition']['installers'] = array_map($withStatuses, $card['pendingComposition']['installers']);
        }
        return $card;
    }

    public function actionMethod(string $id): Response
    {
        return $this->canonicalId($id) === null ? $this->status(404) : $this->methodNotAllowed('GET, HEAD');
    }
}
