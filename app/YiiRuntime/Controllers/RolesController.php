<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Controllers;
use Yii;use yii\filters\AccessControl;use yii\web\ForbiddenHttpException;
final class RolesController extends PilotController
{
 public $layout=false;
 public function behaviors():array{return['access'=>['class'=>AccessControl::class,'only'=>['index'],'rules'=>[['allow'=>true,'actions'=>['index'],'roles'=>['access.administer']]],'denyCallback'=>function():void{if(Yii::$app->user->isGuest){Yii::$app->user->setReturnUrl(Yii::$app->request->url);Yii::$app->response->statusCode=303;Yii::$app->response->headers->set('Location','/pilot/login');}else throw new ForbiddenHttpException();}]];}
 public function actionIndex(): string
 {
     Yii::$app->response->headers->set('Cache-Control', 'no-store');
     $directory = Yii::$app->localIdentity->roles();
     $selected = Yii::$app->request->get('members');
     $query = Yii::$app->request->get('q', '');
     $membership = null;
     if ($selected !== null) {
         if (!is_string($query) || !is_string($selected) || !preg_match('/^[1-9][0-9]*$/D', $selected)) {
             throw new \yii\web\BadRequestHttpException();
         }
         $role = array_column($directory['roles'], null, 'id')[$selected] ?? null;
         if (!$role) throw new \yii\web\NotFoundHttpException();
         $actor = (int)Yii::$app->user->id;
         try {
             $users = Yii::$app->userAccess->directory($actor)['users'];
         } catch (\DomainException) {
             throw new ForbiddenHttpException();
         }
         $query = trim($query);
         $members = $candidates = [];
         $canSuper = false;
         $activeMembers = 0;
         foreach ($users as $user) {
             if ($user['id'] === $actor) $canSuper = in_array('access.superadminister', $user['permissions'], true);
             $assigned = in_array($role['id'], array_column($user['roles'], 'id'), true);
             if ($assigned && $user['active']) ++$activeMembers;
             if ($query !== '' && mb_stripos($user['name'].' '.$user['email'], $query) === false) continue;
             if ($assigned) $members[] = $user;
             elseif ($query !== '' && $role['active']) $candidates[] = $user;
         }
         $privileged = $role['code'] === 'superadministrator';
         $canAssign = !$privileged || $canSuper;
         $membership = compact('role', 'members', 'candidates', 'query', 'canAssign', 'privileged', 'activeMembers');
     }
     return $this->render('@app/app/YiiRuntime/Views/roles', [
         'identity' => Yii::$app->user->identity, 'directory' => $directory, 'membership' => $membership,
     ]);
 }
}
