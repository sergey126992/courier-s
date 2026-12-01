<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer\Normalizer;

use App\Domain\Pricing\BreakdownLine;
use App\Domain\Pricing\Money;
use App\Domain\Pricing\PriceQuote;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerAwareTrait;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Ответ расчёта: стабильные поля контракта (ЧТЗ, раздел 7).
 *
 * Строки разбивки отдаются все, включая нулевые — клиент видит структуру цены.
 * Суммы — целые минорные единицы, итог равен сумме строк по построению модели.
 */
final class PriceQuoteNormalizer implements NormalizerInterface, NormalizerAwareInterface
{
    use NormalizerAwareTrait;

    /**
     * @param array<string, mixed> $context
     *
     * @return array{
     *     transport: string,
     *     light_vehicle_kind: string|null,
     *     distance_km: float,
     *     eta_minutes: int,
     *     price: array{amount: int, currency: string},
     *     breakdown: list<array{code: string, label: string, amount: int}>
     * }
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof PriceQuote);

        $breakdown = array_map(
            fn (BreakdownLine $line): array => [
                'code' => $line->code()->value,
                'label' => $line->label(),
                // Контракт ЧТЗ: сумма строки — целые минорные единицы,
                // валюта указана один раз в итоговой цене.
                'amount' => $line->amount()->amount(),
            ],
            $data->lines(),
        );

        return [
            'transport' => $data->transport()->value,
            'light_vehicle_kind' => $data->lightTransportKind()?->value,
            'distance_km' => $data->distance()->kilometers(),
            'eta_minutes' => $data->etaMinutes(),
            'price' => $this->normalizeMoney($data->total(), $format, $context),
            'breakdown' => $breakdown,
        ];
    }

    /**
     * Сумма нормализуется общим правилом Money — здесь только проверка типа.
     *
     * @param array<string, mixed> $context
     *
     * @return array{amount: int, currency: string}
     */
    private function normalizeMoney(Money $money, ?string $format, array $context): array
    {
        $normalized = $this->normalizer->normalize($money, $format, $context);
        \assert(\is_array($normalized));

        return [
            'amount' => (int) ($normalized['amount'] ?? 0),
            'currency' => (string) ($normalized['currency'] ?? ''),
        ];
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof PriceQuote;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [PriceQuote::class => true];
    }
}
