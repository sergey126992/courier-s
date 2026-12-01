<?php

declare(strict_types=1);

namespace App\Tests\Arch\Ui;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * В Presentation нет бизнес-логики (пункт 31 плана).
 *
 * Живые компоненты вызывают сценарии и читают read-модели, но не ходят в базу
 * сами: репозитории хранения и EntityManager — не их инструменты. Домен и его
 * перечисления при этом разрешены: это типы, а не логика.
 */
final class PresentationPurityTest extends TestCase
{
    private const array FORBIDDEN_REFERENCES = [
        'App\\Infrastructure\\Persistence\\Doctrine\\Repository',
        'App\\Infrastructure\\Persistence\\Doctrine\\Entity',
        'Doctrine\\ORM\\EntityManagerInterface',
        'Doctrine\\DBAL\\Connection',
    ];

    #[Test]
    public function presentationDoesNotTouchPersistence(): void
    {
        $offenders = [];

        foreach ($this->phpFiles('src/Presentation') as $file => $content) {
            foreach (self::FORBIDDEN_REFERENCES as $reference) {
                if (str_contains($content, $reference)) {
                    $offenders[] = $file.' → '.$reference;
                }
            }
        }

        self::assertSame([], $offenders, 'Presentation обязан работать через порты и сценарии');
    }

    #[Test]
    public function liveComponentsDoNotBuildDomainDecisions(): void
    {
        $offenders = [];

        foreach ($this->phpFiles('src/Presentation/Twig/Component') as $file => $content) {
            // Признак дублирования логики: собственная работа с массивами статусов
            // и ручные проверки ролей вместо Voter.
            foreach (['Role::', 'isGranted(', 'OrderStatus::cases'] as $marker) {
                if (str_contains($content, $marker)) {
                    $offenders[] = $file.' → '.$marker;
                }
            }
        }

        self::assertSame([], $offenders, 'Решения обоснованы доменом, а не компонентом');
    }

    /**
     * @return array<string, string>
     */
    private function phpFiles(string $directory): array
    {
        $root = \dirname(__DIR__, 3).'/'.$directory;
        $files = [];

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $iterator */
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);

            if (!$file->isFile() || 'php' !== $file->getExtension()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen(\dirname(__DIR__, 3)) + 1));
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }
}
