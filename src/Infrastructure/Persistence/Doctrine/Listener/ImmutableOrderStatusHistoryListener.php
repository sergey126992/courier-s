<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Listener;

use App\Domain\Order\Exception\OrderStatusHistoryIsImmutable;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderStatusHistoryRecord;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * История статусов доступна только для добавления (FR-ORD-126).
 *
 * Запрет живёт в слушателе Doctrine, а не в репозитории: так его нельзя обойти
 * ни кодом, ни случайным обновлением сущности, загруженной в другом сценарии.
 */
#[AsDoctrineListener(event: Events::preUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
final class ImmutableOrderStatusHistoryListener
{
    public function preUpdate(PreUpdateEventArgs $args): void
    {
        if ($args->getObject() instanceof OrderStatusHistoryRecord) {
            throw OrderStatusHistoryIsImmutable::update();
        }
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        if ($args->getObject() instanceof OrderStatusHistoryRecord) {
            throw OrderStatusHistoryIsImmutable::delete();
        }
    }
}
