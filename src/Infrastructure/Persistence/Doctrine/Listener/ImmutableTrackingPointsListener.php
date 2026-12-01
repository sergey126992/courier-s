<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Listener;

use App\Domain\Tracking\Exception\TrackingPointsAreImmutable;
use App\Infrastructure\Persistence\Doctrine\Entity\Tracking\TrackingPointRecord;
use Doctrine\Bundle\DoctrineBundle\Attribute\AsDoctrineListener;
use Doctrine\ORM\Event\PreRemoveEventArgs;
use Doctrine\ORM\Event\PreUpdateEventArgs;
use Doctrine\ORM\Events;

/**
 * Запрет изменения и удаления геоточек на уровне правила (FR-TRK-102).
 *
 * Триггер в базе держит запрет независимо от кода, а слушатель не даёт даже
 * отправить такой UPDATE/DELETE и объясняет причину до обращения к базе.
 */
#[AsDoctrineListener(event: Events::preUpdate)]
#[AsDoctrineListener(event: Events::preRemove)]
final class ImmutableTrackingPointsListener
{
    public function preUpdate(PreUpdateEventArgs $args): void
    {
        if ($args->getObject() instanceof TrackingPointRecord) {
            throw TrackingPointsAreImmutable::updateBlocked($args->getObject()->id()->toRfc4122());
        }
    }

    public function preRemove(PreRemoveEventArgs $args): void
    {
        if ($args->getObject() instanceof TrackingPointRecord) {
            throw TrackingPointsAreImmutable::deleteBlocked($args->getObject()->id()->toRfc4122());
        }
    }
}
