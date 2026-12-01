<?php

declare(strict_types=1);

namespace App\Tests\Integration\Factory;

use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\Role;
use App\Domain\Identity\TransportType;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Factory\Dispatch\AssignmentFactory;
use App\Factory\Dispatch\CourierProfileFactory;
use App\Factory\Dispatch\CourierShiftFactory;
use App\Factory\Geography\ServiceAreaFactory;
use App\Factory\Geography\ZoneFactory;
use App\Factory\Identity\SenderProfileFactory;
use App\Factory\Identity\UserFactory;
use App\Factory\Order\OrderFactory;
use App\Factory\Order\OrderStatusHistoryFactory;
use App\Factory\Tracking\AssignmentPositionFactory;
use App\Factory\Tracking\CourierLastPositionFactory;
use App\Factory\Tracking\TrackingPointFactory;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Фабрики демонстрационного набора: годятся и для тестов.
 *
 * Каждая фабрика создаёт запись с осмысленными значениями по умолчанию и
 * принимает доменные объекты там, где это полезно (адрес, посылка, цена).
 * Проверяются свойства, на которые опираются сценарии и демо-набор.
 */
final class DemoFactoriesTest extends KernelTestCase
{
    #[Test]
    public function itCreatesUsersWithRoleAndVerifiedEmail(): void
    {
        $user = UserFactory::createOne([
            'email' => 'factory-dispatcher@courier.test',
            'role' => Role::Dispatcher,
        ]);

        self::assertSame('factory-dispatcher@courier.test', $user->email());
        self::assertSame(Role::Dispatcher, $user->role());
        self::assertNotNull($user->emailVerifiedAt());
        // Считаем только созданного: в базе могут быть демо-данные.
        self::assertSame(1, UserFactory::count(['email' => 'factory-dispatcher@courier.test']));
    }

    #[Test]
    public function itCreatesCourierProfileAndShift(): void
    {
        $courier = UserFactory::createOne(['role' => Role::Courier]);
        $zone = ZoneFactory::createOne(['code' => 'factory-zone']);

        $profile = CourierProfileFactory::createOne([
            'user' => $courier,
            'transportType' => TransportType::Light->value,
            'lightTransportKind' => LightTransportKind::Scooter->value,
        ]);

        $shift = CourierShiftFactory::createOne(['courier' => $courier, 'zone' => $zone]);

        self::assertSame('light', $profile->transportType());
        self::assertSame('scooter', $profile->lightTransportKind());
        self::assertNull($shift->endedAt());
        self::assertSame($courier->id()->toRfc4122(), $shift->courier()->id()->toRfc4122());
    }

    #[Test]
    public function itCreatesSenderAndServiceArea(): void
    {
        $sender = UserFactory::createOne(['role' => Role::Sender]);
        $zone = ZoneFactory::createOne();
        $profile = SenderProfileFactory::createOne(['user' => $sender]);
        $area = ServiceAreaFactory::createOne(['zone' => $zone, 'district' => 'Тверской']);

        self::assertSame($sender->id()->toRfc4122(), $profile->user()->id()->toRfc4122());
        self::assertSame('Тверской', $area->district());
        self::assertSame($zone->id()->toRfc4122(), $area->zone()->id()->toRfc4122());
    }

    #[Test]
    public function itCreatesOrderFromDomainObjects(): void
    {
        $sender = UserFactory::createOne(['role' => Role::Sender]);
        $zone = ZoneFactory::createOne();
        $quote = new PriceQuote(
            TransportType::Light,
            LightTransportKind::Bicycle,
            Distance::fromKilometers(3.4),
            24,
            Money::rub(20000),
            [
                new BreakdownLine(BreakdownCode::Base, BreakdownCode::Base->label(), Money::rub(14900)),
                new BreakdownLine(BreakdownCode::Distance, BreakdownCode::Distance->label(), Money::rub(5100)),
            ],
        );

        $order = OrderFactory::createOne([
            'number' => 'CRG-2026-000123',
            'trackingCode' => 'trk_factory00000001',
            'sender' => $sender,
            'zone' => $zone,
            'transportType' => TransportType::Light->value,
            'lightTransportKind' => LightTransportKind::Bicycle->value,
            'pickupAddress' => new Address('Тверской', 'Тверская улица', '7', new Coordinates(55.7576, 37.6054)),
            'dropoffAddress' => new Address('Арбат', 'Улица Арбат', '11', new Coordinates(55.7515, 37.5938)),
            'parcel' => new Parcel(2000, 30, 20, 10, Money::rub(500000)),
            'priceAmount' => $quote->total()->amount(),
            'priceCurrency' => $quote->total()->currency(),
            'priceBreakdown' => $quote,
            'distanceKm' => '3.400',
            'etaMinutes' => $quote->etaMinutes(),
            'requestedAt' => new \DateTimeImmutable('-30 minutes'),
            'status' => OrderStatus::Assigned,
        ]);

        self::assertSame('CRG-2026-000123', $order->number());
        self::assertSame(OrderStatus::Assigned, $order->status());
        self::assertSame('Тверская улица', $order->pickupAddress()['street']);
        self::assertSame('3.400', $order->distanceKm());

        // Значения читаются доменом: формат и инварианты не потеряны.
        self::assertSame(2026, OrderNumber::fromString($order->number())->year());
        self::assertSame('trk_factory00000001', TrackingCode::fromString($order->trackingCode())->value());
    }

    #[Test]
    public function itCreatesAssignmentHistoryAndTrackingRecords(): void
    {
        $order = OrderFactory::createOne();
        $courier = UserFactory::createOne(['role' => Role::Courier]);

        $assignment = AssignmentFactory::createOne([
            'order' => $order,
            'courier' => $courier,
            'status' => AssignmentStatus::PickedUp->value,
        ]);

        $history = OrderStatusHistoryFactory::createOne([
            'order' => $order,
            'to' => OrderStatus::PickedUp,
        ]);

        $point = TrackingPointFactory::createOne([
            'assignment' => $assignment,
            'order' => $order,
            'courier' => $courier,
        ]);

        $position = AssignmentPositionFactory::createOne([
            'assignment' => $assignment,
            'order' => $order,
            'courier' => $courier,
        ]);

        $lastPosition = CourierLastPositionFactory::createOne(['courier' => $courier]);

        self::assertSame(AssignmentStatus::PickedUp, $assignment->getAssignmentStatus());
        self::assertSame(OrderStatus::PickedUp, $history->toStatus());
        self::assertNull($history->fromStatus());
        self::assertSame('courier', $point->source());
        self::assertSame('55.757600', $position->latitude());
        self::assertSame('55.757600', $lastPosition->latitude());
        // Одна строка на курьера: позиция заменяется, а не добавляется.
        self::assertSame(1, CourierLastPositionFactory::count(['courier' => $courier]));
    }
}
