<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow;

use App\Domain\Order\TransitionAuthor;

/**
 * Контекст текущего перехода статуса: кто, почему и когда меняет заказ.
 *
 * События guards в Symfony Workflow не несут контекст вызова, поэтому автор
 * перехода передаётся через этот объект: слой смены статуса открывает контекст
 * перед `apply()` и закрывает в `finally`. Пока контекст не открыт, переход
 * запрещён — «анонимных» смен статуса не бывает.
 */
final class OrderTransitionContext
{
    private ?TransitionAuthor $author = null;

    private ?string $reason = null;

    private ?\DateTimeImmutable $occurredAt = null;

    public function begin(TransitionAuthor $author, ?string $reason, \DateTimeImmutable $occurredAt): void
    {
        $this->author = $author;
        $this->reason = $reason;
        $this->occurredAt = $occurredAt;
    }

    public function end(): void
    {
        $this->author = null;
        $this->reason = null;
        $this->occurredAt = null;
    }

    public function isActive(): bool
    {
        return null !== $this->author && null !== $this->occurredAt;
    }

    public function author(): ?TransitionAuthor
    {
        return $this->author;
    }

    public function reason(): ?string
    {
        $reason = $this->reason;

        return null === $reason || '' === trim($reason) ? null : $reason;
    }

    public function occurredAt(): ?\DateTimeImmutable
    {
        return $this->occurredAt;
    }
}
