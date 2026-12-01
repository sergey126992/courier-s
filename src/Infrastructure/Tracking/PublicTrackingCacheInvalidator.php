<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\Workflow\Event\EnteredEvent;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Сброс кэша публичного трекинга при смене статуса заказа (FR-TRK-137).
 *
 * Слушатель висит на том же событии Workflow, что и публикация доменного
 * события: смена статуса сразу видна получателю по ссылке.
 */
#[AsEventListener(event: 'workflow.order.entered')]
final readonly class PublicTrackingCacheInvalidator
{
    public function __construct(
        private TagAwareCacheInterface $cache,
    ) {
    }

    /**
     * @param EnteredEvent<object> $event
     */
    public function __invoke(EnteredEvent $event): void
    {
        $subject = $event->getSubject();

        if (!$subject instanceof OrderRecord) {
            return;
        }

        $this->cache->invalidateTags(['tracking_order_'.$subject->trackingCode()]);
    }
}
