<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer\Normalizer;

use App\Domain\Pricing\Money;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Представление денежной суммы в API: минорные единицы и код валюты.
 *
 * Доменный объект наружу не отдаётся: клиент получает ровно два поля контракта.
 * Тег `serializer.normalizer` ставится автоматически атрибутом.
 */
final class MoneyNormalizer implements NormalizerInterface
{
    /**
     * @param array<string, mixed> $context
     *
     * @return array{amount: int, currency: string}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof Money);

        return [
            'amount' => $data->amount(),
            'currency' => $data->currency(),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Money;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [Money::class => true];
    }
}
