<?php

declare(strict_types=1);

namespace App\Domain\Order;

use App\Domain\Geography\Address;
use App\Domain\Identity\Exception\InvalidTransportKind;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Order\Exception\OrderPriceMismatch;
use App\Domain\Order\Exception\OrderStatusTransitionNotAllowed;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use App\Domain\Security\Subject\OrderSubject;

/**
 * Агрегат заказа на доставку: адреса, посылка, зафиксированная цена и статус.
 *
 * Цена, прогноз и расстояние берутся из результата расчёта и не пересчитываются
 * задним числом (FR-ORD-103). Статус меняется только методом перехода: пара
 * «откуда → куда» проверяется доменом, и недопустимая пара даёт доменное
 * исключение с текущим статусом, а не ошибку базы (FR-ORD-123).
 */
final class Order implements OrderSubject
{
    public function __construct(
        private readonly string $id,
        private readonly OrderNumber $number,
        private readonly TrackingCode $trackingCode,
        private readonly string $senderId,
        private readonly Address $pickupAddress,
        private readonly Address $dropoffAddress,
        private readonly Parcel $parcel,
        private readonly TransportType $transport,
        private readonly ?LightTransportKind $lightTransportKind,
        private readonly PriceQuote $quote,
        private readonly string $zoneCode,
        private readonly \DateTimeImmutable $requestedAt,
        private readonly \DateTimeImmutable $createdAt,
        private \DateTimeImmutable $updatedAt,
        private OrderStatus $status = OrderStatus::Created,
        private ?\DateTimeImmutable $cancelledAt = null,
    ) {
        if ('' === trim($this->id)) {
            throw new \InvalidArgumentException('Идентификатор заказа обязателен.');
        }

        if ('' === trim($this->senderId)) {
            throw new \InvalidArgumentException('Отправитель заказа обязателен.');
        }

        if ('' === trim($this->zoneCode)) {
            throw new \InvalidArgumentException('Зона заказа определяется сервером и обязательна.');
        }

        self::assertTransportKind($this->transport, $this->lightTransportKind);
        self::assertQuoteMatches($this->transport, $this->lightTransportKind, $this->quote);

        if ((OrderStatus::Cancelled === $this->status) !== (null !== $this->cancelledAt)) {
            throw new \InvalidArgumentException('Момент отмены обязан соответствовать статусу «отменён».');
        }
    }

    /**
     * Идентификатор заказа.
     */
    public function id(): string
    {
        return $this->id;
    }

    /**
     * Человекочитаемый номер заказа.
     */
    public function number(): OrderNumber
    {
        return $this->number;
    }

    /**
     * Публичный код трекинга.
     */
    public function trackingCode(): TrackingCode
    {
        return $this->trackingCode;
    }

    /**
     * Идентификатор отправителя.
     */
    public function senderId(): string
    {
        return $this->senderId;
    }

    /**
     * Владелец заказа для проверки прав: отправитель.
     */
    public function ownerId(): string
    {
        return $this->senderId;
    }

    /**
     * Адрес забора.
     */
    public function pickupAddress(): Address
    {
        return $this->pickupAddress;
    }

    /**
     * Адрес доставки.
     */
    public function dropoffAddress(): Address
    {
        return $this->dropoffAddress;
    }

    /**
     * Посылка.
     */
    public function parcel(): Parcel
    {
        return $this->parcel;
    }

    /**
     * Тип транспорта.
     */
    public function transport(): TransportType
    {
        return $this->transport;
    }

    /**
     * Вид лёгкого транспорта, если он применим.
     */
    public function lightTransportKind(): ?LightTransportKind
    {
        return $this->lightTransportKind;
    }

    /**
     * Зафиксированная цена с разбивкой и сроком.
     */
    public function quote(): PriceQuote
    {
        return $this->quote;
    }

    /**
     * Код зоны обслуживания, определённый сервером по адресу забора.
     */
    public function zoneCode(): string
    {
        return $this->zoneCode;
    }

    /**
     * Момент заявки.
     */
    public function requestedAt(): \DateTimeImmutable
    {
        return $this->requestedAt;
    }

    /**
     * Когда заказ создан.
     */
    public function createdAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Когда заказ менялся последний раз.
     */
    public function updatedAt(): \DateTimeImmutable
    {
        return $this->updatedAt;
    }

    /**
     * Момент отмены, если заказ отменён.
     */
    public function cancelledAt(): ?\DateTimeImmutable
    {
        return $this->cancelledAt;
    }

    /**
     * Текущий статус.
     */
    public function status(): OrderStatus
    {
        return $this->status;
    }

    /**
     * Переводит заказ в новый статус и возвращает факт перехода.
     *
     * @throws OrderStatusTransitionNotAllowed пара статусов не предусмотрена правилами
     */
    public function transitionTo(OrderStatus $target, \DateTimeImmutable $at, ?string $reason = null): StatusTransition
    {
        if (!$this->status->canTransitionTo($target)) {
            throw OrderStatusTransitionNotAllowed::make($this->status, $target);
        }

        $from = $this->status;
        $this->status = $target;
        $this->updatedAt = $at;

        if (OrderStatus::Cancelled === $target) {
            $this->cancelledAt = $at;
        }

        return new StatusTransition($from, $target, $at, $reason);
    }

    /**
     * Отмена заказа: допустима только до забора посылки (FR-ORD-124).
     */
    public function cancel(\DateTimeImmutable $at, ?string $reason = null): StatusTransition
    {
        return $this->transitionTo(OrderStatus::Cancelled, $at, $reason);
    }

    private static function assertTransportKind(TransportType $transport, ?LightTransportKind $kind): void
    {
        if (TransportType::Light === $transport) {
            if (null === $kind) {
                throw InvalidTransportKind::missing();
            }

            return;
        }

        if (null !== $kind) {
            throw InvalidTransportKind::forType($transport->value);
        }
    }

    private static function assertQuoteMatches(TransportType $transport, ?LightTransportKind $kind, PriceQuote $quote): void
    {
        if ($quote->transport() !== $transport) {
            throw OrderPriceMismatch::forTransport($transport->value, $quote->transport()->value);
        }

        if ($quote->lightTransportKind() !== $kind) {
            throw new \InvalidArgumentException('Цена рассчитана для другого вида лёгкого транспорта.');
        }
    }
}
