<?php

declare(strict_types=1);

namespace App\Tests\Integration\Demo;

use App\Application\Identity\Port\PasswordVerifier;
use App\Application\Reporting\GetOrderReport;
use App\Domain\Identity\Role;
use App\Domain\Order\OrderStatus;
use App\Infrastructure\Console\DemoDataCommand;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Демонстрационные данные: состав набора, повторный запуск и запрет в production.
 *
 * Тест идёт на настоящем PostgreSQL и проверяет публичное поведение команды:
 * код возврата, состояние базы после запуска и текст сводки. Ассерты скалярные,
 * поэтому тест не зависит от прокси Doctrine и найденных объектов.
 */
final class DemoDataCommandTest extends KernelTestCase
{
    #[Test]
    public function itFillsTheWholeDemoSet(): void
    {
        $tester = $this->tester();
        $outboxBefore = $this->rowCount('outbox_messages');

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        // Учётные записи: все роли, подтверждённая почта, известный пароль.
        self::assertSame(12, $this->rowCount('users'));
        self::assertSame(3, $this->rowCount('users', 'role = :role', ['role' => Role::Sender->value]));
        self::assertSame(2, $this->rowCount('users', 'role = :role', ['role' => Role::Dispatcher->value]));
        self::assertSame(1, $this->rowCount('users', 'role = :role', ['role' => Role::Admin->value]));
        self::assertSame(6, $this->rowCount('users', 'role = :role', ['role' => Role::Courier->value]));
        self::assertSame(12, $this->rowCount('users', 'email_verified_at IS NOT NULL'));
        self::assertSame(6, $this->rowCount('courier_profiles'));
        self::assertSame(3, $this->rowCount('sender_profiles'));

        // Транспорт курьеров: 2 пеших, 3 лёгких, 1 автомобиль.
        self::assertSame(2, $this->rowCount('courier_profiles', 'transport_type = :type', ['type' => 'on_foot']));
        self::assertSame(3, $this->rowCount('courier_profiles', 'transport_type = :type', ['type' => 'light']));
        self::assertSame(1, $this->rowCount('courier_profiles', 'transport_type = :type', ['type' => 'car']));

        // Зоны и районы: домашняя зона покрывает демо-адреса.
        self::assertSame(8, $this->rowCount('zones'));
        self::assertSame(1, $this->rowCount('zones', 'code = :code', ['code' => 'center']));
        self::assertSame(5, $this->rowCount('service_areas'));

        // Смены: курьеры в смене и вне смены.
        self::assertSame(4, $this->rowCount('courier_shifts', 'ended_at IS NULL'));
        self::assertSame(1, $this->rowCount('courier_shifts', 'ended_at IS NOT NULL'));

        // Заказы: двадцать штук, каждый статус представлен.
        self::assertSame(20, $this->rowCount('orders'));

        foreach (OrderStatus::cases() as $status) {
            self::assertGreaterThan(
                0,
                $this->rowCount('orders', 'status = :status', ['status' => $status->value]),
                \sprintf('Статус %s обязан быть в наборе.', $status->value),
            );
        }

        // История заказа заканчивается его текущим статусом.
        self::assertSame(0, $this->rowCount(
            'orders o',
            'o.status <> (SELECT h.to_status FROM order_status_history h WHERE h.order_id = o.id ORDER BY h.occurred_at DESC LIMIT 1)',
        ));

        // Активных назначений ровно три — по одному на курьера.
        self::assertSame(3, $this->rowCount('assignments', "status IN ('assigned', 'accepted', 'picked_up')"));
        self::assertSame(14, $this->rowCount('assignments'));

        // Геоточки и позиции активного назначения.
        self::assertSame(3, $this->rowCount('tracking_points'));
        self::assertSame(1, $this->rowCount('assignment_positions'));
        self::assertSame(1, $this->rowCount('courier_last_positions', 'courier_id = (SELECT courier_id FROM assignments WHERE status = :status)', ['status' => 'picked_up']));

        // Побочных эффектов нет: журнал событий не вырос.
        self::assertSame($outboxBefore, $this->rowCount('outbox_messages'));

        $display = $tester->getDisplay();
        self::assertStringContainsString('sender@courier.test', $display);
        self::assertStringContainsString('courier@courier.test', $display);
        self::assertStringContainsString('CRG-', $display);
        self::assertStringContainsString('trk_demo', $display);
    }

    #[Test]
    public function itProducesTheSameSetOnRepeatedRun(): void
    {
        $tester = $this->tester();

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        $first = $this->snapshot();

        self::assertSame(Command::SUCCESS, $tester->execute([]));

        self::assertSame($first, $this->snapshot());
    }

    #[Test]
    public function itRefusesToRunOutsideAllowedEnvironments(): void
    {
        $command = new DemoDataCommand(
            $this->entityManager(),
            self::getContainer()->get(\App\Application\Tracking\Port\TrackingLinkIssuer::class),
            'prod',
            'password',
            ['dev', 'test'],
        );

        $tester = new CommandTester($command);
        $usersBefore = $this->rowCount('users');
        $ordersBefore = $this->rowCount('orders');

        self::assertSame(Command::FAILURE, $tester->execute([]));
        self::assertStringContainsString('запрещены', $tester->getDisplay());

        // База не изменилась: отказ происходит до очистки и записи.
        self::assertSame($usersBefore, $this->rowCount('users'));
        self::assertSame($ordersBefore, $this->rowCount('orders'));
    }

    #[Test]
    public function itVerifiesThePublishedPassword(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute([]));

        $hash = (string) $this->connection()->fetchOne('SELECT password FROM users WHERE email = :email', ['email' => 'courier@courier.test']);
        $passwords = self::getContainer()->get(PasswordVerifier::class);
        \assert($passwords instanceof PasswordVerifier);

        self::assertTrue($passwords->verify('password', $hash));
    }

    #[Test]
    public function itProvidesDataForTheDefaultReportPeriod(): void
    {
        self::assertSame(Command::SUCCESS, $this->tester()->execute([]));

        $report = self::getContainer()->get(GetOrderReport::class);
        \assert($report instanceof GetOrderReport);

        $result = $report(null, null);

        self::assertGreaterThan(0, $result->totals->ordersCreated);
        self::assertGreaterThan(0, $result->couriers->shiftHours);
        self::assertSame('RUB', $result->currency);
    }

    private function tester(): CommandTester
    {
        $command = self::getContainer()->get(DemoDataCommand::class);
        \assert($command instanceof DemoDataCommand);

        return new CommandTester($command);
    }

    /**
     * Снимок набора: количества и ключи, по которым видно повторяемость.
     *
     * @return array<string, mixed>
     */
    private function snapshot(): array
    {
        return [
            'users' => $this->rowCount('users'),
            'zones' => $this->rowCount('zones'),
            'orders' => $this->rowCount('orders'),
            'history' => $this->rowCount('order_status_history'),
            'assignments' => $this->rowCount('assignments'),
            'points' => $this->rowCount('tracking_points'),
            'numbers' => $this->connection()->fetchFirstColumn('SELECT number FROM orders ORDER BY number'),
            'tracking' => $this->connection()->fetchFirstColumn('SELECT tracking_code FROM orders ORDER BY tracking_code'),
        ];
    }

    /**
     * @param array<string, mixed> $params
     */
    private function rowCount(string $table, string $where = '', array $params = []): int
    {
        $sql = 'SELECT count(*) FROM '.$table.('' === $where ? '' : ' WHERE '.$where);

        return (int) $this->connection()->fetchOne($sql, $params);
    }

    private function connection(): Connection
    {
        return $this->entityManager()->getConnection();
    }

    private function entityManager(): EntityManagerInterface
    {
        $manager = self::getContainer()->get(EntityManagerInterface::class);
        \assert($manager instanceof EntityManagerInterface);

        return $manager;
    }
}
