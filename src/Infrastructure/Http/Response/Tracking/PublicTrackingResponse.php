<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Tracking;

use App\Application\Tracking\PublicTrackingView;

/**
 * Публичный ответ трекинга (FR-TRK-134).
 *
 * Белый список полей: статус с подписью, срок, район, время обновления.
 * Ни адреса, ни координат, ни цены, ни номера заказа в ответе нет.
 */
final class PublicTrackingResponse
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function one(PublicTrackingView $view): array
    {
        return [
            'data' => [
                'status' => $view->status->value,
                'status_label' => $view->statusLabel,
                'eta_minutes' => $view->etaMinutes,
                'eta_at' => $view->etaAt?->format(\DATE_ATOM),
                'district' => $view->district,
                'updated_at' => $view->updatedAt->format(\DATE_ATOM),
            ],
        ];
    }
}
