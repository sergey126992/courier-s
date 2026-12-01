<?php

declare(strict_types=1);

namespace App\Tests\Arch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Архитектурные правила (раздел 6 идеи).
 *
 * Проверяют то же, что Deptrac, но для конкретных источников: домен без
 * фреймворка, отсутствие отладочного вывода и чтения окружения вне конфигурации.
 */
final class ArchitectureTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    /**
     * @return iterable<string, array{string}>
     */
    public static function forbiddenDomainPrefixes(): iterable
    {
        yield 'Symfony' => ['Symfony\\'];
        yield 'Doctrine' => ['Doctrine\\'];
        yield 'PSR-7' => ['Psr\Http\\'];
        yield 'инфраструктура' => ['App\\Infrastructure\\'];
        yield 'представление' => ['App\\Presentation\\'];
    }

    #[Test]
    #[DataProvider('forbiddenDomainPrefixes')]
    public function domainDoesNotDependOnFramework(string $forbiddenPrefix): void
    {
        $checked = 0;

        foreach (PhpSourceScanner::phpFiles(self::SRC.'/Domain') as $file) {
            ++$checked;

            $names = [
                ...PhpSourceScanner::imports($file),
                ...PhpSourceScanner::absoluteClassNames($file),
            ];

            foreach ($names as $name) {
                self::assertStringStartsNotWith(
                    $forbiddenPrefix,
                    $name,
                    \sprintf('Домен не должен зависеть от "%s", но %s использует "%s".', $forbiddenPrefix, $this->relativePath($file), $name),
                );
            }
        }

        self::assertGreaterThan(0, $checked, 'В src/Domain нет PHP-файлов: проверка ничего не проверила.');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function debugFunctions(): iterable
    {
        yield 'dd' => ['dd'];
        yield 'dump' => ['dump'];
        yield 'var_dump' => ['var_dump'];
        yield 'ray' => ['ray'];
    }

    #[Test]
    #[DataProvider('debugFunctions')]
    public function sourceCodeHasNoDebugOutput(string $function): void
    {
        foreach (PhpSourceScanner::phpFiles(self::SRC) as $file) {
            $calls = PhpSourceScanner::calledFunctions($file, [$function]);

            self::assertSame(
                [],
                $calls,
                \sprintf('В %s остался отладочный вызов %s().', $this->relativePath($file), $function),
            );
        }
    }

    #[Test]
    public function environmentIsReadOnlyInConfiguration(): void
    {
        foreach (PhpSourceScanner::phpFiles(self::SRC) as $file) {
            $calls = PhpSourceScanner::calledFunctions($file, ['env']);

            self::assertSame(
                [],
                $calls,
                \sprintf('В %s читается окружение через env(): значения приходят из конфигурации.', $this->relativePath($file)),
            );
        }
    }

    #[Test]
    public function domainValueObjectIsCovered(): void
    {
        $files = iterator_to_array(PhpSourceScanner::phpFiles(self::SRC.'/Domain'));

        self::assertNotEmpty($files, 'Заготовка домена должна содержать хотя бы одно значение.');
    }

    private function relativePath(string $file): string
    {
        return 'src/'.ltrim(str_replace('\\', '/', substr($file, \strlen(self::SRC))), '/');
    }
}
