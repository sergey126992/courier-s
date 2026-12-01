<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Pricing;

use Symfony\Component\Validator\Constraints as Assert;

/**
 * Габариты посылки в сантиметрах.
 *
 * Имена полей совпадают с контрактом API (`snake_case`): объект запроса —
 * граница HTTP-слоя, поэтому приведение имён живёт здесь, а не в сериализаторе.
 */
final readonly class DimensionsPayload
{
    public function __construct(
        #[Assert\NotNull(message: 'error.dimensions.required')]
        #[Assert\Type(type: 'integer', message: 'error.dimensions.type')]
        #[Assert\Positive(message: 'error.dimensions.positive')]
        public ?int $length = null,
        #[Assert\NotNull(message: 'error.dimensions.required')]
        #[Assert\Type(type: 'integer', message: 'error.dimensions.type')]
        #[Assert\Positive(message: 'error.dimensions.positive')]
        public ?int $width = null,
        #[Assert\NotNull(message: 'error.dimensions.required')]
        #[Assert\Type(type: 'integer', message: 'error.dimensions.type')]
        #[Assert\Positive(message: 'error.dimensions.positive')]
        public ?int $height = null,
    ) {
    }
}
