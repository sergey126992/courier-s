<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Pricing;

use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Запрос предварительного расчёта (ЧТЗ «Расчёт стоимости и ETA», раздел 7).
 *
 * Имена полей — как в контракте API: `snake_case`. Вид лёгкого транспорта
 * обязателен только для типа «лёгкий» и запрещён для остальных — проверка
 * на уровне полей, чтобы клиент получил 422 с указанием поля.
 */
final readonly class EstimateRequest
{
    public function __construct(
        #[Assert\NotBlank(message: 'error.transport.required')]
        #[Assert\Choice(callback: [self::class, 'transportValues'], message: 'error.transport.choice')]
        public string $transport = '',
        #[Assert\Choice(callback: [self::class, 'lightTransportKindValues'], message: 'error.light_kind.choice')]
        public ?string $light_vehicle_kind = null,
        #[Assert\NotNull(message: 'error.distance.required')]
        #[Assert\Positive(message: 'error.distance.positive')]
        #[Assert\Regex(pattern: '/^\d+(\.\d{1,2})?$/', message: 'error.distance.precision')]
        public ?float $distance_km = null,
        #[Assert\NotNull(message: 'error.parcel.required')]
        #[Assert\Valid]
        public ?ParcelPayload $parcel = null,
        #[Assert\Valid]
        public ?MoneyPayload $declared_value = null,
        public ?string $requested_at = null,
        #[Assert\Type(type: 'bool', message: 'error.paid_parking.type')]
        public bool $is_paid_parking = false,
    ) {
    }

    /**
     * Момент запроса — ISO 8601 с офсетом или без.
     */
    #[Assert\Callback]
    public function validateRequestedAt(ExecutionContextInterface $context): void
    {
        if (null === $this->requested_at) {
            return;
        }

        try {
            new \DateTimeImmutable($this->requested_at);
        } catch (\Exception) {
            $context->buildViolation('error.requested_at.format')
                ->atPath('requested_at')
                ->addViolation();
        }
    }

    /**
     * Допустимые типы транспорта — из перечисления, а не из литералов.
     *
     * @return list<string>
     */
    public static function transportValues(): array
    {
        return array_map(static fn (TransportType $type): string => $type->value, TransportType::cases());
    }

    /**
     * Допустимые виды лёгкого транспорта — из перечисления.
     *
     * @return list<string>
     */
    public static function lightTransportKindValues(): array
    {
        return array_map(static fn (LightTransportKind $kind): string => $kind->value, LightTransportKind::cases());
    }

    /**
     * Вид лёгкого транспорта допустим только вместе с типом «лёгкий».
     */
    #[Assert\Callback]
    public function validateLightVehicleKind(ExecutionContextInterface $context): void
    {
        if (TransportType::Light->value === $this->transport && null === $this->light_vehicle_kind) {
            $context->buildViolation('error.light_kind.required')
                ->atPath('light_vehicle_kind')
                ->addViolation();
        }

        if (TransportType::Light->value !== $this->transport && null !== $this->light_vehicle_kind) {
            $context->buildViolation('error.light_kind.forbidden')
                ->atPath('light_vehicle_kind')
                ->addViolation();
        }
    }
}
