<?php

declare(strict_types=1);

namespace App\Tests\Unit\Domain\Order;

use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\Exception\InvalidTransportKind;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Exception\OrderPriceMismatch;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Order\Order;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Инварианты агрегата заказа: пара «транспорт ↔ вид», цена из своего расчёта
 * и допустимость перехода статуса (FR-ORD-103, FR-ORD-123, FR-ORD-124).
 */
final class OrderTest extends TestCase
{
    private const string NOW = '2026-03-02 10:00:00';

    #[Test]
    public function itReturnsTransitionFactForAllowedPair(): void
    {
        $order = $this->order();

        $transition = $order->transitionTo(OrderStatus::Cancelled, new \DateTimeImmutable(self::NOW), 'Клиент передумал');

        self::assertSame(OrderStatus::Created, $transition->from());
        self::assertSame(OrderStatus::Cancelled, $transition->to());
        self::assertSame('Клиент передумал', $transition->reason());
        self::assertSame(OrderStatus::Cancelled, $order->status());
        self::assertNotNull($order->cancelledAt());
        self::assertSame(self::NOW, $order->updatedAt()->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function itRejectsForbiddenPairWithCurrentStatusInDetails(): void
    {
        $order = $this->order();

        try {
            $order->transitionTo(OrderStatus::Delivered, new \DateTimeImmutable(self::NOW));
            self::fail('Ожидалась ошибка недопустимого перехода.');
        } catch (OrderStatusTransitionNotAllowed $exception) {
            self::assertSame('ORDER_STATUS_TRANSITION_NOT_ALLOWED', $exception->errorCode());

            $details = $exception->problemDetails();
            self::assertSame('status', $details['field']);
            self::assertSame('created', $details['details']['current_status']);
            self::assertSame('delivered', $details['details']['target_status']);
        }

        self::assertSame(OrderStatus::Created, $order->status(), 'Отказ не меняет статус заказа.');
    }

    #[Test]
    public function itForbidsCancellationAfterPickup(): void
    {
        $order = $this->order();
        $at = new \DateTimeImmutable(self::NOW);

        $order->transitionTo(OrderStatus::Assigned, $at);
        $order->transitionTo(OrderStatus::Accepted, $at);
        $order->transitionTo(OrderStatus::PickedUp, $at);

        $this->expectException(OrderStatusTransitionNotAllowed::class);

        $order->cancel($at, 'Поздно');
    }

    #[Test]
    public function itForbidsDeliveryWithoutPickup(): void
    {
        $order = $this->order();
        $at = new \DateTimeImmutable(self::NOW);

        $order->transitionTo(OrderStatus::Assigned, $at);
        $order->transitionTo(OrderStatus::Accepted, $at);

        $this->expectException(OrderStatusTransitionNotAllowed::class);

        $order->transitionTo(OrderStatus::Delivered, $at);
    }

    #[Test]
    public function itRejectsLightVehicleKindForOnFoot(): void
    {
        $this->expectException(InvalidTransportKind::class);

        $this->order(TransportType::OnFoot, LightTransportKind::Bicycle);
    }

    #[Test]
    public function itRejectsMissingLightVehicleKind(): void
    {
        $this->expectException(InvalidTransportKind::class);

        $this->order(TransportType::Light, null);
    }

    #[Test]
    public function itRejectsPriceCalculatedForAnotherTransport(): void
    {
        $this->expectException(OrderPriceMismatch::class);

        $this->order(TransportType::Car, null, TransportType::OnFoot);
    }

    #[Test]
    public function itRejectsCancelledAtWithoutCancelledStatus(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new Order(
            'id',
            OrderNumber::fromSequence(1, 2026),
            TrackingCode::generate(),
            'sender',
            self::address(),
            self::address(),
            new Parcel(1000, 30, 20, 10),
            TransportType::OnFoot,
            null,
            self::quote(TransportType::OnFoot),
            'center',
            new \DateTimeImmutable(self::NOW),
            new \DateTimeImmutable(self::NOW),
            new \DateTimeImmutable(self::NOW),
            OrderStatus::Created,
            new \DateTimeImmutable(self::NOW),
        );
    }

    private function order(
        TransportType $transport = TransportType::OnFoot,
        ?LightTransportKind $kind = null,
        ?TransportType $quoteTransport = null,
    ): Order {
        $moment = new \DateTimeImmutable(self::NOW);

        return new Order(
            'order-1',
            OrderNumber::fromSequence(1, 2026),
            TrackingCode::generate(),
            'sender-1',
            self::address(),
            self::address(),
            new Parcel(1000, 30, 20, 10),
            $transport,
            $kind,
            self::quote($quoteTransport ?? $transport, $kind),
            'center',
            $moment,
            $moment,
            $moment,
        );
    }

    private static function address(): Address
    {
        return new Address('Тверской', 'Тверская', '1', new Coordinates(55.7558, 37.6173));
    }

    private static function quote(TransportType $transport, ?LightTransportKind $kind = null): PriceQuote
    {
        return new PriceQuote(
            $transport,
            $kind,
            Distance::fromKilometers(2.5),
            42,
            Money::rub(19900),
            [
                new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::rub(14900)),
                new BreakdownLine(BreakdownCode::Distance, 'Расстояние', Money::rub(5000)),
            ],
        );
    }
}
