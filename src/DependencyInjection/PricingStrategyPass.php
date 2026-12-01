<?php

declare(strict_types=1);

namespace App\DependencyInjection;

use App\Application\Pricing\StrategyDeliveryEstimator;
use App\Domain\Identity\TransportType;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\Compiler\ServiceLocatorTagPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Exception\InvalidArgumentException;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Проверяет набор стратегий расчёта и собирает для них ленивый локатор.
 *
 * Ошибки конфигурации обязаны обнаруживаться на сборке контейнера, а не в момент
 * заказа: забытая стратегия, сервис без ключа или ключ-опечатка останавливают
 * `cache:warmup`, `lint:container` и CI.
 */
final class PricingStrategyPass implements CompilerPassInterface
{
    /**
     * Тег, которым конфигурация помечает реализации контракта расчёта.
     */
    public const string TAG = 'app.pricing.strategy';

    public function process(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(StrategyDeliveryEstimator::class)) {
            return;
        }

        $strategies = [];
        $withoutIndex = [];

        foreach ($container->findTaggedServiceIds(self::TAG) as $id => $tags) {
            $index = $this->resolveIndex($container, $id, $tags);

            if (null === $index) {
                $withoutIndex[] = $id;

                continue;
            }

            if (!\in_array($index, self::supportedKeys(), true)) {
                throw new InvalidArgumentException(\sprintf('Стратегия расчёта "%s" объявляет ключ "%s", которого нет среди значений TransportType (%s).', $id, $index, implode(', ', self::supportedKeys())));
            }

            if (isset($strategies[$index])) {
                throw new InvalidArgumentException(\sprintf('Для транспорта "%s" объявлено больше одной стратегии расчёта: "%s" и "%s".', $index, (string) $strategies[$index], $id));
            }

            $strategies[$index] = new Reference($id);
        }

        if ([] !== $withoutIndex) {
            throw new InvalidArgumentException(\sprintf('У стратегии расчёта не задан ключ: добавьте #[AsTaggedItem(index: ...)] или index в тег. Сервисы: %s.', implode(', ', $withoutIndex)));
        }

        $missing = array_values(array_diff(self::supportedKeys(), array_keys($strategies)));

        if ([] !== $missing) {
            throw new InvalidArgumentException(\sprintf('Нет стратегии расчёта для транспорта: %s.', implode(', ', $missing)));
        }

        $locator = ServiceLocatorTagPass::register($container, $strategies);

        // Локатор остаётся частью приватного сервиса расчёта: наружу он не
        // публикуется, а стратегии не вырезаются оптимизатором, потому что
        // локатор передаётся в аргумент используемого сервиса.
        $container->getDefinition(StrategyDeliveryEstimator::class)->setArgument('$strategies', $locator);

        // Набор правил виден через тег: `debug:container --tag=app.pricing.strategy`.
        $container->setParameter('courier.pricing.strategies', array_keys($strategies));
    }

    /**
     * Ключ стратегии: сначала из тега, затем из атрибута класса.
     *
     * @param array<array<string, mixed>> $tags
     */
    private function resolveIndex(ContainerBuilder $container, string $id, array $tags): ?string
    {
        foreach ($tags as $tag) {
            if (isset($tag['index']) && \is_string($tag['index']) && '' !== $tag['index']) {
                return $tag['index'];
            }
        }

        $definition = $container->getDefinition($id);
        $class = $container->getParameterBag()->resolveValue($definition->getClass());

        if (!\is_string($class)) {
            return null;
        }

        $reflection = $container->getReflectionClass($class);

        foreach ($reflection?->getAttributes(AsTaggedItem::class) ?? [] as $attribute) {
            /** @var AsTaggedItem $item */
            $item = $attribute->newInstance();

            if (null !== $item->index && '' !== $item->index) {
                return $item->index;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private static function supportedKeys(): array
    {
        return array_map(static fn (TransportType $type): string => $type->value, TransportType::cases());
    }
}
