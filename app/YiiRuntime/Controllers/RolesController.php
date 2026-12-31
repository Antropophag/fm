<?php
declare(strict_types=1);
namespace FMonitor2\YiiRuntime\Controllers;
use Yii;use yii\filters\AccessControl;use yii\web\ForbiddenHttpException;
final class RolesController extends PilotController
{
 public $layout=false;
 public function behaviors():array{return['access'=>['class'=>AccessControl::class,'only'=>['index'],'rules'=>[['allow'=>true,'actions'=>['index'],'roles'=>['access.administer']]],'denyCallback'=>function():void{if(Yii::$app->user->isGuest){Yii::$app->user->setReturnUrl(Yii::$app->request->url);Yii::$app->response->statusCode=303;Yii::$app->response->headers->set('Location','/pilot/login');}else throw new ForbiddenHttpException();}]];}
 private function definition(int $actor, int $id, string $mode): array|\yii\web\Response
 {
     $request = Yii::$app->request;
     $access = Yii::$app->userAccess;
     try {
         $model = $access->roleEditor($actor, $id);
     } catch (\DomainException) {
         throw new ForbiddenHttpException();
     } catch (\OutOfBoundsException) {
         throw new \yii\web\NotFoundHttpException();
     }
     if (!$model['editable'] && $mode !== 'edit') throw new ForbiddenHttpException();
     $model['mode'] = $mode;
     $model['error'] = null;
     $model['form'] = $model['role'] ?? ['name'=>'', 'description'=>'', 'permissions'=>[]];
     if ($mode === 'copy') $model['form']['name'] = '';
     if (!$request->isPost) return $model;
     if (!$model['editable']) throw new ForbiddenHttpException();
     $fields = [];
     foreach (['name','description','revision'] as $field) {
         $fields[$field] = $request->post($field, '');
         if (!is_string($fields[$field])) throw new \yii\web\BadRequestHttpException();
     }
     $permissions = $request->post('permissions', []);
     if (!is_array($permissions) || !array_is_list($permissions) || count(array_filter($permissions,'is_string')) !== count($permissions)
         || $request->post('confirm') !== 'yes') throw new \yii\web\BadRequestHttpException();
     $result = $access->saveRole($actor, $mode, $id, $fields['revision'], $fields['name'], $fields['description'], $permissions);
     if ($result['status'] === 'access_denied') throw new ForbiddenHttpException();
     if (in_array($result['status'], ['changed','unchanged'], true)) {
         $request->getCsrfToken(true);
         Yii::$app->session->setFlash('definitionResult', $result['status'] === 'unchanged' ? 'Изменений нет.' : match ($mode) {
             'archive' => 'Роль перенесена в архив. Назначения сохранены.',
             'create','copy' => 'Роль создана. Теперь можно назначить сотрудников.',
             default => 'Изменения роли сохранены.',
         });
         return $this->redirect('/pilot/admin/roles?edit='.$result['id'], 303);
     }
     $conflict = $result['status'] === 'conflict';
     Yii::$app->response->statusCode = $conflict ? 409 : 422;
     if (!$conflict) $model['form'] = $fields + ['permissions'=>$permissions];
     $model['error'] = match ($result['status']) {
         'conflict' => 'Роль или её назначения изменились. Показаны актуальные данные. Проверьте их ещё раз.',
         'duplicate' => 'Такое название уже занято. Укажите другое.',
         default => 'Проверьте название, описание и выбранные права.',
     };
     return $model;
 }

 public function actionIndex(): string|\yii\web\Response
 {
     Yii::$app->response->headers->set('Cache-Control', 'no-store');
     $editor = null;
     $canManage = Yii::$app->user->can('access.superadminister');
     $modes = array_intersect(['create','edit','copy','archive'], array_keys(Yii::$app->request->queryParams));
     if ($modes) {
         $mode = reset($modes);
         $id = Yii::$app->request->get($mode);
         if (count($modes) !== 1 || !is_string($id) || ($mode === 'create' ? $id !== '0' : !filter_var($id, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]))) {
             throw new \yii\web\BadRequestHttpException();
         }
         $editor = $this->definition((int)Yii::$app->user->id, (int)$id, $mode);
         if ($editor instanceof \yii\web\Response) return $editor;
     } elseif (Yii::$app->request->isPost) throw new \yii\web\BadRequestHttpException();
     $directory = $editor ? ['roles'=>[]] : Yii::$app->localIdentity->roles();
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
         'editor' => $editor, 'canManage' => $canManage,
     ]);
 }
}
