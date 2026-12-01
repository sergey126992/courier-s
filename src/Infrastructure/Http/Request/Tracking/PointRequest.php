<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Tracking;

use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Геоточка или heartbeat (ЧТЗ 8.4).
 *
 * Координаты проверяются по диапазону и точности (FR-TRK-103), время —
 * по формату; «будущее сверх допуска» и порядок точек проверяет домен.
 */
final readonly class PointRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'error.latitude.required')]
        #[Assert\Range(min: -90, max: 90, notInRangeMessage: 'error.latitude.range')]
        public ?float $latitude = null,
        #[Assert\NotNull(message: 'error.longitude.required')]
        #[Assert\Range(min: -180, max: 180, notInRangeMessage: 'error.longitude.range')]
        public ?float $longitude = null,
        public ?string $recorded_at = null,
    ) {
    }

    #[Assert\Callback]
    public function validatePrecision(ExecutionContextInterface $context): void
    {
        foreach (['latitude' => $this->latitude, 'longitude' => $this->longitude] as $field => $value) {
            if (null === $value) {
                continue;
            }

            if (abs($value - round($value, 6)) > 1e-9) {
                $context->buildViolation('error.coordinates.precision')
                    ->atPath($field)
                    ->addViolation();
            }
        }
    }

    #[Assert\Callback]
    public function validateRecordedAt(ExecutionContextInterface $context): void
    {
        if (null === $this->recorded_at) {
            return;
        }

        try {
            new \DateTimeImmutable($this->recorded_at);
        } catch (\Exception) {
            $context->buildViolation('error.recorded_at.format')
                ->atPath('recorded_at')
                ->addViolation();
        }
    }
}
