<?php

declare(strict_types=1);

namespace App\Domain\Security;

/**
 * Атрибуты прав доступа.
 *
 * Константы, а не магические строки: одинаковое имя используется в Voter'ах,
 * в `#[IsGranted]`, в Twig и в тестах. Домен не знает, как принимается
 * решение — он только перечисляет, о каком праве идёт речь.
 *
 * `ZONE_MANAGE` зарезервирован под справочник зон (этап географии):
 * соответствующего Voter'а пока нет.
 */
final class Permission
{
    public const string ORDER_VIEW = 'ORDER_VIEW';
    public const string ORDER_VIEW_ANY = 'ORDER_VIEW_ANY';
    public const string ORDER_CREATE = 'ORDER_CREATE';
    public const string ORDER_CANCEL = 'ORDER_CANCEL';

    public const string ASSIGNMENT_VIEW = 'ASSIGNMENT_VIEW';

    /**
     * Прохождение этапов назначения курьером (FR-DSP-141…150).
     */
    public const string ASSIGNMENT_STAGE_UPDATE = 'ASSIGNMENT_STAGE_UPDATE';
    public const string ASSIGNMENT_UPDATE = 'ASSIGNMENT_UPDATE';

    /**
     * Управление собственной сменой курьера (FR-DSP-101…106).
     */
    public const string SHIFT_MANAGE = 'SHIFT_MANAGE';

    public const string REPORT_VIEW = 'REPORT_VIEW';
    public const string ZONE_MANAGE = 'ZONE_MANAGE';

    public const string PROFILE_VIEW = 'PROFILE_VIEW';
    public const string PROFILE_EDIT = 'PROFILE_EDIT';

    public const string TRACKING_VIEW = 'TRACKING_VIEW';

    /**
     * Приём геоточек по своему назначению и heartbeat позиции (FR-TRK-101…114).
     */
    public const string TRACKING_POINT_CREATE = 'TRACKING_POINT_CREATE';
    public const string COURIER_LOCATION_UPDATE = 'COURIER_LOCATION_UPDATE';

    public const string ESTIMATE_CREATE = 'ESTIMATE_CREATE';

    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function all(): array
    {
        return [
            self::ORDER_VIEW,
            self::ORDER_VIEW_ANY,
            self::ORDER_CREATE,
            self::ORDER_CANCEL,
            self::ASSIGNMENT_VIEW,
            self::ASSIGNMENT_STAGE_UPDATE,
            self::ASSIGNMENT_UPDATE,
            self::SHIFT_MANAGE,
            self::REPORT_VIEW,
            self::ZONE_MANAGE,
            self::PROFILE_VIEW,
            self::PROFILE_EDIT,
            self::TRACKING_VIEW,
            self::TRACKING_POINT_CREATE,
            self::COURIER_LOCATION_UPDATE,
            self::ESTIMATE_CREATE,
        ];
    }
}
