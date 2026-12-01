<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine;

use App\Application\Order\Port\OrderNumberGenerator;
use App\Domain\Order\OrderNumber;
use Doctrine\DBAL\Connection;
use Symfony\Component\Clock\ClockInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Номер заказа из последовательности базы (FR-ORD-105).
 *
 * `nextval` атомарен: два параллельных запроса не получат одинаковый номер.
 * Год берётся из часов приложения в часовом поясе приложения, чтобы номер
 * не «перескакивал» на будущий год в новогоднюю ночь.
 */
final readonly class OrderNumberSequenceGenerator implements OrderNumberGenerator
{
    /**
     * Имя последовательности номеров заказов.
     */
    public const string SEQUENCE = 'order_number_seq';

    public function __construct(
        private Connection $connection,
        private ClockInterface $clock,
        #[Autowire('%courier.timezone%')]
        private string $timezone,
    ) {
    }

    public function next(): OrderNumber
    {
        $sequence = (int) $this->connection->fetchOne(\sprintf('SELECT nextval(%s)', $this->connection->quote(self::SEQUENCE)));
        $year = (int) $this->clock->now()->setTimezone(new \DateTimeZone($this->timezone))->format('Y');

        return OrderNumber::fromSequence($sequence, $year);
    }
}
