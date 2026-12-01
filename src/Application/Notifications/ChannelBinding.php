<?php

declare(strict_types=1);

namespace App\Application\Notifications;

/**
 * Привязка канала получателя: канал, статус и моменты времени без адреса.
 */
final readonly class ChannelBinding
{
    public function __construct(
        public string $channel,
        public string $status,
        public ?string $verifiedAt = null,
        public ?string $revokedAt = null,
    ) {
    }
}
