<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Contracts;

use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Exception\ParcelOutsideDeliveryRadius;
use App\Domain\Pricing\Exception\ParcelTooHeavyForTransport;
use App\Domain\Pricing\PriceQuote;

/**
 * Контракт расчёта стоимости и прогноза доставки для одного типа транспорта.
 *
 * Интерфейс намеренно чистый: домен не импортирует Symfony. Пометку тегом
 * `app.pricing.strategy` объявляет конфигурация контейнера (`_instanceof`),
 * поэтому реализации не помнят о регистрации, а домен — о DI.
 *
 * Стратегия не знает, кто её выбрал, и не обращается к контейнеру, базе данных,
 * HTTP или конфигурации: её параметры передаются при создании.
 */
interface DeliveryEstimateStrategy
{
    /**
     * Поддерживает ли стратегия входные данные.
     *
     * Проверка не меняет состояние и не выполняет расчёт.
     */
    public function supports(EstimateInput $input): bool;

    /**
     * Рассчитывает стоимость и прогноз доставки.
     *
     * @throws ParcelTooHeavyForTransport  посылка тяжелее предела транспорта
     * @throws ParcelOutsideDeliveryRadius адрес вне радиуса обслуживания
     */
    public function estimate(EstimateInput $input): PriceQuote;
}
