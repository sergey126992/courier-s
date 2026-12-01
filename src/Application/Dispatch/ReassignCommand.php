<?php

declare(strict_types=1);

namespace App\Application\Dispatch;

use App\Domain\Order\TransitionAuthor;

/**
 * Команда переназначения курьера (FR-DSP-138).
 */
final readonly class ReassignCommand
{
    public function __construct(
        public string $orderId,
        public ?string $courierId,
        public ?string $strategy,
        public TransitionAuthor $author,
        public ?string $reason = null,
    ) {
    }
}
