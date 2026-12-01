<?php

declare(strict_types=1);

namespace App\Infrastructure\Serializer\Normalizer;

use App\Domain\Geography\Coordinates;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;

/**
 * Представление координат в API: широта и долгота с точностью хранения.
 *
 * Формат совпадает с тем, что принимает создание заказа, поэтому клиент
 * получает обратно ровно те же поля, что отправлял.
 */
final class CoordinatesNormalizer implements NormalizerInterface
{
    /**
     * @param array<string, mixed> $context
     *
     * @return array{latitude: float, longitude: float}
     */
    public function normalize(mixed $data, ?string $format = null, array $context = []): array
    {
        \assert($data instanceof Coordinates);

        return $data->toArray();
    }

    /**
     * @param array<string, mixed> $context
     */
    public function supportsNormalization(mixed $data, ?string $format = null, array $context = []): bool
    {
        return $data instanceof Coordinates;
    }

    /**
     * @return array<class-string, bool>
     */
    public function getSupportedTypes(?string $format): array
    {
        return [Coordinates::class => true];
    }
}
