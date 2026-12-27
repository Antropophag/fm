<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\InstallationProcess\ProductionFactoryNumberReconciliationFactory;
use FMonitor2\YiiRuntime\PreopeningResources;
use Yii;
use yii\filters\VerbFilter;
use yii\web\Response;

final class FactoryNumberReconciliationController extends PreopeningController
{
    public function beforeAction($action): bool
    {
        if (in_array($action->id, ['preview','execute'], true)) $this->enableCsrfValidation=false;
        return parent::beforeAction($action);
    }
    public function behaviors(): array
    {
        return array_merge(parent::behaviors(), ['verbs'=>['class'=>VerbFilter::class,'actions'=>[
            'index'=>['GET','HEAD'],'houses'=>['GET','HEAD'],'preview'=>['POST'],'execute'=>['POST'],
        ]]]);
    }
    public function actionIndex(): string|Response
    {
        $query=$this->query();$scope=$query['scope'];$owner=$this->owner();
        try{
            if($scope===''){
                $available=$owner->scopes($this->actor());
                if($available['status']==='rejected')return$this->status(403);
                if(($available['scopes']??[])===[])return$this->renderPage(['status'=>'empty'], $query);
                $scope=$query['scope']=$available['scopes'][0]['scopeKey'];
            }
            $result=$owner->read($this->actor(),$scope,$this->filters($query));if(($result['status']??'')==='ok'&&$query['view']==='source')$result['houses']=$owner->houses($this->actor(),$scope,'')['houses']??[];
            return match($result['status']){'rejected'=>$this->status(403),'not_found'=>$this->status(404),'invalid'=>$this->status(400),default=>$this->renderPage($result,$query)};
        }finally{$this->close();}
    }
    public function actionHouses(): Response
    {
        $query=$this->query(['scope','q']);$owner=$this->owner();try{$r=$owner->houses($this->actor(),$query['scope'],$query['q']);return$this->jsonResponse(match($r['status']){'ok'=>200,'rejected'=>403,'not_found'=>404,default=>400},$r);}finally{$this->close();}
    }
    public function actionPreview(): string|Response
    {
        $fields=$this->form(['_csrf','scope','action','surveyId','eventId','expectedRevision','houseId','entrance','entranceKind','reason','returnView','returnQ','returnStatus','returnProgram','returnPage','returnPageSize','returnStartYear','returnReason','returnNumber']);
        if($fields instanceof Response)return$fields;$owner=$this->owner();try{if(($owner->houses($this->actor(),$fields['scope']??'','')['status']??'')==='rejected')return$this->status(403);if(array_diff(['_csrf','scope','action','surveyId','eventId','expectedRevision','houseId','entrance','entranceKind','reason','returnView','returnQ','returnStatus','returnProgram','returnPage','returnPageSize'],array_keys($fields))!==[])return$this->status(400);$command=$this->command($fields);if($command===null)return$this->status(400);$r=$owner->preview($this->actor(),$fields['scope'],$command);if(($r['status']??'')==='rejected')return$this->status(403);if(($r['status']??'')==='not_found')return$this->status(404);if(($r['status']??'')==='invalid')return$this->status(400);if(($r['status']??'')==='conflict')return$this->renderPage(['status'=>'conflict','preview'=>$r,'command'=>$command],$this->returns($fields),409);return$this->renderPage(['status'=>'preview','preview'=>$r,'command'=>$command],$this->returns($fields));}finally{$this->close();}
    }
    public function actionExecute(): string|Response
    {
        $fields=$this->form(['_csrf','scope','command','fingerprint','requestId','returnView','returnQ','returnStatus','returnProgram','returnPage','returnPageSize','returnStartYear','returnReason','returnNumber']);if($fields instanceof Response)return$fields;$owner=$this->owner();try{if(($owner->houses($this->actor(),$fields['scope']??'','')['status']??'')==='rejected')return$this->status(403);if(array_diff(['_csrf','scope','command','fingerprint','requestId','returnView','returnQ','returnStatus','returnProgram','returnPage','returnPageSize'],array_keys($fields))!==[])return$this->status(400);$command=json_decode((string)base64_decode(strtr($fields['command'],'-_','+/'),true),true);if(!is_array($command))return$this->status(400);$r=$owner->execute($this->actor(),$fields['scope'],$fields['requestId'],$command,$fields['fingerprint']);if(in_array($r['status']??'',['applied','replayed'],true))return$this->redirect303($this->returnUrl($fields));$code=match($r['status']??''){'rejected'=>403,'not_found'=>404,'invalid'=>400,'conflict'=>409,default=>503};return$code===409?$this->renderPage(['status'=>'conflict','preview'=>$r,'command'=>$command],$this->returns($fields),409):$this->status($code,$code===503);}finally{$this->close();}
    }
    private ?PreopeningResources $resources=null;
    private function owner(): object{$this->resources=new PreopeningResources(Yii::$app->db);return ProductionFactoryNumberReconciliationFactory::corrections($this->resources->db,$this->resources->prefix,static fn():string=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s\Z'));}
    private function close():void{$this->resources?->close();$this->resources=null;}
    private function renderPage(array$result,array$query,int$status=200):string{Yii::$app->response->statusCode=$status;Yii::$app->response->headers->set('Cache-Control','private, no-store');return$this->render('@app/app/YiiRuntime/Views/factory-number-reconciliation',['identity'=>Yii::$app->user->identity,'result'=>$result,'query'=>$query,'csrf'=>Yii::$app->request->csrfToken]);}
    private function query(?array$only=null):array{$allowed=$only??['scope','view','q','status','program','page','pageSize','startYear','reason','number'];$defaults=['scope'=>'','view'=>'objects','q'=>'','status'=>'','program'=>'','page'=>'1','pageSize'=>'25','startYear'=>'','reason'=>'','number'=>''];$raw=(string)($_SERVER['QUERY_STRING']??'');$seen=[];$out=$defaults;foreach($raw===''?[]:explode('&',$raw)as$part){if($part===''||!str_contains($part,'='))throw new \yii\web\BadRequestHttpException();[$k,$v]=explode('=',$part,2);$k=rawurldecode($k);if(!in_array($k,$allowed,true)||isset($seen[$k])||str_contains($k,'[')||preg_match('/%(?![0-9a-f]{2})/i',$v))throw new \yii\web\BadRequestHttpException();$seen[$k]=1;$out[$k]=rawurldecode(str_replace('+',' ',$v));}if(strlen($out['scope'])>64||mb_strlen($out['q'])>200||!in_array($out['view'],['objects','source','issues'],true)||preg_match('/^[1-9]\d*$/D',$out['page'])!==1||!in_array($out['pageSize'],['25','50','100'],true))throw new \yii\web\BadRequestHttpException();return array_intersect_key($out,array_flip($allowed));}
    private function filters(array$q):array{return['view'=>$q['view'],'q'=>$q['q'],'status'=>$q['status'],'program'=>$q['program'],'page'=>(int)$q['page'],'pageSize'=>(int)$q['pageSize'],'startYear'=>$q['startYear'],'reason'=>$q['reason'],'number'=>$q['number']];}
    private function form(array$keys):array|Response{$body=Yii::$app->request->rawBody;if(strlen($body)>65536)return$this->status(413);$seen=[];foreach(explode('&',$body)as$p){$k=rawurldecode(str_replace('+',' ',explode('=',$p,2)[0]));if($k===''||str_contains($k,'[')||isset($seen[$k]))return$this->status(400);$seen[$k]=1;}parse_str($body,$f);if(array_diff(array_keys($f),$keys)!==[]||!isset($f['_csrf'])||!Yii::$app->request->validateCsrfToken((string)$f['_csrf']))return$this->status(400);foreach($f as$v)if(!is_string($v))return$this->status(400);return$f;}
    private function command(array$f):?array{$revision=filter_var($f['expectedRevision'],FILTER_VALIDATE_INT,['options'=>['min_range'=>0]]);if($revision===false)return null;return['action'=>$f['action'],'surveyId'=>$f['surveyId']===''?null:$f['surveyId'],'eventId'=>$f['eventId']===''?null:$f['eventId'],'expectedRevision'=>(int)$revision,'houseId'=>$f['houseId']===''?null:$f['houseId'],'entrance'=>$f['entrance']===''?null:$f['entrance'],'entranceKind'=>$f['entranceKind']===''?null:$f['entranceKind'],'reason'=>$f['reason']];}
    private function returns(array$f):array{return['scope'=>$f['scope'],'view'=>$f['returnView'],'q'=>$f['returnQ'],'status'=>$f['returnStatus'],'program'=>$f['returnProgram'],'page'=>$f['returnPage'],'pageSize'=>$f['returnPageSize'],'startYear'=>$f['returnStartYear']??'','reason'=>$f['returnReason']??'','number'=>$f['returnNumber']??''];}
    private function returnUrl(array$f):string{$q=$this->returns($f);if(strlen($q['scope'])!==64||!ctype_xdigit($q['scope'])||!in_array($q['view'],['objects','source'],true)||mb_strlen($q['q'])>200||preg_match('/^[1-9]\d*$/D',$q['page'])!==1||!in_array($q['pageSize'],['25','50','100'],true))return'/pilot/objects';return'/pilot/admin/factory-number-reconciliation?'.http_build_query($q,'','&',PHP_QUERY_RFC3986);}
    private function jsonResponse(int$code,array$data):Response{$r=Yii::$app->response;$r->statusCode=$code;$r->format=Response::FORMAT_JSON;$r->headers->set('Cache-Control','private, no-store');$r->data=$data;return$r;}
}
