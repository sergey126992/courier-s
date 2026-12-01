<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\Resource\Tracking;

use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Get;
use App\Infrastructure\ApiPlatform\State\Tracking\PublicTrackingProvider;
use Symfony\Component\Serializer\Attribute\Groups;

/**
 * Публичный трекинг по подписанной ссылке (FR-TRK-134, ЧТЗ 8.6).
 *
 * Состав ответа закрыт белым списком: статус, срок, район и время обновления.
 * Ни адреса, ни координат, ни цены, ни номера заказа в ресурсе нет, поэтому
 * лишние данные не могут попасть в ответ даже по ошибке.
 */
#[ApiResource(
    shortName: 'Tracking',
    operations: [
        new Get(
            uriTemplate: '/tracking/{code}',
            provider: PublicTrackingProvider::class,
        ),
    ],
    normalizationContext: ['groups' => ['tracking:public'], 'skip_null_values' => false],
)]
final readonly class PublicTrackingResource
{
    public function __construct(
        #[Groups(['tracking:public'])]
        public string $status,
        #[Groups(['tracking:public'])]
        public string $statusLabel,
        #[Groups(['tracking:public'])]
        public ?int $etaMinutes,
        #[Groups(['tracking:public'])]
        public ?\DateTimeImmutable $etaAt,
        #[Groups(['tracking:public'])]
        public string $district,
        #[Groups(['tracking:public'])]
        public \DateTimeImmutable $updatedAt,
    ) {
    }
}
