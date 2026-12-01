<?php

declare(strict_types=1);

namespace App\Application\Tracking\Port;

/**
 * Порт выдачи подписанной публичной ссылки (FR-TRK-131…133).
 *
 * Подпись и срок жизни — деталь инфраструктуры: сценарий просит ссылку на
 * заказ, а не знает, чем именно она подписана.
 */
interface TrackingLinkIssuer
{
    /**
     * @return array{url: string, expires_at: \DateTimeImmutable}
     */
    public function issue(string $trackingCode, \DateTimeImmutable $now): array;

    /**
     * Проверка подписи и срока. Выполняется до чтения данных (FR-TRK-135).
     */
    public function verify(string $trackingCode, string $expires, string $hash): bool;
}
