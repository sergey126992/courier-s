<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Resource\Order;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Infrastructure\ApiPlatform\State\Order\OrderCardProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Карточка заказа для чтения (ADR-0004: чтение декларативно).
 *
 * Наружу отдаётся проекция: суммы — целые минорные единицы, координаты и код
 * трекинга — через нормализаторы объектов-значений. Служебные поля записи
 * хранения (версии, внутренние идентификаторы) и лишние персональные данные
 * в ресурс не попадают вовсе, поэтому «забыть вырезать» их невозможно.
 */
#[ApiResource(
    shortName: 'Order',
    operations: [
        new Get(
            uriTemplate: '/orders/{id}',
            provider: OrderCardProvider::class,
        ),
    ],
    normalizationContext: ['groups' => ['order:read'], 'skip_null_values' => false],
)]
final readonly class OrderCardResource
{
    /**
     * @param array{amount: int, currency: string}                                                      $price
     * @param list<array{code: string, label: string, amount: int}>                                     $breakdown
     * @param array{district: string, street: string, house: string, coordinates: array<string, float>} $pickup
     * @param array{district: string, street: string, house: string, coordinates: array<string, float>} $dropoff
     */
    public function __construct(
        #[Groups(['order:read'])]
        public string $id,
        #[Groups(['order:read'])]
        public string $number,
        #[Groups(['order:read'])]
        public string $trackingCode,
        #[Groups(['order:read'])]
        public string $status,
        #[Groups(['order:read'])]
        public string $transport,
        #[Groups(['order:read'])]
        public ?string $lightVehicleKind,
        #[Groups(['order:read'])]
        public float $distanceKm,
        #[Groups(['order:read'])]
        public int $etaMinutes,
        #[Groups(['order:read'])]
        public array $price,
        #[Groups(['order:read'])]
        public array $breakdown,
        #[Groups(['order:read'])]
        public array $pickup,
        #[Groups(['order:read'])]
        public array $dropoff,
        #[Groups(['order:read'])]
        public \DateTimeImmutable $requestedAt,
        #[Groups(['order:read'])]
        public \DateTimeImmutable $createdAt,
        #[Groups(['order:read'])]
        public \DateTimeImmutable $updatedAt,
        #[Groups(['order:read'])]
        public ?\DateTimeImmutable $cancelledAt,
    ) {
    }
}
