<?php

declare(strict_types=1);

namespace App\Tests\Integration\Schema;

use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception as DbalException;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Особые правила PostgreSQL (пункт 21 плана).
 *
 * Проверяется именно база: частичный уникальный индекс не даёт двум активным
 * заказам оказаться на одном курьере, ограничение исключения — пересечься
 * сменам, а триггер — переписать ленту геоточек.
 */
final class PostgresRulesTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itRejectsSecondActiveAssignmentForSameCourier(): void
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile('rules-busy@example.com');
        $firstOrder = $this->createOrder($courierId)->id();
        $secondOrder = $this->createOrder($courierId)->id();

        $this->insertAssignment($this->connection(), $firstOrder, $courierId, 'assigned');

        $error = $this->catchDbalError(fn () => $this->insertAssignment($this->connection(), $secondOrder, $courierId, 'assigned'));

        self::assertStringContainsString('assignments_one_active_per_courier', $error);
    }

    #[Test]
    public function itAllowsNewActiveAssignmentAfterPreviousIsFinished(): void
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile('rules-free@example.com');
        $firstOrder = $this->createOrder($courierId)->id();
        $secondOrder = $this->createOrder($courierId)->id();

        $this->insertAssignment($this->connection(), $firstOrder, $courierId, 'delivered');
        $this->insertAssignment($this->connection(), $secondOrder, $courierId, 'assigned');

        self::assertSame(1, $this->countAssignments($secondOrder));
        self::assertSame(2, (int) $this->connection()->fetchOne('SELECT count(*) FROM assignments WHERE courier_id = :id', ['id' => $courierId]));
    }

    #[Test]
    public function itRejectsOverlappingShiftConstraint(): void
    {
        $courierId = $this->courierWithProfile('rules-shift@example.com');
        $connection = $this->connection();

        $connection->executeStatement(
            'INSERT INTO courier_shifts (id, started_at, ended_at, created_at, updated_at, courier_id)
             VALUES (:id, :started, :ended, NOW(), NOW(), :courier)',
            [
                'id' => Uuid::v7()->toRfc4122(),
                'started' => '2026-03-02 09:00:00+03',
                'ended' => '2026-03-02 12:00:00+03',
                'courier' => $courierId,
            ],
        );

        $error = $this->catchDbalError(fn () => $connection->executeStatement(
            'INSERT INTO courier_shifts (id, started_at, ended_at, created_at, updated_at, courier_id)
             VALUES (:id, :started, :ended, NOW(), NOW(), :courier)',
            [
                'id' => Uuid::v7()->toRfc4122(),
                'started' => '2026-03-02 11:00:00+03',
                'ended' => '2026-03-02 13:00:00+03',
                'courier' => $courierId,
            ],
        ));

        self::assertStringContainsString('courier_shifts_no_overlap', $error);
    }

    #[Test]
    public function itKeepsManualPostgresObjects(): void
    {
        $connection = $this->connection();

        $indexes = $connection->fetchFirstColumn("SELECT indexname FROM pg_indexes WHERE schemaname = 'public'");
        foreach (['assignments_one_active_per_courier', 'courier_shifts_no_overlap', 'orders_queue_covering', 'orders_sender_keyset'] as $name) {
            self::assertContains($name, $indexes, \sprintf('Нет ручного объекта %s', $name));
        }

        self::assertSame(1, (int) $connection->fetchOne("SELECT count(*) FROM pg_indexes WHERE indexname = 'idx_tracking_points_recorded_brin' AND indexdef LIKE '%USING brin%'"));

        $triggers = $connection->fetchFirstColumn("SELECT tgname FROM pg_trigger WHERE tgname = 'trg_tracking_points_append_only'");
        self::assertContains('trg_tracking_points_append_only', $triggers);
    }

    #[Test]
    public function itForbidsUpdatingTrackingPointInDatabase(): void
    {
        $pointId = $this->storedTrackingPoint();
        $this->connection()->beginTransaction();

        try {
            $error = $this->catchDbalError(fn () => $this->connection()->executeStatement(
                'UPDATE tracking_points SET latitude = 55.7 WHERE id = :id',
                ['id' => $pointId],
            ));
            self::assertStringContainsString('append-only', $error);
        } finally {
            $this->connection()->rollBack();
        }
    }

    #[Test]
    public function itForbidsDeletingTrackingPointInDatabase(): void
    {
        $pointId = $this->storedTrackingPoint();
        $this->connection()->beginTransaction();

        try {
            $error = $this->catchDbalError(fn () => $this->connection()->executeStatement(
                'DELETE FROM tracking_points WHERE id = :id',
                ['id' => $pointId],
            ));
            self::assertStringContainsString('append-only', $error);
        } finally {
            $this->connection()->rollBack();
        }
    }

    /**
     * Точка, сохранённая в базе: нужна для проверки запрета изменения и удаления.
     */
    private function storedTrackingPoint(): string
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile('rules-points-'.bin2hex(random_bytes(3)).'@example.com');
        $orderId = $this->createOrder($courierId)->id();
        $assignmentId = $this->insertAssignment($this->connection(), $orderId, $courierId, 'accepted');

        return $this->insertTrackingPoint($this->connection(), $assignmentId, $orderId, $courierId);
    }

    private function insertAssignment(Connection $connection, string $orderId, string $courierId, string $status): string
    {
        $id = Uuid::v7()->toRfc4122();
        $connection->executeStatement(
            'INSERT INTO assignments (id, status, strategy, distance_to_pickup_km, assigned_at, created_at, updated_at, order_id, courier_id)
             VALUES (:id, :status, :strategy, 0.5, NOW(), NOW(), NOW(), :order, :courier)',
            ['id' => $id, 'status' => $status, 'strategy' => 'nearest', 'order' => $orderId, 'courier' => $courierId],
        );

        return $id;
    }

    private function insertTrackingPoint(Connection $connection, string $assignmentId, string $orderId, string $courierId): string
    {
        $id = Uuid::v7()->toRfc4122();
        $connection->executeStatement(
            "INSERT INTO tracking_points (id, latitude, longitude, source, recorded_at, created_at, assignment_id, order_id, courier_id)
             VALUES (:id, 55.75, 37.61, 'courier', NOW(), NOW(), :assignment, :order, :courier)",
            ['id' => $id, 'assignment' => $assignmentId, 'order' => $orderId, 'courier' => $courierId],
        );

        return $id;
    }

    private function countAssignments(string $orderId): int
    {
        return (int) $this->connection()->fetchOne('SELECT count(*) FROM assignments WHERE order_id = :id', ['id' => $orderId]);
    }

    private function catchDbalError(callable $operation): string
    {
        try {
            $operation();
        } catch (DbalException $exception) {
            return $exception->getMessage();
        }

        self::fail('База должна была отклонить операцию.');
    }

    private function connection(): Connection
    {
        $connection = $this->dispatchEntityManager()->getConnection();
        self::assertInstanceOf(Connection::class, $connection);

        return $connection;
    }
}
