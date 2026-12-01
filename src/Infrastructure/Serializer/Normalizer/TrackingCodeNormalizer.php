<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer\Normalizer;

use App\Domain\Order\TrackingCode;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Представление кода трекинга в API: строка `trk_...`.
 *
 * Код — непрозрачный идентификатор без персональных данных, поэтому наружу
 * уходит его значение, а не объект-значение домена.
 */
final class TrackingCodeNormalizer implements NormalizerInterface
{
    /**
     * @param array<string, mixed> $context
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): string
    {
        \assert($data instanceof TrackingCode);

        return $data->value();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof TrackingCode;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [TrackingCode::class => true];
    }
}
