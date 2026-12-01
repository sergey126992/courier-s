<?php

declare(strict_types=1);

namespace App\Tests\Integration\Pricing;

use App\Application\Pricing\StrategyDeliveryEstimator;
use App\Domain\Identity\LightTransportKind;
use App\Domain\Identity\TransportType;
use App\Domain\Pricing\BreakdownCode;
use App\Domain\Pricing\Distance;
use App\Domain\Pricing\EstimateInput;
use App\Domain\Pricing\Exception\ParcelOutsideDeliveryRadius;
use App\Domain\Pricing\Exception\ParcelTooHeavyForTransport;
use App\Domain\Pricing\Parcel;
use App\Domain\Pricing\PriceQuote;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;

/**
 * Расчёт на настоящей конфигурации приложения: три правила, границы и надбавки.
 *
 * Параметры транспорта читаются из config/packages/courier.yaml, а не
 * дублируются литералами в тесте.
 */
final class PricingWiringTest extends KernelTestCase
{
    #[Test]
    public function itHasExactlyOneRuleForEveryTransport(): void
    {
        $keys = $this->strategyKeys();

        foreach (TransportType::cases() as $transport) {
            self::assertContains($transport->value, $keys, \sprintf('Нет стратегии для "%s".', $transport->value));
        }

        self::assertSame(\count($keys), \count(array_unique($keys)), 'Для транспорта объявлена ровно одна стратегия.');
    }

    #[Test]
    #[DataProvider('transports')]
    public function itCalculatesPriceAndEta(TransportType $transport, ?LightTransportKind $kind): void
    {
        $quote = $this->estimate($this->input($transport, $kind, 1.8, 1500));

        self::assertSame($transport, $quote->transport());
        self::assertGreaterThan(0, $quote->total()->amount());
        self::assertGreaterThan(0, $quote->etaMinutes());
        self::assertNotNull($quote->line(BreakdownCode::Base));
        self::assertNotNull($quote->line(BreakdownCode::Distance));
        $this->assertBreakdownMatchesTotal($quote);
    }

    /**
     * @return iterable<string, array{TransportType, LightTransportKind|null}>
     */
    public static function transports(): iterable
    {
        yield 'пеший' => [TransportType::OnFoot, null];
        yield 'лёгкий (электровелосипед)' => [TransportType::Light, LightTransportKind::EBike];
        yield 'автомобиль' => [TransportType::Car, null];
    }

    #[Test]
    public function itMakesOnFootSlowerAndCheaperThanCar(): void
    {
        $onFoot = $this->estimate($this->input(TransportType::OnFoot, null, 1.8, 1500));
        $car = $this->estimate($this->input(TransportType::Car, null, 1.8, 1500));

        self::assertGreaterThan($car->etaMinutes(), $onFoot->etaMinutes());
        self::assertLessThan($car->total()->amount(), $onFoot->total()->amount());
    }

    #[Test]
    #[DataProvider('transportKeys')]
    public function itAcceptsWeightEqualToTheLimit(string $transportKey): void
    {
        $transport = TransportType::from($transportKey);
        $limit = (int) $this->transportConfig($transportKey)['max_weight_grams'];

        $quote = $this->estimate($this->input($transport, $this->kindFor($transport), 1.0, $limit));

        self::assertGreaterThan(0, $quote->total()->amount());
    }

    #[Test]
    #[DataProvider('transportKeys')]
    public function itRejectsWeightOneGramOverTheLimit(string $transportKey): void
    {
        $transport = TransportType::from($transportKey);
        $limit = (int) $this->transportConfig($transportKey)['max_weight_grams'];

        $this->expectException(ParcelTooHeavyForTransport::class);
        $this->expectExceptionMessage((string) $limit);

        $this->estimate($this->input($transport, $this->kindFor($transport), 1.0, $limit + 1));
    }

    #[Test]
    #[DataProvider('transportKeys')]
    public function itAcceptsDistanceEqualToTheRadius(string $transportKey): void
    {
        $transport = TransportType::from($transportKey);
        $radius = (float) $this->transportConfig($transportKey)['max_radius_km'];

        $quote = $this->estimate($this->input($transport, $this->kindFor($transport), $radius, 1000));

        self::assertGreaterThan(0, $quote->total()->amount());
    }

    #[Test]
    #[DataProvider('transportKeys')]
    public function itRejectsDistanceOverTheRadius(string $transportKey): void
    {
        $transport = TransportType::from($transportKey);
        $radius = (float) $this->transportConfig($transportKey)['max_radius_km'];

        $this->expectException(ParcelOutsideDeliveryRadius::class);

        $this->estimate($this->input($transport, $this->kindFor($transport), $radius + 0.01, 1000));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function transportKeys(): iterable
    {
        foreach (TransportType::cases() as $transport) {
            yield $transport->value => [$transport->value];
        }
    }

    #[Test]
    public function itAddsSurgeForCarInPeakHoursOnly(): void
    {
        $peak = $this->estimate($this->input(TransportType::Car, null, 4.0, 5000, '2026-03-02 09:00:00'));
        $calm = $this->estimate($this->input(TransportType::Car, null, 4.0, 5000, '2026-03-02 15:00:00'));

        self::assertGreaterThan(0, $peak->line(BreakdownCode::Surge)?->amount()->amount() ?? 0);
        self::assertTrue($calm->line(BreakdownCode::Surge)?->amount()->isZero());
        self::assertGreaterThan($calm->etaMinutes(), $peak->etaMinutes(), 'В час пик автомобиль едет медленнее.');
        $this->assertBreakdownMatchesTotal($peak);
    }

    #[Test]
    public function itAddsParkingFeeOnlyForCarWithPaidParking(): void
    {
        $withParking = $this->estimate($this->input(TransportType::Car, null, 4.0, 5000, '2026-03-02 15:00:00', true));
        $withoutParking = $this->estimate($this->input(TransportType::Car, null, 4.0, 5000, '2026-03-02 15:00:00', false));

        self::assertGreaterThan(0, $withParking->line(BreakdownCode::Parking)?->amount()->amount() ?? 0);
        self::assertNull($withoutParking->line(BreakdownCode::Parking));
        self::assertGreaterThan($withoutParking->total()->amount(), $withParking->total()->amount());
        $this->assertBreakdownMatchesTotal($withParking);
    }

    #[Test]
    public function itDoesNotAddParkingForLightTransport(): void
    {
        $quote = $this->estimate($this->input(TransportType::Light, LightTransportKind::Bicycle, 2.0, 3000, '2026-03-02 15:00:00', true));

        self::assertNull($quote->line(BreakdownCode::Parking));
    }

    #[Test]
    public function itGivesDifferentEtaForDifferentLightKinds(): void
    {
        $eta = [];

        foreach (LightTransportKind::cases() as $kind) {
            $quote = $this->estimate($this->input(TransportType::Light, $kind, 5.0, 3000));
            $eta[$kind->value] = $quote->etaMinutes();
        }

        self::assertSame(\count($eta), \count(array_unique($eta)), 'Скорость зависит от вида транспорта.');
    }

    #[Test]
    public function itIsDeterministic(): void
    {
        $input = $this->input(TransportType::Light, LightTransportKind::EScooter, 4.2, 5000, '2026-03-02 09:30:00');
        $first = $this->estimate($input);
        $second = $this->estimate($input);

        self::assertSame($first->total()->amount(), $second->total()->amount());
        self::assertSame($first->etaMinutes(), $second->etaMinutes());
        self::assertSame(\count($first->lines()), \count($second->lines()));
    }

    private function assertBreakdownMatchesTotal(PriceQuote $quote): void
    {
        $sum = 0;

        foreach ($quote->lines() as $line) {
            $sum += $line->amount()->amount();
            self::assertSame($quote->total()->currency(), $line->amount()->currency());
        }

        self::assertSame($quote->total()->amount(), $sum, 'Сумма строк разбивки равна итогу.');
    }

    /**
     * Ключи собранных стратегий: набор проверяет компиляторный проход.
     *
     * @return list<string>
     */
    private function strategyKeys(): array
    {
        $keys = self::getContainer()->getParameter('courier.pricing.strategies');
        self::assertIsArray($keys);

        return array_values(array_map(static fn (mixed $key): string => (string) $key, $keys));
    }

    private function estimate(EstimateInput $input): PriceQuote
    {
        $estimator = self::getContainer()->get(StrategyDeliveryEstimator::class);
        self::assertInstanceOf(StrategyDeliveryEstimator::class, $estimator);

        return $estimator->estimate($input);
    }

    private function input(
        TransportType $transport,
        ?LightTransportKind $kind,
        float $distanceKm,
        int $weightGrams,
        string $requestedAt = '2026-03-02 15:00:00',
        bool $paidParking = false,
    ): EstimateInput {
        return new EstimateInput(
            $transport,
            $kind,
            Distance::fromKilometers($distanceKm),
            new Parcel($weightGrams, 30, 20, 10),
            $this->moment($requestedAt),
            $paidParking,
        );
    }

    private function moment(string $value): \DateTimeImmutable
    {
        return new \DateTimeImmutable($value, new \DateTimeZone($this->timezone()));
    }

    private function timezone(): string
    {
        return (string) self::getContainer()->getParameter('courier.timezone');
    }

    /**
     * Параметры транспорта приходят из конфигурации, а не из литералов теста.
     */
    private function transportConfig(string $transport): array
    {
        $prefix = 'courier.pricing.transports.'.$transport.'.';
        $parameters = self::getContainer()->getParameterBag()->all();

        $params = [];

        foreach ($parameters as $name => $value) {
            if (str_starts_with($name, $prefix)) {
                $params[substr($name, \strlen($prefix))] = $value;
            }
        }

        self::assertNotSame([], $params, \sprintf('В конфигурации нет параметров транспорта "%s".', $transport));

        return $params;
    }

    private function kindFor(TransportType $transport): ?LightTransportKind
    {
        return TransportType::Light === $transport ? LightTransportKind::EBike : null;
    }
}
