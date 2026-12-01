<?php

declare(strict_types=1);

namespace App\Infrastructure\Console;

use App\Infrastructure\Notifications\Amqp\NotificationOutcomeListener;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Потребитель обратных событий сервиса оповещений (`notification.sent`/`failed`).
 *
 * `--limit` останавливает чтение после указанного числа сообщений: нужен
 * проверкам и отладке. Без него команда работает до SIGTERM/SIGINT и
 * завершается корректно, не дожидаясь таймаута compose.
 */
#[AsCommand(name: 'notifier:consume-outcomes', description: 'Читает обратные события сервиса оповещений')]
final class ConsumeNotificationOutcomesCommand extends Command
{
    public function __construct(
        private readonly NotificationOutcomeListener $listener,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('limit', null, InputOption::VALUE_REQUIRED, 'Сколько сообщений обработать и выйти (0 — до остановки)', '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $limit = (int) $input->getOption('limit');
        $output->writeln('Читаю обратные события сервиса оповещений; остановка — SIGTERM/SIGINT.');
        $processed = $this->listener->consume(max(0, $limit));

        (new SymfonyStyle($input, $output))->success(\sprintf('Обработано сообщений: %d.', $processed));

        return Command::SUCCESS;
    }
}
