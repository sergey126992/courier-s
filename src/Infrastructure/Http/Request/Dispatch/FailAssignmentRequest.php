<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Dispatch;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Причина неудачной попытки доставки (FR-DSP-148).
 *
 * Перечень причин закрыт доменом; комментарий необязателен и попадает в
 * историю статусов заказа вместе с причиной.
 */
final readonly class FailAssignmentRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'error.failure_reason.required')]
        #[Assert\Choice(callback: [\App\Infrastructure\Http\Request\Common\ChoiceValues::class, 'failureReasons'], message: 'error.failure_reason.choice')]
        public ?string $reason = null,
        #[Assert\Length(max: 500, maxMessage: 'error.failure_comment.length')]
        public ?string $comment = null,
    ) {
    }
}
