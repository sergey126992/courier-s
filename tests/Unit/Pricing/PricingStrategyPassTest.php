<?php

declare(strict_types=1);

namespace App\Tests\Unit\Pricing;

use App\Application\Pricing\StrategyDeliveryEstimator;
use App\DependencyInjection\PricingStrategyPass;
use App\Tests\Support\Pricing\KeyedStrategyStub;
use App\Tests\Support\Pricing\TaggedStrategyStub;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\ServiceLocator;

/**
 * Компиляторный проход: забытая стратегия или ключ-опечатка ломают сборку контейнера.
 */
final class PricingStrategyPassTest extends TestCase
{
    #[Test]
    public function itBuildsLazyLocatorForAllTransports(): void
    {
        $container = $this->compile([
            ['on_foot', 'on_foot', KeyedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
            ['car', 'car', KeyedStrategyStub::class],
        ]);

        $locator = $this->locator($container);

        self::assertTrue($locator->has('on_foot'));
        self::assertTrue($locator->has('light'));
        self::assertTrue($locator->has('car'));
        self::assertInstanceOf(KeyedStrategyStub::class, $locator->get('car'));
    }

    #[Test]
    public function itReadsKeyFromClassAttribute(): void
    {
        $container = $this->compile([
            ['tagged', null, TaggedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
            ['car', 'car', KeyedStrategyStub::class],
        ]);

        self::assertTrue($this->locator($container)->has('on_foot'));
    }

    #[Test]
    public function itFailsWhenStrategyForTransportIsMissing(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Нет стратегии расчёта для транспорта: car');

        $this->compile([
            ['on_foot', 'on_foot', KeyedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
        ]);
    }

    #[Test]
    public function itFailsWhenStrategyHasNoKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('не задан ключ');

        $this->compile([
            ['on_foot', 'on_foot', KeyedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
            ['car', null, KeyedStrategyStub::class],
        ]);
    }

    #[Test]
    public function itFailsWhenKeyIsUnknown(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('которого нет среди значений TransportType');

        $this->compile([
            ['on_foot', 'on_foot', KeyedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
            ['car', 'car', KeyedStrategyStub::class],
            ['rocket', 'rocket', KeyedStrategyStub::class],
        ]);
    }

    #[Test]
    public function itFailsWhenKeyIsDuplicated(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('больше одной стратегии расчёта');

        $this->compile([
            ['on_foot', 'on_foot', KeyedStrategyStub::class],
            ['light', 'light', KeyedStrategyStub::class],
            ['car', 'car', KeyedStrategyStub::class],
            ['car2', 'car', KeyedStrategyStub::class],
        ]);
    }

    /**
     * @param list<array{string, string|null, class-string}> $strategies
     */
    private function compile(array $strategies): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->register(StrategyDeliveryEstimator::class, StrategyDeliveryEstimator::class)
            ->setArguments(['$strategies' => null])
            ->setPublic(true);

        foreach ($strategies as [$id, $index, $class]) {
            $container->register($id, $class)->addTag(PricingStrategyPass::TAG, null === $index ? [] : ['index' => $index]);
        }

        $container->addCompilerPass(new PricingStrategyPass());
        $container->compile();

        return $container;
    }

    private function locator(ContainerBuilder $container): ServiceLocator
    {
        self::assertNotSame(
            [],
            $container->getDefinition(StrategyDeliveryEstimator::class)->getArguments(),
            'Проход обязан подставить в сценарий локатор стратегий.',
        );

        $estimator = $container->get(StrategyDeliveryEstimator::class);
        self::assertInstanceOf(StrategyDeliveryEstimator::class, $estimator);

        // Локатор не публикуется наружу: он часть приватного сценария расчёта.
        $locator = (new \ReflectionProperty(StrategyDeliveryEstimator::class, 'strategies'))->getValue($estimator);
        self::assertInstanceOf(ServiceLocator::class, $locator);

        return $locator;
    }
}
