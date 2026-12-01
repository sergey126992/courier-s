<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Identity\LightTransportKind;

/**
 * Параметры расчёта для одного типа транспорта.
 *
 * Значения приходят снаружи (из конфигурации приложения) и передаются стратегии
 * при создании: домен не читает конфигурацию сам. Ставки задаются в минорных
 * единицах, чтобы конфигурация оставалась простыми числами, а деньги —
 * проверяемым значением.
 */
final readonly class TransportParams
{
    private Money $baseRate;

    private Money $ratePerKm;

    private ?Money $parkingFee;

    private PeakHourSchedule $peakHours;

    /**
     * @param list<string>         $peakHours     интервалы часа пик «ЧЧ:ММ-ЧЧ:ММ»
     * @param array<string, float> $speedsByKind  скорость по виду лёгкого транспорта, ключ — значение LightTransportKind
     * @param float                $peakSurcharge доля надбавки за час пик (0.15 = 15%)
     */
    public function __construct(
        private int $maxWeightGrams,
        private float $maxRadiusKm,
        int $baseRateMinor,
        int $ratePerKmMinor,
        private int $handlingMinutes,
        private float $speedKmH,
        array $peakHours,
        string $timezone,
        private array $speedsByKind = [],
        private ?float $peakSpeedKmH = null,
        private float $peakSurcharge = 0.0,
        ?int $parkingFeeMinor = null,
    ) {
        $this->baseRate = Money::rub($baseRateMinor);
        $this->ratePerKm = Money::rub($ratePerKmMinor);
        $this->parkingFee = null === $parkingFeeMinor ? null : Money::rub($parkingFeeMinor);
        $this->peakHours = new PeakHourSchedule($peakHours, $timezone);
    }

    /**
     * Предельный вес посылки в граммах.
     */
    public function maxWeightGrams(): int
    {
        return $this->maxWeightGrams;
    }

    /**
     * Радиус обслуживания в километрах.
     */
    public function maxRadiusKm(): float
    {
        return $this->maxRadiusKm;
    }

    /**
     * Базовая ставка.
     */
    public function baseRate(): Money
    {
        return $this->baseRate;
    }

    /**
     * Ставка за километр.
     */
    public function ratePerKm(): Money
    {
        return $this->ratePerKm;
    }

    /**
     * Время на погрузку и выгрузку в минутах.
     */
    public function handlingMinutes(): int
    {
        return $this->handlingMinutes;
    }

    /**
     * Скорость движения с учётом вида транспорта и часа пик.
     */
    public function speedKmH(?LightTransportKind $kind, bool $isPeakHour): float
    {
        if ($isPeakHour && null !== $this->peakSpeedKmH) {
            return $this->peakSpeedKmH;
        }

        if (null !== $kind && isset($this->speedsByKind[$kind->value])) {
            return $this->speedsByKind[$kind->value];
        }

        return $this->speedKmH;
    }

    /**
     * Попадает ли момент заявки в час пик.
     */
    public function isPeakHour(\DateTimeImmutable $at): bool
    {
        return $this->peakHours->isPeakHour($at);
    }

    /**
     * Надбавка за час пик долей единицы: 0.15 соответствует 15%.
     */
    public function peakSurcharge(): float
    {
        return $this->peakSurcharge;
    }

    /**
     * Надбавка за платную парковку, если транспорт её предусматривает.
     */
    public function parkingFee(): ?Money
    {
        return $this->parkingFee;
    }
}
