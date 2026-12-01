<?php

declare(strict_types=1);

namespace App\Infrastructure\Persistence\Doctrine\Mapper\Order;

use App\Domain\Geography\Address;
use App\Domain\Geography\Coordinates;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Order;
use App\Domain\Order\OrderNumber;
use App\Domain\Order\TrackingCode;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Infrastructure\Persistence\Doctrine\Entity\Geography\ZoneRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use App\Infrastructure\Persistence\Doctrine\Entity\Order\OrderRecord;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Uid\Uuid;

/**
 * Маппинг «запись заказа ↔ доменный агрегат».
 *
 * Собран в одном месте: структуры `jsonb` (адреса, посылка, разбивка) описаны
 * ровно так, как их читает домен, поэтому сохранение и восстановление
 * симметричны и не теряют данные.
 */
final readonly class OrderMapper
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Восстанавливает агрегат из записи.
     */
    public function toDomain(OrderRecord $record): Order
    {
        $transport = TransportType::from($record->transportType());
        $kind = null === $record->lightTransportKind() ? null : LightTransportKind::from($record->lightTransportKind());

        return new Order(
            $record->id()->toRfc4122(),
            OrderNumber::fromString($record->number()),
            TrackingCode::fromString($record->trackingCode()),
            $record->sender()->id()->toRfc4122(),
            self::addressFromStorage($record->pickupAddress()),
            self::addressFromStorage($record->dropoffAddress()),
            self::parcelFromStorage($record->parcel()),
            $transport,
            $kind,
            self::quoteFromRecord($record, $transport, $kind),
            $record->zone()->code(),
            $record->requestedAt(),
            $record->createdAt(),
            $record->updatedAt(),
            $record->status(),
            $record->cancelledAt(),
        );
    }

    /**
     * Создаёт запись для нового заказа.
     *
     * Зона и отправитель берутся по идентификаторам: домен хранит код зоны,
     * а связь в базе — по первичному ключу.
     */
    public function toRecord(Order $order): OrderRecord
    {
        $zone = $this->entityManager->getRepository(ZoneRecord::class)->findOneBy(['code' => $order->zoneCode()]);

        if (!$zone instanceof ZoneRecord) {
            throw new \DomainException(\sprintf('Зона "%s" не найдена: заказ не может ссылаться на неизвестную зону.', $order->zoneCode()));
        }

        $sender = $this->entityManager->getReference(UserRecord::class, Uuid::fromString($order->senderId()));
        \assert($sender instanceof UserRecord);

        return new OrderRecord(
            Uuid::fromString($order->id()),
            $order->number()->value(),
            $order->trackingCode()->value(),
            $sender,
            $zone,
            $order->transport()->value,
            $order->lightTransportKind()?->value,
            self::addressToStorage($order->pickupAddress()),
            self::addressToStorage($order->dropoffAddress()),
            self::parcelToStorage($order->parcel()),
            $order->quote()->total()->amount(),
            $order->quote()->total()->currency(),
            self::breakdownToStorage($order->quote()),
            \sprintf('%.3F', $order->quote()->distance()->kilometers()),
            $order->quote()->etaMinutes(),
            $order->requestedAt(),
            $order->status(),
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
     * @param array<string, mixed> $stored
     */
    private static function addressFromStorage(array $stored): Address
    {
        /** @var array<string, mixed> $coordinates */
        $coordinates = $stored['coordinates'] ?? [];

        return new Address(
            (string) ($stored['district'] ?? ''),
            (string) ($stored['street'] ?? ''),
            (string) ($stored['house'] ?? ''),
            new Coordinates((float) ($coordinates['latitude'] ?? 0.0), (float) ($coordinates['longitude'] ?? 0.0)),
        );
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
     * @param array<string, mixed> $stored
     */
    private static function parcelFromStorage(array $stored): Parcel
    {
        /** @var array<string, mixed> $dimensions */
        $dimensions = $stored['dimensions'] ?? [];
        /** @var array<string, mixed>|null $declared */
        $declared = $stored['declared_value'] ?? null;

        return new Parcel(
            (int) ($stored['weight_grams'] ?? 0),
            (int) ($dimensions['length'] ?? 0),
            (int) ($dimensions['width'] ?? 0),
            (int) ($dimensions['height'] ?? 0),
            null === $declared ? null : Money::fromMinor((int) ($declared['amount'] ?? 0), (string) ($declared['currency'] ?? 'RUB')),
        );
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

    private static function quoteFromRecord(OrderRecord $record, TransportType $transport, ?LightTransportKind $kind): PriceQuote
    {
        $stored = $record->priceBreakdown();
        /** @var list<array<string, mixed>> $storedLines */
        $storedLines = \is_array($stored['lines'] ?? null) ? array_values($stored['lines']) : [];
        $lines = [];

        foreach ($storedLines as $line) {
            /** @var array<string, mixed> $money */
            $money = \is_array($line['amount'] ?? null) ? $line['amount'] : [];

            $lines[] = new BreakdownLine(
                BreakdownCode::from((string) ($line['code'] ?? BreakdownCode::Base->value)),
                (string) ($line['label'] ?? ''),
                Money::fromMinor((int) ($money['amount'] ?? 0), (string) ($money['currency'] ?? $record->priceCurrency())),
            );
        }

        return new PriceQuote(
            $transport,
            $kind,
            Distance::fromKilometers((float) $record->distanceKm()),
            $record->etaMinutes(),
            Money::fromMinor($record->priceAmount(), $record->priceCurrency()),
            $lines,
        );
    }
}
