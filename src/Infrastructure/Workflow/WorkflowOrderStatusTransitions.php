<?php

declare(strict_types=1);

namespace App\Infrastructure\Workflow;

use App\Application\Order\Port\OrderStatusTransitions;
use App\Domain\Order\Exception\OrderNotFound;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\StatusTransition;
use App\Domain\Order\TransitionAuthor;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use App\Infrastructure\Persistence\Doctrine\Mapper\Order\OrderMapper;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Uid\Uuid;
use Symfony\Component\Workflow\Exception\NotEnabledTransitionException;
use Symfony\Component\Workflow\WorkflowInterface;

/**
 * Смена статуса заказа через Workflow.
 *
 * Порядок шагов важен:
 * 1) домен проверяет пару статусов и бросает доменное исключение (FR-ORD-123);
 * 2) Workflow проверяет конфигурацию и guards — роль и владение (ЧТЗ 5.2);
 * 3) только после успешного перехода слушатели пишут историю и событие.
 *
 * Транзакцию открывает сценарий: здесь выполняется лишь синхронизация
 * единицы работы (`flush`), а коммит остаётся за вызывающим слоем.
 */
final readonly class WorkflowOrderStatusTransitions implements OrderStatusTransitions
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderMapper $mapper,
        private OrderTransitionContext $context,
        #[Target('state_machine.order')]
        private WorkflowInterface $orderWorkflow,
        private ClockInterface $clock,
    ) {
    }

    public function apply(
        string $orderId,
        OrderStatus $target,
        TransitionAuthor $author,
        ?string $reason = null,
    ): StatusTransition {
        $record = $this->findRecord($orderId);

        if (null === $record) {
            throw OrderNotFound::withId($orderId);
        }

        // 1. Доменный инвариант: недопустимая пара — доменное исключение.
        $order = $this->mapper->toDomain($record);
        $transition = $order->transitionTo($target, $this->clock->now(), $reason);

        // 2. Конфигурация Workflow и guards (роль, владение, порядок этапов).
        $this->context->begin($author, $reason, $transition->occurredAt());

        try {
            $this->orderWorkflow->apply($record, $this->transitionName($record->status(), $target));
        } catch (NotEnabledTransitionException $exception) {
            throw new AccessDeniedException('Переход статуса запрещён правилами роли и владения.', $exception);
        } finally {
            $this->context->end();
        }

        if (OrderStatus::Cancelled === $target) {
            $record->markCancelled($transition->occurredAt());
        }

        // Слушатели Workflow уже добавили запись истории и событие: фиксируем пачку.
        $this->entityManager->flush();

        return $transition;
    }

    /**
     * Имя перехода в конфигурации: единственный переход, ведущий в целевой
     * статус из текущего места.
     */
    private function transitionName(OrderStatus $from, OrderStatus $to): string
    {
        foreach ($this->orderWorkflow->getDefinition()->getTransitions() as $transition) {
            if ($transition->getTos() === [$to->value] && \in_array($from->value, $transition->getFroms(), true)) {
                return $transition->getName();
            }
        }

        throw new \LogicException(\sprintf('В конфигурации Workflow нет перехода «%s» → «%s».', $from->value, $to->value));
    }

    private function findRecord(string $orderId): ?OrderRecord
    {
        if (!Uuid::isValid($orderId)) {
            return null;
        }

        $record = $this->entityManager->getRepository(OrderRecord::class)->find(Uuid::fromString($orderId));

        return $record instanceof OrderRecord ? $record : null;
    }
}
