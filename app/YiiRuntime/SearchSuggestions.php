<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime;

use Yii;
use yii\web\Response;

final class SearchSuggestions
{
    public static function requested(): bool
    {
        Yii::$app->response->headers->set('Vary', 'X-FMonitor-Search');
        return Yii::$app->request->isGet && Yii::$app->request->headers->get('X-FMonitor-Search') === '1';
    }

    public static function response(array $suggestions): Response
    {
        $unique = [];
        foreach ($suggestions as $suggestion) {
            $value = trim((string) ($suggestion['value'] ?? ''));
            $label = trim((string) ($suggestion['label'] ?? ''));
            if ($value === '' || $label === '' || isset($unique[$value])) continue;
            $unique[$value] = ['value' => $value, 'label' => $label];
            if (count($unique) === 10) break;
        }
        $response = Yii::$app->response;
        $response->format = Response::FORMAT_JSON;
        $response->data = ['suggestions' => array_values($unique)];
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('Vary', 'X-FMonitor-Search');
        return $response;
    }

    public static function objects(array $rows, ?int $useObjectIdAbove = null): array
    {
        $suggestions = [];
        foreach ($rows as $row) {
            $registration = trim((string) ($row['registrationNumber'] ?? $row['regnumber'] ?? ''));
            $address = trim((string) ($row['address'] ?? ''));
            $entrance = trim((string) ($row['entrance'] ?? ''));
            $label = implode(' · ', array_filter([$registration, $address, $entrance === '' ? '' : 'подъезд '.$entrance]));
            $value = $registration !== '' ? $registration : $address;
            // Only opt in where ID search is supported. Truncating a house number changes the match.
            if ($useObjectIdAbove !== null && mb_strlen($value) > $useObjectIdAbove) {
                $value = (string) $row['id'];
            }
            $suggestions[] = ['value' => $value, 'label' => $label];
        }
        return $suggestions;
    }

    public static function employees(array $rows): array
    {
        $suggestions = [];
        foreach ($rows as $row) {
            $name = trim((string) ($row['fio'] ?? $row['name'] ?? ''));
            $tab = trim((string) ($row['installer_tab_id'] ?? $row['tabNumber'] ?? ''));
            $suggestions[] = ['value' => $name !== '' ? $name : $tab, 'label' => $name.($tab === '' ? '' : ' · таб. '.$tab)];
        }
        return $suggestions;
    }
}
