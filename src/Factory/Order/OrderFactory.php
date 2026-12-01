<?php

declare(strict_types=1);

namespace App\Factory\Order;

use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\Role;
use App\Domain\Identity\TransportType;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\OrderStatus;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Factory\Geography\ZoneFactory;
use App\Factory\Identity\UserFactory;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Symfony\Component\Uid\Uuid;
use Zenstruck\Foundry\Persistence\PersistentObjectFactory;

/**
 * Фабрика заказов для демонстрационных данных и тестов.
 *
 * Адрес, посылка и цена принимаются доменными объектами, а в структуры
 * хранения (`jsonb`) их переводит `normalizeParameter`: фабрика не имеет
 * доступа к сервисам, поэтому формат совпадает с маппером заказа и описан
 * здесь в одном месте. Доменные объекты гарантируют инварианты: адрес не
 * может быть пустым, а сумма строк разбивки — расходиться с итогом.
 *
 * @extends PersistentObjectFactory<OrderRecord>
 */
final class OrderFactory extends PersistentObjectFactory
{
    public static function class(): string
    {
        return OrderRecord::class;
    }

    protected function defaults(): array
    {
        $quote = self::sampleQuote();

        return [
            'id' => Uuid::v7(),
            'number' => OrderNumber::fromSequence(
                self::faker()->unique()->numberBetween(1, 999999),
                (int) self::faker()->year(),
            )->value(),
            'trackingCode' => TrackingCode::fromString(
                self::faker()->unique()->regexify('trk_[a-z0-9]{16}'),
            )->value(),
            'sender' => UserFactory::new(['role' => Role::Sender]),
            'zone' => ZoneFactory::new(),
            'transportType' => TransportType::OnFoot->value,
            'lightTransportKind' => null,
            'pickupAddress' => new Address('Тверской', 'Тверская улица', '1', new Coordinates(55.7576, 37.6054)),
            'dropoffAddress' => new Address('Арбат', 'Улица Арбат', '10', new Coordinates(55.7515, 37.5938)),
            'parcel' => new Parcel(1500, 30, 20, 10, Money::rub(500000)),
            'priceAmount' => $quote->total()->amount(),
            'priceCurrency' => $quote->total()->currency(),
            'priceBreakdown' => $quote,
            'distanceKm' => number_format($quote->distance()->kilometers(), 3, '.', ''),
            'etaMinutes' => $quote->etaMinutes(),
            'requestedAt' => new \DateTimeImmutable('-1 hour'),
            'status' => OrderStatus::Created,
        ];
    }

    /**
     * Переводит доменные значения в структуры хранения записи заказа.
     */
    protected function normalizeParameter(string $field, mixed $value): mixed
    {
        return match ($field) {
            'pickupAddress', 'dropoffAddress' => $value instanceof Address ? self::addressToStorage($value) : $value,
            'parcel' => $value instanceof Parcel ? self::parcelToStorage($value) : $value,
            'priceBreakdown' => $value instanceof PriceQuote ? self::breakdownToStorage($value) : $value,
            default => parent::normalizeParameter($field, $value),
        };
    }

    /**
     * Пример расчёта: итог равен сумме строк разбивки.
     */
    private static function sampleQuote(): PriceQuote
    {
        return new PriceQuote(
            TransportType::OnFoot,
            null,
            Distance::fromKilometers(2.5),
            30,
            Money::rub(15000),
            [
                new BreakdownLine(BreakdownCode::Base, BreakdownCode::Base->label(), Money::rub(9900)),
                new BreakdownLine(BreakdownCode::Distance, BreakdownCode::Distance->label(), Money::rub(5100)),
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private static function addressToStorage(Address $address): array
    {
        return [
            'district' => $address->district(),
            'street' => $address->street(),
            'house' => $address->house(),
            'coordinates' => [
                'latitude' => $address->coordinates()->latitude(),
                'longitude' => $address->coordinates()->longitude(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function parcelToStorage(Parcel $parcel): array
    {
        $declaredValue = $parcel->declaredValue();

        return [
            'weight_grams' => $parcel->weightGrams(),
            'dimensions' => [
                'length' => $parcel->lengthCm(),
                'width' => $parcel->widthCm(),
                'height' => $parcel->heightCm(),
            ],
            'declared_value' => null === $declaredValue ? null : [
                'amount' => $declaredValue->amount(),
                'currency' => $declaredValue->currency(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function breakdownToStorage(PriceQuote $quote): array
    {
        $lines = [];

        foreach ($quote->lines() as $line) {
            $lines[] = [
                'code' => $line->code()->value,
                'label' => $line->label(),
                'amount' => [
                    'amount' => $line->amount()->amount(),
                    'currency' => $line->amount()->currency(),
                ],
            ];
        }

        return ['lines' => $lines];
    }
}
