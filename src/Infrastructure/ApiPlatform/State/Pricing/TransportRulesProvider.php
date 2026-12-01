<?php

declare(strict_types=1);

namespace App\Infrastructure\ApiPlatform\State\Pricing;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\Infrastructure\ApiPlatform\Resource\Pricing\TransportRulesResource;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Список правил транспорта из конфигурации.
 *
 * Провайдер только раскладывает типизированные значения по ресурсу: ни
 * расчёта, ни записи здесь нет.
 *
 * @implements ProviderInterface<TransportRulesResource>
 */
final readonly class TransportRulesProvider implements ProviderInterface
{
    /**
     * @param array{transports: array<string, array<string, mixed>>} $pricing
     */
    public function __construct(
        #[Autowire('%courier.pricing%')]
        private array $pricing,
    ) {
    }

    /**
     * @param array<string, mixed> $uriVariables
     * @param array<string, mixed> $context
     *
     * @return list<TransportRulesResource>
     */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $rules = [];

        foreach ($this->pricing['transports'] as $transport => $params) {
            $rules[] = new TransportRulesResource(
                (string) $transport,
                (int) $params['max_weight_grams'],
                (float) $params['max_radius_km'],
                ['amount' => (int) $params['base_rate_minor'], 'currency' => 'RUB'],
                ['amount' => (int) $params['rate_per_km_minor'], 'currency' => 'RUB'],
                [
                    'speed_km_h' => (float) $params['speed_km_h'],
                    'peak_speed_km_h' => null === $params['peak_speed_km_h'] ? null : (float) $params['peak_speed_km_h'],
                    'peak_surcharge' => (float) $params['peak_surcharge'],
                ],
                (int) $params['handling_minutes'],
                null === $params['parking_fee_minor'] ? null : ['amount' => (int) $params['parking_fee_minor'], 'currency' => 'RUB'],
                array_map(static fn (mixed $speed): float => (float) $speed, $params['kind_speeds']),
            );
        }

        return $rules;
    }
}
