<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow\Guard;

use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Workflow\OrderTransitionContext;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\GuardEvent;

/**
 * Права на переход статуса: кто и в какой роли может его выполнить (ЧТЗ 5.2).
 *
 * Guard только блокирует переход: перевод блокировки в HTTP-ответ —
 * ответственность вызывающего слоя. Владелец проверяется по отправителю
 * заказа; проверка «курьер — только назначенные ему этапы» появится вместе
 * с назначениями (M5), пока роль курьера ограничена этапами исполнения.
 */
#[AsEventListener(event: 'workflow.order.guard')]
final readonly class OrderTransitionRoleGuard
{
    /**
     * Роли, которым доступен переход.
     *
     * @var array<string, list<Role>>
     */
    private const TRANSITION_ROLES = [
        'assign' => [Role::Dispatcher, Role::Admin],
        'cancel' => [Role::Sender, Role::Dispatcher, Role::Admin],
        'accept' => [Role::Courier, Role::Admin],
        'pick_up' => [Role::Courier, Role::Admin],
        'deliver' => [Role::Courier, Role::Admin],
        'fail' => [Role::Courier, Role::Admin],
        'close' => [Role::Admin],
        'reopen' => [Role::Dispatcher, Role::Admin],
    ];

    public function __construct(
        private OrderTransitionContext $context,
    ) {
    }

    /**
     * @param GuardEvent<object> $event
     */
    public function __invoke(GuardEvent $event): void
    {
        $subject = $event->getSubject();

        if (!$subject instanceof OrderRecord) {
            return;
        }

        $transition = (string) $event->getTransition()->getName();
        $author = $this->context->isActive() ? $this->context->author() : null;

        if (null === $author) {
            $event->setBlocked(true, 'Переход статуса требует автора.');

            return;
        }

        if (!\in_array($author->role(), self::TRANSITION_ROLES[$transition] ?? [], true)) {
            $event->setBlocked(true, \sprintf('Роль «%s» не может выполнить переход «%s».', $author->role()->value, $transition));

            return;
        }

        // Отправитель распоряжается только своими заказами (FR-ORD-128, FR-ORD-131).
        if (Role::Sender === $author->role() && $subject->sender()->id()->toRfc4122() !== $author->actorId()) {
            $event->setBlocked(true, 'Отправитель может отменить только свой заказ.');
        }
    }
}
