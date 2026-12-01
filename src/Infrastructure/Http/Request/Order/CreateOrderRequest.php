<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Request\Order;

use App\Domain\Identity\TransportType;
use App\Infrastructure\Http\Request\Common\ChoiceValues;
use App\Infrastructure\Http\Request\Pricing\ParcelPayload;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Context\ExecutionContextInterface;

/**
 * Запрос на создание заказа (ЧТЗ 8.2).
 *
 * Тело строго из четырёх частей: адреса забора и доставки, посылка и транспорт.
 * Плоские поля в корне и поле зоны отклоняются — зону определяет сервер
 * по координатам забора (FR-GEO-113).
 */
final readonly class CreateOrderRequest
{
    public function __construct(
        #[Assert\NotNull(message: 'error.address.required')]
        #[Assert\Valid]
        public ?AddressRequest $pickup = null,
        #[Assert\NotNull(message: 'error.address.required')]
        #[Assert\Valid]
        public ?AddressRequest $dropoff = null,
        #[Assert\NotNull(message: 'error.parcel.required')]
        #[Assert\Valid]
        public ?ParcelPayload $parcel = null,
        #[Assert\NotBlank(message: 'error.transport.required')]
        #[Assert\Choice(callback: [ChoiceValues::class, 'transportTypes'], message: 'error.transport.choice')]
        public string $transport = '',
        #[Assert\Choice(callback: [ChoiceValues::class, 'lightTransportKinds'], message: 'error.light_kind.choice')]
        public ?string $light_vehicle_kind = null,
        public ?string $requested_at = null,
        #[Assert\Type(type: 'bool', message: 'error.paid_parking.type')]
        public bool $is_paid_parking = false,
    ) {
    }

    /**
     * Момент заявки — ISO 8601 с офсетом или без.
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
