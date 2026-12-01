<?php

declare(strict_types=1);

namespace App\Tests\Integration\Dispatch;

use App\Application\Dispatch\Port\AssignmentRepository;
use App\Application\Dispatch\Port\CandidateSourceReader;
use App\Application\Dispatch\Port\CourierProfileRepository;
use App\Application\Dispatch\Port\CourierShiftRepository;
use App\Domain\Dispatch\Assignment;
use App\Domain\Dispatch\AssignmentStatus;
use App\Domain\Dispatch\CourierProfile;
use App\Domain\Dispatch\Shift;
use App\Tests\Support\Dispatch\DispatchScenarioTrait;
use App\Tests\Support\IdentityScenarioTrait;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Driver\PDO\PgSQL\Driver as PgSqlDriver;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Uid\Uuid;

/**
 * Хранение смен и назначений (FR-DSP-101…106, FR-DSP-134…137).
 *
 * Проверяется реальный путь «домен → запись → домен»: смена открывается,
 * читается и закрывается без потерь; кандидат читается одним запросом;
 * блокировка строки курьера удерживает параллельную сессию.
 */
final class ShiftAndAssignmentStorageTest extends KernelTestCase
{
    use DispatchScenarioTrait;
    use IdentityScenarioTrait;
    use OrderScenarioTrait;

    #[Test]
    public function itStoresAndClosesShiftWithoutLoss(): void
    {
        $courierId = $this->courierWithProfile('storage-shift@example.com');
        $shifts = $this->shiftRepository();

        $shift = new Shift($shifts->nextIdentity(), $courierId, new \DateTimeImmutable('-2 hours'), null);
        $shifts->save($shift);
        $this->dispatchEntityManager()->flush();

        $loaded = $shifts->findOpenByCourier($courierId);
        self::assertInstanceOf(Shift::class, $loaded);
        self::assertSame($shift->id(), $loaded->id());
        self::assertSame($courierId, $loaded->courierId());
        self::assertTrue($loaded->isOpen());
        self::assertNull($loaded->zoneCode());

        $shifts->save($loaded->close(new \DateTimeImmutable('-30 minutes')));
        $this->dispatchEntityManager()->flush();

        $reloaded = $shifts->findById($shift->id());
        self::assertInstanceOf(Shift::class, $reloaded);
        self::assertFalse($reloaded->isOpen());
        self::assertNull($shifts->findOpenByCourier($courierId));
    }

    #[Test]
    public function itStoresShiftZoneAndProfile(): void
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile('storage-zone@example.com', 'light', 'scooter');

        $profile = $this->profileRepository()->findByUser($courierId);
        self::assertInstanceOf(CourierProfile::class, $profile);
        self::assertSame('light', $profile->transport()->value);
        self::assertSame('scooter', $profile->lightTransportKind()?->value);

        $shiftId = $this->openShift($courierId, 'center');
        $loaded = $this->shiftRepository()->findById($shiftId);

        self::assertInstanceOf(Shift::class, $loaded);
        self::assertSame('center', $loaded->zoneCode());
    }

    #[Test]
    public function itReadsCourierCandidateDataInOneQuery(): void
    {
        $courierId = $this->courierWithProfile('storage-reader@example.com');
        $shiftId = $this->openShift($courierId);
        $this->moveCourier($courierId, 55.7560, 37.6175);

        $found = null;

        foreach ($this->reader()->load() as $source) {
            if ($source->courierId === $courierId) {
                $found = $source;
            }
        }

        self::assertNotNull($found);
        self::assertSame($shiftId, $found->shiftId);
        self::assertTrue($found->isProfileActive);
        self::assertTrue($found->hasOpenShift());
        self::assertFalse($found->hasActiveAssignment);
        self::assertSame(0, $found->assignmentsInShift);
        self::assertTrue($found->hasPosition());
    }

    #[Test]
    public function itStoresAssignmentAndReportsCourierBusy(): void
    {
        $this->zone('center');
        $courierId = $this->courierWithProfile('storage-assignment@example.com');
        $orderId = $this->createOrder($courierId)->id();
        $assignments = $this->assignmentRepository();

        $assignment = new Assignment(
            $assignments->nextIdentity(),
            $orderId,
            $courierId,
            AssignmentStatus::Assigned,
            'nearest',
            0.35,
            new \DateTimeImmutable(),
        );

        $assignments->save($assignment);
        $this->dispatchEntityManager()->flush();

        self::assertTrue($assignments->hasActiveByCourier($courierId));

        $loaded = $assignments->findActiveByOrder($orderId);
        self::assertInstanceOf(Assignment::class, $loaded);
        self::assertSame($courierId, $loaded->courierId());
        self::assertSame(0.35, $loaded->distanceToPickupKm());
        self::assertSame('nearest', $loaded->strategy());
        self::assertTrue($loaded->isActive());
    }

    /**
     * Блокировка строки курьера удерживает параллельную сессию — тот самый
     * механизм, из-за которого два диспетчера не назначат одного курьера.
     */
    #[Test]
    public function itLocksCourierRowAgainstParallelSession(): void
    {
        // Строка курьера должна быть видна другой сессии, поэтому создаётся
        // во второй сессии и коммитится: данные внутри транзакции теста
        // снаружи не видны, и блокировать было бы нечего.
        /** @var Connection $writer */
        $writer = DriverManager::getConnection($this->parallelOptions());
        $courierId = Uuid::v7()->toRfc4122();
        $this->insertCourier($writer, $courierId);

        $manager = $this->dispatchEntityManager();
        $manager->beginTransaction();

        try {
            $this->assignmentRepository()->lockCourier($courierId);

            /** @var Connection $reader вторая параллельная сессия */
            $reader = DriverManager::getConnection($this->parallelOptions());
            $reader->executeStatement("SET lock_timeout = '250ms'");

            try {
                $reader->executeQuery('SELECT id FROM users WHERE id = :id FOR UPDATE', ['id' => $courierId]);
                self::fail('Параллельная сессия не должна получить блокировку строки курьера.');
            } catch (Exception $timeout) {
                self::assertStringContainsString('lock timeout', mb_strtolower($timeout->getMessage()));
            } finally {
                $reader->close();
            }
        } finally {
            $manager->rollBack();
            $writer->executeStatement('DELETE FROM users WHERE id = :id', ['id' => $courierId]);
            $writer->close();
        }
    }

    private function insertCourier(Connection $connection, string $courierId): void
    {
        $connection->executeStatement(
            "INSERT INTO users (id, email, password, name, role, email_verified_at, token_version, created_at, updated_at)
             VALUES (:id, :email, :password, :name, 'courier', NULL, 0, NOW(), NOW())",
            [
                'id' => $courierId,
                'email' => 'lock-'.$courierId.'@example.com',
                'password' => 'hash',
                'name' => 'Курьер для блокировки',
            ],
        );
    }

    /**
     * Параметры второго соединения: та же самая база, но отдельная сессия.
     *
     * Параметры берутся у штатного соединения теста, а не из окружения:
     * только так вторая сессия гарантированно смотрит в базу теста.
     *
     * @return array<string, mixed>
     */
    private function parallelOptions(): array
    {
        $params = $this->dispatchEntityManager()->getConnection()->getParams();
        unset($params['url'], $params['driver']);
        $params['driverClass'] ??= PgSqlDriver::class;

        return $params;
    }

    private function shiftRepository(): CourierShiftRepository
    {
        $repository = self::getContainer()->get('app.test.courier_shift_repository');
        self::assertInstanceOf(CourierShiftRepository::class, $repository);

        return $repository;
    }

    private function assignmentRepository(): AssignmentRepository
    {
        $repository = self::getContainer()->get('app.test.assignment_repository');
        self::assertInstanceOf(AssignmentRepository::class, $repository);

        return $repository;
    }

    private function profileRepository(): CourierProfileRepository
    {
        $repository = self::getContainer()->get('app.test.courier_profile_repository');
        self::assertInstanceOf(CourierProfileRepository::class, $repository);

        return $repository;
    }

    private function reader(): CandidateSourceReader
    {
        $reader = self::getContainer()->get('app.test.candidate_source_reader');
        self::assertInstanceOf(CandidateSourceReader::class, $reader);

        return $reader;
    }
}
