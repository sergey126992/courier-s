<?php

declare(strict_types=1);

namespace App\Tests\Integration\Order;

use App\Application\Order\Port\OrderNumberGenerator;
use App\Domain\Order\OrderStatus;
use App\Tests\Support\Order\OrderScenarioTrait;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Сохранение заказа без потерь: домен → запись → домен.
 *
 * Проверяются все поля агрегата, `jsonb`-структуры, деньги и время: расхождение
 * маппинга сломалось бы здесь, а не в продакшене.
 */
final class OrderMappingTest extends KernelTestCase
{
    use OrderScenarioTrait;

    #[Test]
    public function itRoundTripsOrderWithoutLoss(): void
    {
        self::bootKernel();
        $senderId = $this->actor('mapping@example.com');
        $this->zone();

        $original = $this->createOrder($senderId);
        $restored = $this->orders()->get($original->id());

        self::assertSame($original->id(), $restored->id());
        self::assertSame($original->number()->value(), $restored->number()->value());
        self::assertSame($original->trackingCode()->value(), $restored->trackingCode()->value());
        self::assertSame($original->senderId(), $restored->senderId());
        self::assertSame('center', $restored->zoneCode());
        self::assertTrue($original->pickupAddress()->equals($restored->pickupAddress()), 'Адрес забора вернулся без потерь.');
        self::assertTrue($original->dropoffAddress()->equals($restored->dropoffAddress()), 'Адрес доставки вернулся без потерь.');
        self::assertSame($original->parcel()->weightGrams(), $restored->parcel()->weightGrams());
        self::assertSame($original->parcel()->lengthCm(), $restored->parcel()->lengthCm());
        self::assertSame(500000, $restored->parcel()->declaredValue()?->amount());
        self::assertSame($original->transport(), $restored->transport());
        self::assertNull($restored->lightTransportKind());
        self::assertSame($original->quote()->total()->amount(), $restored->quote()->total()->amount());
        self::assertSame('RUB', $restored->quote()->total()->currency());
        self::assertSame($original->quote()->etaMinutes(), $restored->quote()->etaMinutes());
        self::assertSame($original->quote()->distance()->kilometers(), $restored->quote()->distance()->kilometers());
        self::assertSame(\count($original->quote()->lines()), \count($restored->quote()->lines()));
        self::assertSame('Базовая ставка', $restored->quote()->lines()[0]->label());
        self::assertSame(19900, array_sum(array_map(
            static fn ($line): int => $line->amount()->amount(),
            $restored->quote()->lines(),
        )));
        self::assertSame(
            $original->requestedAt()->format('Y-m-d H:i:s'),
            $restored->requestedAt()->format('Y-m-d H:i:s'),
        );
        self::assertSame(OrderStatus::Created, $restored->status());
        self::assertNull($restored->cancelledAt());
    }

    #[Test]
    public function itStoresMoneyAndStructuresInExpectedColumns(): void
    {
        self::bootKernel();
        $senderId = $this->actor('mapping-columns@example.com');
        $this->zone();

        $order = $this->createOrder($senderId);

        /** @var Connection $connection */
        $connection = $this->entityManager()->getConnection();
        $row = $connection->fetchAssociative(
            'SELECT price_amount, price_currency, jsonb_typeof(pickup_address) AS pickup_type, jsonb_typeof(parcel) AS parcel_type, jsonb_typeof(price_breakdown) AS breakdown_type, status FROM orders WHERE id = :id',
            ['id' => $order->id()],
        );

        self::assertIsArray($row);
        self::assertSame(19900, (int) $row['price_amount']);
        self::assertSame('RUB', $row['price_currency']);
        self::assertSame('object', $row['pickup_type']);
        self::assertSame('object', $row['parcel_type']);
        self::assertSame('object', $row['breakdown_type']);
        self::assertSame('created', $row['status']);
    }

    #[Test]
    public function itGeneratesNumbersFromDatabaseSequence(): void
    {
        self::bootKernel();

        $generator = self::getContainer()->get('app.test.order_number_generator');
        self::assertInstanceOf(OrderNumberGenerator::class, $generator);

        $first = $generator->next();
        $second = $generator->next();

        self::assertMatchesRegularExpression('/^CRG-\d{4}-\d{6}$/', $first->value());
        self::assertSame($second->sequence(), $first->sequence() + 1, 'Последовательность выдаёт номера по порядку.');
    }

    #[Test]
    public function itTreatsUnknownOrderAsNotFound(): void
    {
        self::bootKernel();

        self::assertNull($this->orders()->findById('01a20000-0000-7000-8000-000000000000'));
        self::assertNull($this->orders()->findById('not-a-uuid'));
    }
}
