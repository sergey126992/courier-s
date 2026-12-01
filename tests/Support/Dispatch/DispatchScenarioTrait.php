<?php

declare(strict_types=1);

namespace App\Tests\Support\Dispatch;

use App\Domain\Identity\Role;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\AssignmentRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierLastPositionRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierProfileRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Dispatch\CourierShiftRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Подготовка курьеров, смен и позиций в тестах диспетчеризации.
 *
 * Данные создаются теми же записями, что и в приложении, поэтому тест
 * проверяет реальный путь чтения, а НЕ подставные объекты.
 */
trait DispatchScenarioTrait
{
    private function courierWithProfile(
        string $email = 'courier@example.com',
        string $transport = 'on_foot',
        ?string $lightTransportKind = null,
        bool $isActive = true,
    ): string {
        $courierId = $this->createUserWithRole($email, Role::Courier);
        $manager = $this->dispatchEntityManager();

        $manager->persist(new CourierProfileRecord(
            Uuid::v7(),
            $this->userReference($courierId),
            $transport,
            $lightTransportKind,
            $isActive,
        ));
        $manager->flush();

        return $courierId;
    }

    private function courierProfile(string $courierId, string $transport = 'on_foot', ?string $lightTransportKind = null, bool $isActive = true): void
    {
        $manager = $this->dispatchEntityManager();
        $manager->persist(new CourierProfileRecord(
            Uuid::v7(),
            $this->userReference($courierId),
            $transport,
            $lightTransportKind,
            $isActive,
        ));
        $manager->flush();
    }

    /**
     * Открытая смена курьера без прохода через API: нужна там, где проверяется не смена, а подбор.
     */
    private function openShift(string $courierId, ?string $zoneCode = null, ?\DateTimeImmutable $startedAt = null): string
    {
        $manager = $this->dispatchEntityManager();
        $zone = null;

        if (null !== $zoneCode) {
            $found = $manager->getRepository(ZoneRecord::class)->findOneBy(['code' => $zoneCode]);
            self::assertInstanceOf(ZoneRecord::class, $found);
            $zone = $found;
        }

        $record = new CourierShiftRecord(
            Uuid::v7(),
            $this->userReference($courierId),
            $startedAt ?? new \DateTimeImmutable('-1 hour'),
            $zone,
        );

        $manager->persist($record);
        $manager->flush();

        return $record->id()->toRfc4122();
    }

    /**
     * Закрытая смена в прошлом: нужна для проверки пересечения периодов.
     */
    private function closedShift(
        string $courierId,
        \DateTimeImmutable $startedAt,
        \DateTimeImmutable $endedAt,
        ?string $zoneCode = null,
    ): string {
        $manager = $this->dispatchEntityManager();
        $zone = null;

        if (null !== $zoneCode) {
            $found = $manager->getRepository(ZoneRecord::class)->findOneBy(['code' => $zoneCode]);
            self::assertInstanceOf(ZoneRecord::class, $found);
            $zone = $found;
        }

        $record = new CourierShiftRecord(Uuid::v7(), $this->userReference($courierId), $startedAt, $zone, $endedAt);
        $manager->persist($record);
        $manager->flush();

        return $record->id()->toRfc4122();
    }

    /**
     * @return array<string, string>
     */
    private function authHeaders(?string $token = null): array
    {
        $headers = ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => 'application/json'];

        if (null !== $token) {
            $headers['HTTP_AUTHORIZATION'] = 'Bearer '.$token;
        }

        return $headers;
    }

    private function moveCourier(string $courierId, float $latitude, float $longitude): void
    {
        $manager = $this->dispatchEntityManager();
        $manager->persist(new CourierLastPositionRecord(
            Uuid::v7(),
            $this->userReference($courierId),
            number_format($latitude, 6, '.', ''),
            number_format($longitude, 6, '.', ''),
            new \DateTimeImmutable('-1 minute'),
        ));
        $manager->flush();
    }

    /**
     * Активное назначение на заказ: нужно там, где проверяется не назначение,
     * а запрет закрытия смены с заказом в работе.
     */
    private function activeAssignment(string $orderId, string $courierId, string $status = 'assigned'): void
    {
        $manager = $this->dispatchEntityManager();
        $order = $manager->find(OrderRecord::class, Uuid::fromString($orderId));
        self::assertInstanceOf(OrderRecord::class, $order);

        $manager->persist(new AssignmentRecord(
            Uuid::v7(),
            $order,
            $this->userReference($courierId),
            $status,
            'nearest',
            null,
            new \DateTimeImmutable(),
        ));
        $manager->flush();
    }

    private function dispatchEntityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        self::assertInstanceOf(EntityManagerInterface::class, $manager);

        return $manager;
    }

    private function userReference(string $userId): UserRecord
    {
        $user = $this->dispatchEntityManager()->find(UserRecord::class, Uuid::fromString($userId));
        self::assertInstanceOf(UserRecord::class, $user);

        return $user;
    }
}
