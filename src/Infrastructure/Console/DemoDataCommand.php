<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Application\Tracking\Port\TrackingLinkIssuer;
use App\Story\DemoStory;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Наполнение базы демонстрационным набором (пункт 38 плана).
 *
 * Команда доступна только в окружениях из `courier.demo.environments`: в
 * production она завершается ошибкой до записи. Перед наполнением очищаются
 * только таблицы демонстрационного набора — в порядке, где зависимые строки
 * удаляются первыми, поэтому внешние ключи не ломаются. Журналы событий,
 * входящих сообщений и проекции уведомлений не трогаются.
 *
 * Повторный запуск даёт тот же набор по смыслу: почты, коды зон, номера
 * заказов и коды трекинга фиксированы, а даты строятся от начала месяца.
 */
#[AsCommand(
    name: 'courier:demo-data',
    description: 'Очищает демонстрационные таблицы и наполняет их набором для показа',
)]
final class DemoDataCommand extends Command
{
    /**
     * Таблицы демонстрационного набора: от зависимых к независимым.
     *
     * `RESTART IDENTITY` сбрасывает счётчики, `CASCADE` страхует порядок: если
     * появится новая зависимая таблица, очистка не упадёт на внешнем ключе.
     *
     * @var list<string>
     */
    private const array DEMO_TABLES = [
        'tracking_points',
        'assignment_positions',
        'courier_last_positions',
        'assignments',
        'order_status_history',
        'orders',
        'courier_shifts',
        'courier_profiles',
        'sender_profiles',
        'password_reset_tokens',
        'idempotency_keys',
        'service_areas',
        'users',
        'zones',
    ];

    /**
     * @param list<string> $environments окружения, где наполнение разрешено
     */
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly TrackingLinkIssuer $trackingLinks,
        #[Autowire('%kernel.environment%')]
        private readonly string $environment,
        #[Autowire('%courier.demo.password%')]
        private readonly string $password,
        #[Autowire('%courier.demo.environments%')]
        private readonly array $environments,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $ui = new SymfonyStyle($input, $output);

        if (!\in_array($this->environment, $this->environments, true)) {
            $ui->error(\sprintf(
                'Демонстрационные данные запрещены в окружении "%s": разрешены %s.',
                $this->environment,
                implode(', ', $this->environments),
            ));

            return Command::FAILURE;
        }

        $this->truncate();

        (new DemoStory($this->password))->build();

        $this->printAccounts($ui);
        $this->printOrders($ui);
        $this->printCounts($ui);
        $this->printTrackingLink($ui);

        return Command::SUCCESS;
    }

    /**
     * Очистка набора: только демонстрационные таблицы и только в своём порядке.
     */
    private function truncate(): void
    {
        $this->connection()->executeStatement(\sprintf(
            'TRUNCATE TABLE %s RESTART IDENTITY CASCADE',
            implode(', ', self::DEMO_TABLES),
        ));

        // После очистки в единице работы не должно остаться прежних объектов.
        $this->entityManager->clear();
    }

    /**
     * Учётные записи демонстрации: логин, роль, транспорт и пароль.
     */
    private function printAccounts(SymfonyStyle $ui): void
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT u.email, u.role, p.transport_type, p.light_transport_kind FROM users u LEFT JOIN courier_profiles p ON p.user_id = u.id ORDER BY u.role, u.email',
        );

        $table = [];

        foreach ($rows as $row) {
            $table[] = [
                (string) $row['email'],
                (string) $row['role'],
                self::transportLabel($row),
                $this->password,
            ];
        }

        $ui->section('Учётные записи');
        $ui->table(['Логин', 'Роль', 'Транспорт', 'Пароль'], $table);
    }

    /**
     * Заказы по статусам: номер и код трекинга нужны сценарию показа.
     */
    private function printOrders(SymfonyStyle $ui): void
    {
        $rows = $this->connection()->fetchAllAssociative(
            'SELECT status, number, tracking_code FROM orders ORDER BY number',
        );

        $table = [];

        foreach ($rows as $row) {
            $table[] = [(string) $row['status'], (string) $row['number'], (string) $row['tracking_code']];
        }

        $ui->section('Заказы');
        $ui->table(['Статус', 'Номер', 'Код трекинга'], $table);
    }

    /**
     * Итоги наполнения: сколько создано сущностей набора.
     */
    private function printCounts(SymfonyStyle $ui): void
    {
        $ui->section('Итоги');
        $ui->table(['Сущность', 'Количество'], [
            ['Пользователи', $this->scalar('SELECT count(*) FROM users')],
            ['Профили курьеров', $this->scalar('SELECT count(*) FROM courier_profiles')],
            ['Зоны', $this->scalar('SELECT count(*) FROM zones')],
            ['Районы', $this->scalar('SELECT count(*) FROM service_areas')],
            ['Смены: открытые', $this->scalar('SELECT count(*) FROM courier_shifts WHERE ended_at IS NULL')],
            ['Смены: закрытые', $this->scalar('SELECT count(*) FROM courier_shifts WHERE ended_at IS NOT NULL')],
            ['Заказы', $this->scalar('SELECT count(*) FROM orders')],
            ['Строки истории статусов', $this->scalar('SELECT count(*) FROM order_status_history')],
            ['Назначения', $this->scalar('SELECT count(*) FROM assignments')],
            ['Геоточки', $this->scalar('SELECT count(*) FROM tracking_points')],
            ['Последние позиции курьеров', $this->scalar('SELECT count(*) FROM courier_last_positions')],
        ]);
    }

    /**
     * Публичная ссылка трекинга для заказа в работе: подписана и со сроком.
     */
    private function printTrackingLink(SymfonyStyle $ui): void
    {
        $code = $this->connection()->fetchOne(
            "SELECT tracking_code FROM orders WHERE status = 'picked_up' ORDER BY number LIMIT 1",
        );

        if (!\is_string($code)) {
            return;
        }

        $link = $this->trackingLinks->issue($code, new \DateTimeImmutable());

        $ui->text(\sprintf('Публичный трекинг заказа %s: %s', $code, $link['url']));
    }

    private function scalar(string $sql): int
    {
        return (int) $this->connection()->fetchOne($sql);
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function transportLabel(array $row): string
    {
        $transport = $row['transport_type'] ?? null;

        if (!\is_string($transport)) {
            return '—';
        }

        $kind = $row['light_transport_kind'] ?? null;

        return \is_string($kind) ? $transport.'/'.$kind : $transport;
    }

    private function connection(): Connection
    {
        return $this->entityManager->getConnection();
    }
}
