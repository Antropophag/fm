<?php

declare(strict_types=1);

namespace FMonitor2\YiiRuntime;

final class RolePermissionLabels
{
    private const GROUPS = [
        'Объекты монтажа' => [
            'objects.read' => 'Просмотр объектов монтажа',
            'objects.details.edit' => 'Изменение данных объекта',
            'installers.read' => 'Просмотр справочника монтажников',
            'erp.factory_number.reconcile' => 'Сверка заводских номеров с 1С',
        ],
        'Распоряжения и открытие работ' => [
            'assignment_order_artifact.read' => 'Просмотр документов распоряжения',
            'assignment_order.composition.select' => 'Выбор состава исполнителей',
            'assignment_order.prepare' => 'Формирование распоряжения',
            'assignment_order.confirm_registration' => 'Подтверждение регистрации распоряжения в 1С ДО',
            'assignment_order.original.read' => 'Просмотр подписанного оригинала',
            'assignment_order.original.upload' => 'Загрузка подписанного оригинала',
            'assignment_order.original.correct' => 'Исправление подписанного оригинала',
            'assignment_order.composition.apply' => 'Применение состава исполнителей по распоряжению',
            'control_engineer.assign' => 'Назначение инженера строительного контроля',
            'installation.open' => 'Открытие монтажных работ',
        ],
        'Строительный контроль' => [
            'construction_control.read' => 'Просмотр раздела строительного контроля',
            'construction_control_engineer' => 'Работа инженером строительного контроля',
            'inspection.schedule' => 'Планирование инспекций',
            'checklist.read' => 'Просмотр чек-листов',
            'checklist.edit' => 'Ведение чек-листов',
            'inspection.item.complete' => 'Отметка о выполнении пункта чек-листа',
            'inspection.photo.revoke' => 'Отзыв фотографии инспекции',
        ],
        'Сроки и закрытие работ' => [
            'deadline_certificate.read' => 'Просмотр справок о переносе срока монтажа',
            'deadline_certificate.write' => 'Оформление справок о переносе срока монтажа',
            'installation.completion.pto.record' => 'Регистрация акта ПТО',
            'installation.completion.pto.correct' => 'Исправление данных акта ПТО',
            'installation.completion.declaration.record' => 'Регистрация декларации',
            'installation.completion.declaration.correct' => 'Исправление данных декларации',
        ],
        'Расчёты и контроль' => [
            'otiz.manage' => 'Управление расчётами ОТиЗ',
            'composition_mismatch.produce' => 'Фиксация расхождений в составе исполнителей',
            'management.read' => 'Просмотр управленческого контроля',
        ],
        'Администрирование' => [
            'access.administer' => 'Управление пользователями и ролями',
            'access.superadminister' => 'Управление привилегированными ролями',
            'access.audit.read' => 'Просмотр журнала доступа',
        ],
    ];

    public static function choices(array $allowed): array
    {
        $result = [];
        foreach (self::GROUPS as $title => $labels) {
            $options = array_intersect_key($labels, array_fill_keys($allowed, true));
            if ($options) $result[$title] = $options;
        }
        return $result;
    }

    /**
     * @param list<string> $permissions
     * @return array<string, list<string>>
     */
    public static function groups(array $permissions): array
    {
        $remaining = array_fill_keys($permissions, true);
        $groups = [];
        foreach (self::GROUPS as $group => $labels) {
            foreach ($labels as $key => $label) {
                if (isset($remaining[$key])) {
                    $groups[$group][] = $label;
                    unset($remaining[$key]);
                }
            }
        }
        if ($remaining !== []) {
            $groups['Прочее'] = array_fill(0, count($remaining), 'Дополнительное полномочие');
        }
        return $groups;
    }
}
