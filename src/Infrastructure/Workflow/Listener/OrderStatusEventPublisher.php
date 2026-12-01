<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow\Listener;

use App\Domain\Order\Event\OrderStatusChanged;
use App\Domain\Order\OrderStatus;
use App\Domain\Shared\DomainEventDispatcher;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Workflow\OrderTransitionContext;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\EnteredEvent;
use Symfony\Component\Workflow\Transition;

/**
 * Публикация доменного события после успешного перехода.
 *
 * Событие уходит в порт `DomainEventDispatcher`: домен и сценарии не знают,
 * доставляется ли оно в память или в журнал Outbox (пункт 26).
 */
#[AsEventListener(event: 'workflow.order.entered')]
final readonly class OrderStatusEventPublisher
{
    public function __construct(
        private DomainEventDispatcher $events,
        private OrderTransitionContext $context,
    ) {
    }

    /**
     * @param EnteredEvent<object> $event
     */
    public function __invoke(EnteredEvent $event): void
    {
        $subject = $event->getSubject();
        $transition = $event->getTransition();
        $occurredAt = $this->context->occurredAt();

        if (!$subject instanceof OrderRecord || null === $occurredAt || !$transition instanceof Transition) {
            return;
        }

        $froms = $transition->getFroms();
        $tos = $transition->getTos();

        $this->events->dispatch(new OrderStatusChanged(
            $subject->id()->toRfc4122(),
            [] === $froms ? null : OrderStatus::from($froms[0]),
            [] === $tos ? $subject->status() : OrderStatus::from($tos[0]),
            $occurredAt,
            $this->context->author()?->actorId(),
        ));
    }
}
