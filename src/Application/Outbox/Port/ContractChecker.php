<?php

declare(strict_types=1);

namespace App\Application\Outbox\Port;

/**
 * Проверка конверта события по контракту.
 *
 * Контракты лежат в каталоге, который монтируется только для чтения. Полная
 * сверка типов появится вместе с сервисом оповещений; сейчас проверяется
 * наличие контракта и обязательных полей конверта.
 */
interface ContractChecker
{
    /**
     * Код ошибки контракта или null, если конверт принят.
     *
     * @param array<string, mixed> $envelope
     */
    public function check(string $eventType, array $envelope): ?string;
}
