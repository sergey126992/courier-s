<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Application\Geography\ResolveZone;
use App\Application\Order\Port\OrderNumberGenerator;
use App\Application\Order\Port\OrderRepository;
use App\Application\Order\Port\OrderStatusHistory;
use App\Application\Pricing\EstimateDelivery;
use App\Application\Shared\Port\Clock;
use App\Domain\Geography\Contracts\DistanceProvider;
use App\Domain\Order\Event\OrderCreated;
use App\Domain\Order\Exception\RequestedAtInPast;
use App\Domain\Order\Order;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Shared\DomainEventDispatcher;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Создание заказа на доставку (FR-ORD-101…107, FR-ORD-113).
 *
 * Заказ, первая запись истории и доменное событие создаются в одной транзакции:
 * клиент либо получает готовый заказ целиком, либо не получает ничего.
 * Зону определяет сервер по координатам забора (FR-GEO-113), расстояние берётся
 * у провайдера, цена фиксируется из результата расчёта (FR-ORD-103).
 */
final readonly class CreateOrder
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private OrderRepository $orders,
        private OrderStatusHistory $history,
        private OrderNumberGenerator $numbers,
        private ResolveZone $resolveZone,
        private DistanceProvider $distance,
        private EstimateDelivery $estimate,
        private DomainEventDispatcher $events,
        private Clock $clock,
        #[Autowire('%courier.orders.requested_at_tolerance%')]
        private int $requestedAtTolerance,
    ) {
    }

    /**
     * @throws RequestedAtInPast                                           момент заявки в прошлом сверх допуска
     * @throws \App\Domain\Geography\Exception\AddressOutsideServiceArea   адрес вне зон обслуживания
     * @throws \App\Domain\Geography\Exception\DistanceProviderUnavailable провайдер расстояний недоступен
     * @throws \App\Domain\Pricing\Exception\ParcelTooHeavyForTransport    посылка тяжелее предела транспорта
     * @throws \App\Domain\Pricing\Exception\ParcelOutsideDeliveryRadius   адрес вне радиуса транспорта
     */
    public function __invoke(CreateOrderCommand $command): Order
    {
        $now = $this->clock->now();
        $this->assertRequestedAt($command->requestedAt, $now);

        $zone = ($this->resolveZone)($command->pickup->coordinates());

        // Домен хранит расстояние с точностью до 0.01 км: так оно и отдаётся клиенту.
        $distance = round($this->distance->distanceKm(
            $command->pickup->coordinates(),
            $command->dropoff->coordinates(),
        ), 2);

        $quote = ($this->estimate)(new EstimateInput(
            $command->transport,
            $command->lightTransportKind,
            Distance::fromKilometers($distance),
            $command->parcel,
            $command->requestedAt,
            $command->isPaidParking,
        ));

        $order = new Order(
            $this->orders->nextIdentity(),
            $this->numbers->next(),
            TrackingCode::generate(),
            $command->senderId,
            $command->pickup,
            $command->dropoff,
            $command->parcel,
            $command->transport,
            $command->lightTransportKind,
            $quote,
            $zone->code(),
            $command->requestedAt,
            $now,
            $now,
        );

        return $this->entityManager->wrapInTransaction(function () use ($order): Order {
            $this->orders->save($order);
            $this->history->appendInitial($order->id(), $order->senderId(), $order->createdAt());
            $this->events->dispatch(new OrderCreated(
                $order->id(),
                $order->number()->value(),
                $order->trackingCode()->value(),
                $order->senderId(),
                $order->status(),
                $order->createdAt(),
            ));

            return $order;
        });
    }

    private function assertRequestedAt(\DateTimeImmutable $requestedAt, \DateTimeImmutable $now): void
    {
        $earliest = $now->modify(\sprintf('-%d seconds', $this->requestedAtTolerance));

        if ($requestedAt < $earliest) {
            throw RequestedAtInPast::forTolerance($requestedAt, $this->requestedAtTolerance);
        }
    }
}
