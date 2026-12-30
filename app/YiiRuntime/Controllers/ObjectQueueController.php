<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\YiiRuntime\InstallationProcessFactory;
use FMonitor2\YiiRuntime\SearchSuggestions;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\ForbiddenHttpException;
use yii\web\Response;
use yii\web\UnprocessableEntityHttpException;

final class ObjectQueueController extends PilotController
{
    public $layout = false;

    public function behaviors(): array
    {
        return [
            'access' => [
                'class' => AccessControl::class,
                'rules' => [['allow' => true, 'roles' => ['@']]],
                'denyCallback' => function (): void {
                    Yii::$app->user->setReturnUrl(Yii::$app->request->url);
                    Yii::$app->response->statusCode = 303;
                    Yii::$app->response->headers->set('Location', '/pilot/login');
                },
            ],
            'verbs' => ['class' => VerbFilter::class, 'actions' => [
                'index' => ['GET', 'HEAD'],
                'schedule' => ['POST'],
            ]],
        ];
    }

    public function actionIndex(): string|Response
    {
        $request = Yii::$app->request;
        $query = $request->get('q', '');
        $status = $request->get('status', '');
        $page = $request->get('page', '1');
        $chart = $request->get('chart', '');
        $bucket = $request->get('bucket', '');
        $raw = $request->queryString;
        if (!is_string($query) || !is_string($status) || !is_string($page)
            || !is_string($chart) || !is_string($bucket)
            || filter_var($page, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            throw new \RuntimeException('Queue unavailable.');
        }
        preg_match_all('/(?:^|&)([^=&]+)/', $raw, $matches);
        $keys=array_map('rawurldecode',$matches[1]);$allowed=['q','status','page','chart','bucket','inspectionScheduled'];
        if (array_diff($keys,$allowed)!==[] || count($keys)!==count(array_unique($keys))
            || (($chart==='') !== ($bucket==='')) || ($chart!=='' && $status!=='')) throw new BadRequestHttpException();
        $cutoff = (new \DateTimeImmutable((string)(getenv('FMONITOR_NOW') ?: 'now')))->setTimezone(new \DateTimeZone('Europe/Moscow'))->format('Y-m-d');
        try {
            $result = $this->queue()->read((int) Yii::$app->user->id, $query, $status, (int) $page, 50, $chart, $bucket, $cutoff);
        } catch (\DomainException) {
            throw new ForbiddenHttpException();
        } catch (\RuntimeException $error) {
            if ($chart !== '') throw new BadRequestHttpException();
            throw $error;
        }
        if (SearchSuggestions::requested()) return SearchSuggestions::response(mb_strlen(trim($query)) < 2 ? [] : SearchSuggestions::objects($result['objects'], useObjectIdAbove: 120));
        $candidate = $request->get('inspectionScheduled', '');
        $notice = is_string($candidate) && self::validDate($candidate) ? $candidate : '';
        return $this->render('@app/app/YiiRuntime/Views/objects', $result + [
            'identity' => Yii::$app->user->identity,
            'canSchedule' => Yii::$app->canonicalAccess->checkAccess(
                (int) Yii::$app->user->id,
                'inspection.schedule',
            ),
            'notice' => $notice,
            'today' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Moscow')))->format('Y-m-d'),
        ]);
    }

    public function actionSchedule(int $id): Response
    {
        $date = Yii::$app->request->post('inspectionDate', '');
        if (!is_string($date)) {
            throw new BadRequestHttpException();
        }
        $result = $this->planning()->scheduleInspection((int) Yii::$app->user->id, $id, $date);
        if ($result['status'] === 'access_denied') {
            throw new ForbiddenHttpException();
        }
        if ($result['status'] === 'invalid_date') {
            throw new UnprocessableEntityHttpException();
        }
        if ($result['status'] === 'ineligible') {
            $response = Yii::$app->response;
            $response->statusCode = 409;
            $response->content = "Объект недоступен для планирования.\n";
            return $response;
        }
        $response = Yii::$app->response;
        $response->statusCode = 303;
        $response->headers->set('Location', '/pilot/objects?inspectionScheduled=' . rawurlencode($date));
        return $response;
    }

    private function queue(): object
    {
        return InstallationProcessFactory::queue(Yii::$app->db, $this->prefix(), $this->legacyPrefix());
    }

    private function planning(): object
    {
        return InstallationProcessFactory::planning(Yii::$app->db, $this->prefix());
    }

    private function prefix(): string
    {
        return (string) (getenv('FMONITOR_PROCESS_TABLE_PREFIX') ?: '');
    }

    private function legacyPrefix(): string
    {
        return (string) (getenv('FMONITOR_LEGACY_TABLE_PREFIX') ?: '');
    }

    private static function validDate(string $value): bool
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone('Europe/Moscow'));
        return $date !== false && $date->format('Y-m-d') === $value;
    }
}
