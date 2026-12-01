<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\PositionStore;
use App\Domain\Tracking\Position;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Кэш последней позиции (FR-TRK-116).
 *
 * Чтение последней позиции идёт на каждый показ трекинга, а меняется она раз в
 * несколько секунд: запись кэшируется по сущности и помечается тегами заказа,
 * курьера и назначения. Новая точка сбрасывает ровно связанные записи.
 */
final readonly class CachedPositionStore implements PositionStore
{
    public function __construct(
        private PositionStore $inner,
        private TagAwareCacheInterface $cache,
        private int $ttlSeconds,
    ) {
    }

    public function upsertForAssignment(string $assignmentId, string $orderId, string $courierId, Position $position): void
    {
        $this->inner->upsertForAssignment($assignmentId, $orderId, $courierId, $position);
    }

    public function upsertForCourier(string $courierId, Position $position): void
    {
        $this->inner->upsertForCourier($courierId, $position);
    }

    public function forAssignment(string $assignmentId): ?Position
    {
        return $this->cache->get(
            'tracking.position.assignment.'.$assignmentId,
            fn (ItemInterface $item): ?Position => $this->remember($item, ['assignment_'.$assignmentId], fn (): ?Position => $this->inner->forAssignment($assignmentId)),
        );
    }

    public function forCourier(string $courierId): ?Position
    {
        return $this->cache->get(
            'tracking.position.courier.'.$courierId,
            fn (ItemInterface $item): ?Position => $this->remember($item, ['courier_'.$courierId], fn (): ?Position => $this->inner->forCourier($courierId)),
        );
    }

    public function forOrder(string $orderId): ?Position
    {
        return $this->cache->get(
            'tracking.position.order.'.$orderId,
            fn (ItemInterface $item): ?Position => $this->remember($item, ['order_'.$orderId], fn (): ?Position => $this->inner->forOrder($orderId)),
        );
    }

    /**
     * @param list<string>          $tags
     * @param callable(): ?Position $loader
     */
    private function remember(ItemInterface $item, array $tags, callable $loader): ?Position
    {
        $item->expiresAfter($this->ttlSeconds);
        $item->tag($tags);

        return $loader();
    }
}
