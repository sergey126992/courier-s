<?php

declare(strict_types=1);

namespace App\Tests\Support\Order;

use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Identity\Port\UserAccountRepository;
use App\Application\Order\Port\OrderRepository;
use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\Role;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Order;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Подготовка заказов в тестах.
 *
 * Заказы создаются штатным портом хранения, зоны и пользователи — теми же
 * записями, что и в приложении, поэтому тест проверяет реальный путь записи.
 */
trait OrderScenarioTrait
{
    private int $orderSequence = 0;

    /**
     * Создаёт подтверждённого пользователя нужной роли и возвращает его id.
     */
    private function actor(string $email, Role $role = Role::Sender): string
    {
        /** @var UserAccountRepository $users */
        $users = self::getContainer()->get(UserAccountRepository::class);
        /** @var PasswordVerifier $passwords */
        $passwords = self::getContainer()->get(PasswordVerifier::class);

        $account = $users->create($email, $passwords->hash('password123'), 'Тест '.$role->value, $role);
        $users->markEmailVerified($account->id, new \DateTimeImmutable());

        return $account->id;
    }

    private function zone(string $code = 'center'): ZoneRecord
    {
        $manager = $this->entityManager();
        $zone = new ZoneRecord(
            Uuid::v7(),
            $code,
            'Зона '.$code,
            [
                'type' => 'Polygon',
                'coordinates' => [[[37.60, 55.74], [37.60, 55.78], [37.66, 55.78], [37.66, 55.74], [37.60, 55.74]]],
            ],
            14900,
            'RUB',
        );

        $manager->persist($zone);
        $manager->flush();

        return $zone;
    }

    /**
     * Заказ в статусе «создан» с полным набором значений.
     */
    private function sampleOrder(string $senderId, string $zoneCode = 'center'): Order
    {
        $total = Money::rub(19900);
        $quote = new PriceQuote(
            TransportType::OnFoot,
            null,
            Distance::fromKilometers(2.5),
            42,
            $total,
            [
                new BreakdownLine(BreakdownCode::Base, 'Базовая ставка', Money::rub(14900)),
                new BreakdownLine(BreakdownCode::Distance, 'Расстояние', Money::rub(5000)),
            ],
        );

        ++$this->orderSequence;

        return new Order(
            Uuid::v7()->toRfc4122(),
            OrderNumber::fromSequence($this->orderSequence, 2026),
            TrackingCode::generate(),
            $senderId,
            new Address('Тверской', 'Тверская', '1', new Coordinates(55.7558, 37.6173)),
            new Address('Арбат', 'Арбатская', '2', new Coordinates(55.7500, 37.6000)),
            new Parcel(1500, 30, 20, 10, Money::rub(500000)),
            TransportType::OnFoot,
            null,
            $quote,
            $zoneCode,
            new \DateTimeImmutable('2026-03-02 09:00:00'),
            new \DateTimeImmutable('2026-03-02 09:00:05'),
            new \DateTimeImmutable('2026-03-02 09:00:05'),
        );
    }

    private function createOrder(string $senderId, string $zoneCode = 'center'): Order
    {
        $order = $this->sampleOrder($senderId, $zoneCode);

        $this->orders()->save($order);
        $this->entityManager()->flush();

        return $order;
    }

    private function orders(): OrderRepository
    {
        $orders = self::getContainer()->get('app.test.order_repository');
        self::assertInstanceOf(OrderRepository::class, $orders);

        return $orders;
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }
}
