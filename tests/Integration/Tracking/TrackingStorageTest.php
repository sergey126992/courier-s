<?php

declare(strict_types=1);

namespace App\Tests\Integration\Tracking;

use App\Application\Tracking\Port\PositionStore;
use App\Application\Tracking\Port\TrackingPointRepository;
use App\Application\Tracking\RecordPoint;
use App\Domain\Geography\Coordinates;
use App\Infrastructure\Persistence\Doctrine\Entity\Tracking\TrackingPointRecord;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Хранение трекинга (FR-TRK-102…116).
 *
 * Проверяется главное обещание: позиции не растут в количестве строк, кэш
 * последней позиции обновляется после новой точки, а ленту нельзя изменить.
 */
final class TrackingStorageTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itKeepsOnePositionRowPerCourierAndAssignment(): void
    {
        [$assignmentId, $courierId, $orderId] = $this->acceptedAssignment('storage-points@example.com');
        $recordPoint = $this->service(RecordPoint::class);

        $recordPoint($assignmentId, new Coordinates(55.7601, 37.6184));
        $recordPoint($assignmentId, new Coordinates(55.7602, 37.6185));
        $recordPoint($assignmentId, new Coordinates(55.7603, 37.6186));

        self::assertSame(3, $this->points()->countForAssignment($assignmentId));
        self::assertSame(1, $this->rowCount('assignment_positions', 'assignment_id', $assignmentId));
        self::assertSame(1, $this->rowCount('courier_last_positions', 'courier_id', $courierId));

        $position = $this->positions()->forAssignment($assignmentId);
        self::assertNotNull($position);
        self::assertSame(55.7603, $position->coordinates->latitude());
        self::assertSame(1, $this->rowCount('assignment_positions', 'order_id', $orderId));
    }

    #[Test]
    public function itRefreshesCachedPositionAfterNewPoint(): void
    {
        [$assignmentId, $courierId] = $this->acceptedAssignment('storage-cache@example.com');
        $recordPoint = $this->service(RecordPoint::class);

        // Первая точка прогревает кэш.
        $recordPoint($assignmentId, new Coordinates(55.7601, 37.6184));
        $first = $this->positions()->forCourier($courierId);
        self::assertNotNull($first);
        self::assertSame(55.7601, $first->coordinates->latitude());

        // Вторая точка должна сбросить кэш по тегам курьера/заказа/назначения.
        $recordPoint($assignmentId, new Coordinates(55.7609, 37.6191));
        $second = $this->positions()->forCourier($courierId);
        self::assertNotNull($second);
        self::assertSame(55.7609, $second->coordinates->latitude());

        $byOrder = $this->positions()->forOrder($this->orderIdOf($assignmentId));
        self::assertNotNull($byOrder);
        self::assertSame(55.7609, $byOrder->coordinates->latitude());
    }

    #[Test]
    public function itBlocksDeletingTrackingPointThroughDoctrine(): void
    {
        [$assignmentId] = $this->acceptedAssignment('storage-immutable@example.com');
        $this->service(RecordPoint::class)($assignmentId, new Coordinates(55.7601, 37.6184));

        $manager = $this->dispatchEntityManager();
        $record = $manager->getRepository(TrackingPointRecord::class)->findOneBy([]);
        self::assertInstanceOf(TrackingPointRecord::class, $record);

        $this->expectException(\App\Domain\Tracking\Exception\TrackingPointsAreImmutable::class);

        $manager->remove($record);
        $manager->flush();
    }

    /**
     * @return array{string, string, string}
     */
    private function acceptedAssignment(string $email): array
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile($email);
        $this->openShift($courierId, 'center');
        $orderId = $this->createOrder($courierId)->id();
        $this->activeAssignment($orderId, $courierId, 'accepted');

        $assignmentId = (string) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM assignments WHERE order_id = :order AND courier_id = :courier',
            ['order' => $orderId, 'courier' => $courierId],
        );

        self::assertTrue(Uuid::isValid($assignmentId));

        return [$assignmentId, $courierId, $orderId];
    }

    private function orderIdOf(string $assignmentId): string
    {
        return (string) $this->dispatchEntityManager()->getConnection()->fetchOne(
            'SELECT order_id FROM assignments WHERE id = :id',
            ['id' => $assignmentId],
        );
    }

    private function points(): TrackingPointRepository
    {
        $repository = self::getContainer()->get('app.test.tracking_point_repository');
        self::assertInstanceOf(TrackingPointRepository::class, $repository);

        return $repository;
    }

    private function positions(): PositionStore
    {
        $store = self::getContainer()->get('app.test.position_store');
        self::assertInstanceOf(PositionStore::class, $store);

        return $store;
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    private function service(string $class): object
    {
        $service = self::getContainer()->get($class);
        self::assertInstanceOf($class, $service);

        return $service;
    }

    private function rowCount(string $table, string $column, string $value): int
    {
        return (int) $this->dispatchEntityManager()->getConnection()->fetchOne(
            \sprintf('SELECT count(*) FROM %s WHERE %s = :value', $table, $column),
            ['value' => $value],
        );
    }
}
