<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\PositionCacheInvalidator;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Сброс кэша позиции по тегам (FR-TRK-116).
 *
 * Теги совпадают с теми, что ставит CachedPositionStore: одна новая точка
 * инвалидирует позицию назначения, заказа и курьера, не затрагивая остальные.
 */
final readonly class TagAwarePositionCacheInvalidator implements PositionCacheInvalidator
{
    public function __construct(
        private TagAwareCacheInterface $cache,
    ) {
    }

    public function invalidate(string $orderId, string $courierId, string $assignmentId): void
    {
        $this->cache->invalidateTags(['order_'.$orderId, 'courier_'.$courierId, 'assignment_'.$assignmentId]);
    }

    public function invalidateCourier(string $courierId): void
    {
        $this->cache->invalidateTags(['courier_'.$courierId]);
    }
}
