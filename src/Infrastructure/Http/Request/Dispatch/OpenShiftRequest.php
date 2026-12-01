<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Dispatch;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Запрос на открытие смены курьера (ЧТЗ 8.1).
 *
 * Зона необязательна: пустая означает «работаю по всем зонам». Момент начала
 * тоже необязателен — по умолчанию берётся время приложения.
 */
final readonly class OpenShiftRequest
{
    public function __construct(
        #[Assert\Length(max: 32, maxMessage: 'error.zone.length')]
        public ?string $zone = null,
        public ?string $started_at = null,
    ) {
    }

    /**
     * Начало смены — ISO 8601 с офсетом или без.
     */
    #[Assert\Callback]
    public function validateStartedAt(ExecutionContextInterface $context): void
    {
        if (null === $this->started_at) {
            return;
        }

        try {
            new \DateTimeImmutable($this->started_at);
        } catch (\Exception) {
            $context->buildViolation('error.started_at.format')
                ->atPath('started_at')
                ->addViolation();
        }
    }
}
