<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use Doctrine\DBAL\Connection;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Список событий журнала, отклонённых контрактом (пункт 26 плана).
 *
 * `last_error` показывает код (`EVENT_CONTRACT_INVALID`, `EVENT_CONTRACT_UNKNOWN`),
 * число попыток и время следующей попытки — событие при этом не теряется.
 */
#[AsCommand(name: 'outbox:failed', description: 'Показывает события журнала, отклонённые контрактом')]
final class OutboxFailedCommand extends Command
{
    public function __construct(
        private readonly Connection $connection,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rows = $this->connection->fetchAllAssociative(
            'SELECT event_type, last_error, attempts, available_at, occurred_at
             FROM outbox_messages
             WHERE last_error IS NOT NULL
             ORDER BY occurred_at DESC
             LIMIT 50',
        );

        $ui = new SymfonyStyle($input, $output);

        if ([] === $rows) {
            $ui->success('Нет событий, отклонённых контрактом.');

            return Command::SUCCESS;
        }

        $ui->table(
            ['event_type', 'last_error', 'attempts', 'available_at', 'occurred_at'],
            array_map(static fn (array $row): array => array_map(strval(...), array_values($row)), $rows),
        );

        return Command::SUCCESS;
    }
}
