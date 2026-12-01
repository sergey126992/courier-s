<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Dispatch;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Параметры списка назначений курьера (FR-DSP-146).
 */
final readonly class AssignmentListQuery
{
    public function __construct(
        public ?string $cursor = null,
        #[Assert\Range(min: 1, max: 100, notInRangeMessage: 'error.limit.range')]
        public ?int $limit = null,
    ) {
    }
}
