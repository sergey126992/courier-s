<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Response\Tracking;

/**
 * Ответ 202 на приём геоточки и heartbeat (ЧТЗ 8.4).
 *
 * Запись принята, пересчёт трекинга выполняет чтение: ответ не ждёт расчётов.
 */
final class PointAcceptedResponse
{
    private function __construct()
    {
    }

    /**
     * @return array<string, mixed>
     */
    public static function accepted(\DateTimeImmutable $recordedAt): array
    {
        return [
            'data' => [
                'accepted' => true,
                'recorded_at' => $recordedAt->format(\DATE_ATOM),
            ],
        ];
    }
}
