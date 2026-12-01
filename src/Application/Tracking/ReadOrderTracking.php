<?php

declare(strict_types=1);

namespace App\Application\Tracking;

use App\Application\Order\Port\OrderRepository;
use App\Application\Shared\Port\Clock;
use App\Application\Tracking\Port\PositionStore;
use App\Application\Tracking\Port\TrackingPointReader;
use App\Domain\Dispatch\Contracts\TransportSpeed;
use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Geography\Exception\DistanceProviderUnavailable;
use App\Domain\Order\Order;
use App\Domain\Pricing\TransportParams;
use App\Domain\Tracking\Position;
use Psr\Container\ContainerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireLocator;

/**
 * Трекинг заказа для владельца и диспетчера (FR-TRK-121…125).
 *
 * Зафиксированный при создании ETA не трогается. Остаток считается по
 * последней позиции: время в пути до адреса доставки плюс обработка. Если
 * позиции нет, назначение неактивно или провайдер расстояний недоступен —
 * ответ остаётся успешным, остатка нет, источник `planned`.
 */
final readonly class ReadOrderTracking
{
    /**
     * @param ContainerInterface $transportParams параметры транспорта по значению TransportType
     */
    public function __construct(
        private OrderRepository $orders,
        private TrackingPointReader $points,
        private PositionStore $positions,
        private DistanceProvider $distance,
        private TransportSpeed $speed,
        private Clock $clock,
        #[AutowireLocator('app.pricing.params', indexAttribute: 'index')]
        private ContainerInterface $transportParams,
    ) {
    }

    public function __invoke(string $orderId, ?string $cursor, int $limit): OrderTrackingView
    {
        $order = $this->orders->get($orderId);
        $page = $this->points->pageForOrder($orderId, $cursor, $limit);
        $position = $this->positions->forOrder($orderId);

        [$remaining, $source] = $this->remainingEta($order, $position);

        return new OrderTrackingView(
            $order->number()->value(),
            $order->status(),
            $order->quote()->etaMinutes(),
            $order->createdAt()->modify(\sprintf('+%d minutes', $order->quote()->etaMinutes())),
            $remaining,
            $source,
            $position,
            $page->points,
            $page->hasMore,
            $page->nextCursor,
        );
    }

    /**
     * @return array{int|null, string} остаток в минутах и источник
     */
    private function remainingEta(Order $order, ?Position $position): array
    {
        if (null === $position || !$order->status()->isActive()) {
            return [null, 'planned'];
        }

        $params = $this->transportParams->get($order->transport()->value);

        if (!$params instanceof TransportParams) {
            return [null, 'planned'];
        }

        try {
            $distanceKm = $this->distance->distanceKm($position->coordinates, $order->dropoffAddress()->coordinates());
        } catch (DistanceProviderUnavailable) {
            // Недоступность провайдера не ломает ответ (FR-TRK-124).
            return [null, 'planned'];
        }

        $now = $this->clock->now();
        $speed = $this->speed->speedKmH($order->transport(), $order->lightTransportKind(), $now);
        $minutes = $distanceKm / $speed * 60.0 + $params->handlingMinutes();

        return [(int) ceil($minutes), 'computed'];
    }
}
