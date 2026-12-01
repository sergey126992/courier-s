<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow\Listener;

use App\Domain\Order\OrderStatus;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderStatusHistoryRecord;
use App\Infrastructure\Workflow\OrderTransitionContext;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Event\EnteredEvent;
use Symfony\Component\Workflow\Transition;

/**
 * Запись истории статусов после успешного перехода (FR-ORD-125).
 *
 * Слушатель работает на событии «вошли в место»: оно возникает только после
 * того, как переход разрешён конфигурацией и guards. Время, автор и причина
 * берутся из контекста перехода — один момент времени на переход и на историю.
 */
#[AsEventListener(event: 'workflow.order.entered')]
final readonly class OrderStatusHistoryListener
{
    public function __construct(
        private EntityManagerInterface $entityManager,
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

        $authorId = $this->context->author()?->actorId();
        $author = null !== $authorId && Uuid::isValid($authorId)
            ? $this->entityManager->getReference(UserRecord::class, Uuid::fromString($authorId))
            : null;

        $this->entityManager->persist(new OrderStatusHistoryRecord(
            Uuid::v7(),
            $subject,
            self::place($transition->getFroms()),
            self::place($transition->getTos()) ?? $subject->status(),
            $author,
            $occurredAt,
            $this->context->reason(),
        ));
    }

    /**
     * @param array<int, string> $places
     */
    private static function place(array $places): ?OrderStatus
    {
        return [] === $places ? null : OrderStatus::from($places[0]);
    }
}
