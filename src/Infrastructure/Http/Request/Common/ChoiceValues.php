<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Common;

use App\Domain\Dispatch\FailureReason;
use App\Domain\Dispatch\SelectionStrategyKey;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Order\OrderStatus;

/**
 * Допустимые значения полей запроса — из перечислений домена.
 *
 * Ограничения валидации ссылаются на эти методы, поэтому список значений
 * нельзя «забыть» обновить при добавлении нового статуса или транспорта.
 */
final class ChoiceValues
{
    private function __construct()
    {
    }

    /**
     * @return list<string>
     */
    public static function transportTypes(): array
    {
        return array_map(static fn (TransportType $type): string => $type->value, TransportType::cases());
    }

    /**
     * @return list<string>
     */
    public static function lightTransportKinds(): array
    {
        return array_map(static fn (LightTransportKind $kind): string => $kind->value, LightTransportKind::cases());
    }

    /**
     * @return list<string>
     */
    public static function orderStatuses(): array
    {
        return array_map(static fn (OrderStatus $status): string => $status->value, OrderStatus::cases());
    }

    /**
     * Причины неудачной попытки доставки (FR-DSP-148).
     *
     * @return list<string>
     */
    public static function failureReasons(): array
    {
        return array_map(static fn (FailureReason $reason): string => $reason->value, FailureReason::cases());
    }

    /**
     * Правила подбора курьера (пункт 20 плана).
     *
     * @return list<string>
     */
    public static function selectionStrategies(): array
    {
        return SelectionStrategyKey::all();
    }
}
