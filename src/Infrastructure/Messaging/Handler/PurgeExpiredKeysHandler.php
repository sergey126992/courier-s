<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Handler;

use App\Application\Messaging\Message\PurgeExpiredKeys;
use App\Infrastructure\Outbox\ExpiredRecordsPurger;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;

/**
 * Очистка истёкших технических записей (пункт 27 плана).
 */
#[AsMessageHandler]
final readonly class PurgeExpiredKeysHandler
{
    public function __construct(
        private ExpiredRecordsPurger $purger,
    ) {
    }

    public function __invoke(PurgeExpiredKeys $message): void
    {
        $this->purger->purge();
    }
}
