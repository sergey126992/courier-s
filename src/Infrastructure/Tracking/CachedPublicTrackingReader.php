<?php

declare(strict_types=1);

namespace App\Infrastructure\Tracking;

use App\Application\Tracking\Port\PublicTrackingReader;
use App\Application\Tracking\PublicTrackingView;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * Кэш публичного трекинга: 10 секунд с разбросом (FR-TRK-137).
 *
 * Одновременные открытия ссылки не бьют в базу, а смена статуса заказа
 * сбрасывает запись по тегу заказа.
 */
final readonly class CachedPublicTrackingReader implements PublicTrackingReader
{
    public function __construct(
        private PublicTrackingReader $inner,
        private TagAwareCacheInterface $cache,
        private int $ttlSeconds,
    ) {
    }

    public function byTrackingCode(string $code): PublicTrackingView
    {
        return $this->cache->get(
            'tracking.public.'.$code,
            function (ItemInterface $item) use ($code): PublicTrackingView {
                $view = $this->inner->byTrackingCode($code);
                $item->tag(['tracking_order_'.$code]);
                // Разброс срока жизни снимает синхронные промахи кэша.
                $item->expiresAfter(max(1, $this->ttlSeconds + random_int(-2, 2)));

                return $view;
            },
        );
    }
}
