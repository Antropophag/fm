<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime\Controllers;

use FMonitor2\Workforce\MariaDbInstallerUtilization;
use FMonitor2\YiiRuntime\ReadOnlySession;
use FMonitor2\YiiRuntime\SearchSuggestions;
use FMonitor2\YiiRuntime\TableXlsx;
use Yii;
use yii\filters\AccessControl;
use yii\filters\VerbFilter;
use yii\web\BadRequestHttpException;
use yii\web\Response;

final class InstallerDirectoryController extends PilotController
{
    public $layout = false;

    public function behaviors(): array
    {
        return [
            'verbs' => ['class' => VerbFilter::class, 'actions' => ['index' => ['GET', 'HEAD']]],
            'access' => ['class' => AccessControl::class, 'rules' => [['allow' => true, 'roles' => ['@']]], 'denyCallback' => function (): void {
                Yii::$app->user->setReturnUrl(Yii::$app->request->url);
                Yii::$app->response->statusCode = 303;
                Yii::$app->response->headers->set('Location', '/pilot/login');
            }],
        ];
    }

    public function actionIndex(): string|Response
    {
        $filters = $this->filters();
        try {
            $identity=Yii::$app->user->identity;
            $csrf=Yii::$app->request->csrfToken;
            $actor=(int)Yii::$app->user->id;
            $canAdmin=Yii::$app->canonicalAccess->checkAccess($actor,'access.administer');
            $canControl=Yii::$app->canonicalAccess->checkAccess($actor,'construction_control.read');
            $canExportAssignments = Yii::$app->canonicalAccess->checkAccess($actor, 'installers.read')
                && Yii::$app->canonicalAccess->checkAccess($actor, 'assignment_order.original.read');
            ReadOnlySession::release();
            $directory = new MariaDbInstallerUtilization(
                Yii::$app->db,
                (string) (getenv('FMONITOR_PROCESS_TABLE_PREFIX') ?: ''),
                (string) (getenv('FMONITOR_LEGACY_TABLE_PREFIX') ?: ''),
            );
            if ($filters['export'] === 'assignments') {
                if (!$canExportAssignments) {
                    $response = Yii::$app->response;
                    $response->statusCode = 403;
                    return $response;
                }
                return $this->exportAssignments($directory, $filters, $actor);
            }
            $model = $directory->directory($filters, $actor);
            if((int)$model['summary']['total']===0)$model['rows']=[];
            if(SearchSuggestions::requested())return SearchSuggestions::response(mb_strlen($filters['q'])<2?[]:SearchSuggestions::employees($model['rows']));
            return $this->render('@app/app/YiiRuntime/Views/installers', $model + [
                'identity' => $identity,
                'canAdmin' => $canAdmin,
                'canControl' => $canControl,
                'canExportAssignments' => $canExportAssignments,
                'csrf' => $csrf,
            ]);
        } catch (\OutOfRangeException) {
            throw new BadRequestHttpException();
        } catch (\Throwable) {
            $response = Yii::$app->response;
            $response->statusCode = 503;
            $response->format = Response::FORMAT_RAW;
            $response->headers->set('Retry-After', '60');
            $response->content = "Сервис временно недоступен. Повторите попытку позже.\n";
            return $response;
        }
    }

    private function exportAssignments(MariaDbInstallerUtilization $directory, array $filters, int $actor): Response
    {
        $bytes = Yii::$app->db->transaction(static fn() => TableXlsx::bytes(
            'Действующие закрепления',
            ['Монтажник', 'Табельный номер', 'Рег. номер объекта', 'Адрес', '№ распоряжения', 'Дата закрепления', 'Форма труда'],
            self::exportRows($directory->directoryAssignments($filters, $actor))
        ));
        $response = Yii::$app->response->sendContentAsFile($bytes, 'installer-assignments.xlsx', [
            'mimeType' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
        $response->headers->set('Cache-Control', 'no-store');
        return $response;
    }

    private static function exportRows(iterable $assignments): iterable
    {
        foreach ($assignments as $assignment) {
            yield [
                $assignment['fio'], str_pad((string)$assignment['installer_tab_id'], 6, '0', STR_PAD_LEFT),
                $assignment['registration_number'], $assignment['address'], $assignment['order_number'],
                new \DateTimeImmutable($assignment['history_start']),
                match ($assignment['organization_form']) {
                    'individual' => 'Индивидуальная',
                    'brigade' => 'Бригадная',
                    default => null,
                },
            ];
        }
    }

    private function filters(): array
    {
        $raw = (string) ($_SERVER['QUERY_STRING'] ?? '');
        $values = ['q' => '', 'status' => '', 'availability' => '', 'current' => '', 'upcoming' => '', 'page' => '1', 'export' => ''];
        $seen = [];
        if ($raw !== '') {
            foreach (explode('&', $raw) as $part) {
                if ($part === '' || !str_contains($part, '=')) throw new BadRequestHttpException();
                [$encodedKey, $encodedValue] = explode('=', $part, 2);
                if (preg_match('/%(?![0-9A-Fa-f]{2})/', $part) === 1) throw new BadRequestHttpException();
                $key = rawurldecode($encodedKey);
                if (!array_key_exists($key, $values) || isset($seen[$key]) || str_contains($key, '[')) throw new BadRequestHttpException();
                $seen[$key] = true;
                $values[$key] = rawurldecode(str_replace('+', ' ', $encodedValue));
            }
        }
        $values['q'] = trim($values['q']);
        if (mb_strlen($values['q']) > 120
            || !in_array($values['export'], ['', 'assignments'], true)
            || !in_array($values['status'], ['', 'employed', 'dismissed'], true)
            || !in_array($values['availability'], ['', 'assigned', 'free'], true)
            || !in_array($values['current'], ['', 'present', 'absent'], true)
            || !in_array($values['upcoming'], ['', 'present', 'absent'], true)
            || preg_match('/^[1-9][0-9]*$/D', $values['page']) !== 1 || strlen($values['page']) > 18
        ) throw new BadRequestHttpException();
        $digits = preg_replace('/[^0-9]+/', '', $values['q']) ?? '';
        $digits = ltrim($digits, '0');
        return ['q' => $values['q'], 'tab' => $digits, 'status' => $values['status'], 'availability' => $values['availability'], 'current' => $values['current'], 'upcoming' => $values['upcoming'], 'page' => (int) $values['page'], 'export' => $values['export']];
    }
}
