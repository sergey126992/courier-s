<?php

declare(strict_types=1);

namespace App\Story;

use App\Factory\Geography\DemoGeometry;
use App\Factory\Geography\ServiceAreaFactory;
use App\Factory\Geography\ZoneFactory;
use Zenstruck\Foundry\Attribute\AsFixture;
use Zenstruck\Foundry\Story;

/**
 * Демонстрационные зоны города.
 *
 * История используется для ручной проверки и будущей демонстрации сервиса
 * (пункт 38 плана). Зоны намеренно пересекаются: видно, что при пересечении
 * границ выигрывает зона с меньшей площадью.
 */
#[AsFixture(name: 'geography')]
final class GeographyStory extends Story
{
    public function build(): void
    {
        $center = ZoneFactory::createOne([
            'code' => 'center',
            'name' => 'Центр',
            'boundary' => DemoGeometry::square(55.7558, 37.6173, 0.015, 0.02),
            'baseFeeAmount' => 14900,
        ]);

        $north = ZoneFactory::createOne([
            'code' => 'north',
            'name' => 'Север',
            'boundary' => DemoGeometry::square(55.8000, 37.6000, 0.05, 0.08),
            'baseFeeAmount' => 19900,
        ]);

        $south = ZoneFactory::createOne([
            'code' => 'south',
            'name' => 'Юг',
            'boundary' => DemoGeometry::square(55.6500, 37.6000, 0.05, 0.08),
            'baseFeeAmount' => 17900,
        ]);

        ServiceAreaFactory::createOne([
            'zone' => $center,
            'district' => 'Тверской',
            'boundary' => DemoGeometry::square(55.7600, 37.6100, 0.01, 0.012),
        ]);

        ServiceAreaFactory::createOne([
            'zone' => $center,
            'district' => 'Арбат',
            'boundary' => DemoGeometry::square(55.7500, 37.5950, 0.008, 0.010),
        ]);

        ServiceAreaFactory::createOne([
            'zone' => $north,
            'district' => 'Савеловский',
            'boundary' => DemoGeometry::square(55.8000, 37.5900, 0.02, 0.03),
        ]);

        ServiceAreaFactory::createOne([
            'zone' => $south,
            'district' => 'Даниловский',
            'boundary' => DemoGeometry::square(55.6500, 37.6000, 0.02, 0.03),
        ]);

        $this->addState('center', $center);
        $this->addState('north', $north);
        $this->addState('south', $south);
    }
}
