<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\InspectionEvidence\ActivityJournalAccess;
use FMonitor2\InspectionEvidence\ActivityJournalFilters;
use FMonitor2\InspectionEvidence\ActivityJournalPhotoContent;
use FMonitor2\InspectionEvidence\MariaDbInspectionActivityJournal;
use FMonitor2\Runtime\SafeRuntimeFailure;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\ForbiddenHttpException;
use yii\web\NotFoundHttpException;
use yii\web\Response;

final class ActivityJournalController extends PilotController
{
    public $layout = false;

    public function behaviors(): array
    {
        return [
            'access'=>['class'=>AccessControl::class, 'rules'=>[[
                'allow'=>true, 'roles'=>['@'],
                'matchCallback'=>fn(): bool => ActivityJournalAccess::allows(Yii::$app->canonicalAccess, (int)Yii::$app->user->id),
            ]], 'denyCallback'=>function (): void {
                if (Yii::$app->user->isGuest) {
                    Yii::$app->user->setReturnUrl(Yii::$app->request->url);
                    Yii::$app->response->statusCode = 303;
                    Yii::$app->response->headers->set('Location', '/pilot/login');
                } else throw new ForbiddenHttpException();
            }],
            'verbs'=>['class'=>VerbFilter::class, 'actions'=>['index'=>['GET','HEAD'], 'object'=>['GET','HEAD'], 'photo'=>['GET','HEAD']]],
        ];
    }

    public function actionIndex(): string { return $this->page(null); }
    public function actionObject(string $id): string { return $this->page($this->id($id)); }

    public function actionPhoto(string $id, string $photoId): Response
    {
        $object = $this->id($id);
        $photo = $this->id($photoId);
        $variant = Yii::$app->request->get('variant');
        if ($variant !== null && $variant !== 'thumbnail') throw new NotFoundHttpException();
        Yii::$app->response->headers->set('Cache-Control', 'private, no-store');
        try {
            $metadata = $this->owner()->photo($object, $photo);
            if ($metadata === null) throw new \OutOfBoundsException();
            $content = $this->photos()->read($metadata, $variant === 'thumbnail');
        } catch (\DomainException) { throw new ForbiddenHttpException();
        } catch (\OutOfBoundsException) { throw new NotFoundHttpException('Фото недоступно.');
        } catch (\Throwable $error) {
            $this->unavailable($error);
            Yii::$app->response->format = Response::FORMAT_RAW;
            Yii::$app->response->headers->set('Content-Type', 'text/plain; charset=UTF-8');
            Yii::$app->response->content = 'Фото временно недоступно.';
            return Yii::$app->response;
        }
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_RAW;
        $response->headers->set('Content-Type', $content['mime']);
        $response->headers->set('Content-Length', (string)strlen($content['bytes']));
        $response->headers->set('Content-Disposition', 'inline; filename="inspection-photo.'.(['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$content['mime']]).'"');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Content-Security-Policy', "default-src 'none'; sandbox");
        $response->content = $content['bytes'];
        return $response;
    }

    private function page(?int $objectId): string
    {
        Yii::$app->response->headers->set('Cache-Control', 'private, no-store');
        $filters = new ActivityJournalFilters(Yii::$app->request->queryParams);
        $data = ['rows'=>[], 'authors'=>[], 'object'=>null, 'total'=>0, 'page'=>1, 'pages'=>1];
        $available = true;
        if ($filters->errors !== []) Yii::$app->response->statusCode = 400;
        else {
            try {
                $data = $this->owner()->read($filters, ActivityJournalFilters::page(Yii::$app->request->get('page')), $objectId);
                $photos = $this->photos();
                $prepare = static function (array $event) use ($photos): array {
                    $event['photo_available'] = $photos->available($event['photo_metadata']);
                    unset($event['photo_metadata']);
                    return $event;
                };
                foreach ($data['rows'] as &$row) {
                    if ($objectId !== null) $row = $prepare($row);
                    else foreach (['checklist','photo'] as $kind) if ($row[$kind] !== null) $row[$kind] = $prepare($row[$kind]);
                }
                unset($row);
            } catch (\DomainException) { throw new ForbiddenHttpException();
            } catch (\OutOfBoundsException) { throw new NotFoundHttpException();
            } catch (\Throwable $error) { $available = false; $this->unavailable($error); }
        }
        return $this->render('@app/app/YiiRuntime/Views/activity-journal', [
            'identity'=>Yii::$app->user->identity, 'filters'=>$filters, 'data'=>$data,
            'objectId'=>$objectId, 'available'=>$available,
            'listPage'=>ActivityJournalFilters::page(Yii::$app->request->get('list_page')),
        ]);
    }

    private function owner(): MariaDbInspectionActivityJournal
    {
        return new MariaDbInspectionActivityJournal(Yii::$app->db, (string)getenv('FMONITOR_PROCESS_TABLE_PREFIX'), (string)getenv('FMONITOR_LEGACY_TABLE_PREFIX'), Yii::$app->canonicalAccess, (int)Yii::$app->user->id);
    }

    private function photos(): ActivityJournalPhotoContent
    {
        return new ActivityJournalPhotoContent((string)(getenv('FMONITOR_ARTIFACT_STORAGE_ROOT') ?: getenv('FMONITOR_DEMO_PRIVATE_ROOT')));
    }

    private function id(string $id): int
    {
        if (preg_match('/^[1-9][0-9]{0,17}$/D', $id) !== 1) throw new NotFoundHttpException();
        return (int)$id;
    }

    private function unavailable(\Throwable $error): void
    {
        Yii::$app->response->statusCode = 503;
        Yii::$app->response->headers->set('X-FMonitor-Error-ID', SafeRuntimeFailure::report($error, 'activity_journal'));
    }
}
