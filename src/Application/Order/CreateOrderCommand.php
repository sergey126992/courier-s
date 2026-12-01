<?php

declare(strict_types=1);

namespace App\Application\Order;

use App\Domain\Geography\Address;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\Parcel;

/**
 * Проверенный запрос на создание заказа.
 *
 * Сценарий не знает про HTTP: адреса, посылка и транспорт приходят
 * доменными объектами, а «сырой» JSON разбирает и валидирует слой запросов.
 */
final readonly class CreateOrderCommand
{
    public function __construct(
        public string $senderId,
        public Address $pickup,
        public Address $dropoff,
        public Parcel $parcel,
        public TransportType $transport,
        public ?LightTransportKind $lightTransportKind,
        public \DateTimeImmutable $requestedAt,
        public bool $isPaidParking = false,
    ) {
    }
}
