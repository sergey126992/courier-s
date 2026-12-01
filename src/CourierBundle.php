<?php

declare(strict_types=1);

namespace App;

use App\DependencyInjection\CourierExtension;
use App\DependencyInjection\DispatchStrategyPass;
use App\DependencyInjection\PricingStrategyPass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

/**
 * Прикладной бандл courier-s.
 *
 * Держит секцию конфигурации `courier:` и служит точкой роста для
 * сервисов, привязанных к приложению (теги стратегий, компиляторные проходы).
 */
final class CourierBundle extends AbstractBundle
{
    /**
     * Бандл живёт внутри приложения, поэтому `AbstractBundle` по умолчанию
     * считает корнем бандла корень проекта. Из-за этого `assets:install`
     * принимал `public/` приложения за ассеты бандла и копировал каталог в
     * себя. Корень бандла явно объявляется каталогом `src/`.
     */
    public function getPath(): string
    {
        return $this->path ??= __DIR__;
    }

    /**
     * Регистрирует проверки конфигурации, которые должны падать на сборке.
     *
     * `KernelTrait::buildContainer()` вызывает этот метод у каждого бандла
     * до компиляции контейнера — единственная точка для компиляторных проходов.
     */
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new PricingStrategyPass());
        $container->addCompilerPass(new DispatchStrategyPass());
    }

    /**
     * `AbstractBundle` по умолчанию отдаёт внутренний `BundleExtension`,
     * который читает методы самого бандла. Нам нужна классическая связка
     * Bundle + Extension + Configuration, поэтому расширение создаётся явно.
     */
    public function getContainerExtension(): ExtensionInterface
    {
        $extension = $this->extension;

        if (!$extension instanceof ExtensionInterface) {
            $extension = new CourierExtension();
            $this->extension = $extension;
        }

        return $extension;
    }
}
