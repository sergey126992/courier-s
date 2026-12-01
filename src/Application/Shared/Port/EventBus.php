<?php

declare(strict_types=1);

namespace App\Application\Shared\Port;

/**
 * Порт публикации конверта события во внешнюю шину (FR-NTF-2xx).
 *
 * Реальный транспорт (Redis Streams) появится вместе с сервисом оповещений;
 * до тех пор используется заглушка, а контракт остаётся неизменным.
 */
interface EventBus
{
    /**
     * @param array<string, mixed> $envelope конверт события вместе с payload
     */
    public function publish(string $stream, array $envelope): void;
}
