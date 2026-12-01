<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Tracking;

use App\Application\Tracking\OrderTrackingView;
use App\Application\Tracking\TrackingPointView;

/**
 * Ответ внутреннего трекинга (ЧТЗ 8.5).
 *
 * Зафиксированный ETA и пересчитанный остаток — разные поля: срок,
 * обещанный клиенту, не переписывается (FR-TRK-125).
 */
final class OrderTrackingResponse
{
    private function __construct()
    {
    }

    /**
     * @param array{next: string|null, prev: string|null} $links
     *
     * @return array<string, mixed>
     */
    public static function one(OrderTrackingView $view, array $links): array
    {
        return [
            'data' => [
                'order' => [
                    'number' => $view->orderNumber,
                    'status' => $view->status->value,
                ],
                'eta_minutes' => $view->etaMinutes,
                'eta_at' => $view->etaAt->format(\DATE_ATOM),
                'remaining_eta_minutes' => $view->remainingEtaMinutes,
                'eta_source' => $view->etaSource,
                'last_position' => null === $view->lastPosition ? null : [
                    'latitude' => $view->lastPosition->coordinates->latitude(),
                    'longitude' => $view->lastPosition->coordinates->longitude(),
                    'recorded_at' => $view->lastPosition->recordedAt->format(\DATE_ATOM),
                ],
                'points' => array_map(
                    static fn (TrackingPointView $point): array => [
                        'latitude' => $point->latitude,
                        'longitude' => $point->longitude,
                        'recorded_at' => $point->recordedAt->format(\DATE_ATOM),
                        'source' => $point->source->value,
                    ],
                    $view->points,
                ),
                'pagination' => [
                    'per_page' => \count($view->points),
                    'has_more' => $view->hasMore,
                    'next' => $links['next'],
                    'prev' => $links['prev'],
                ],
            ],
        ];
    }
}
