<?php

declare(strict_types=1);

namespace App\Tests\Arch\Ui;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Правила шаблонов интерфейса (пункт 30 плана).
 *
 * Цвета живут только в токенах `assets/styles/app.css`: шаблон, в котором
 * появился hex, `rgb()` или палитра Tailwind, ломает вторую тему. Тексты
 * интерфейса — только ключи переводов: строку на русском невозможно
 * перевести, не правя шаблон.
 *
 * Письма (`templates/mail/**`) исключены из проверки текстов: это отдельные
 * письма на одном языке, которые переведут вместе с сервисом оповещений.
 */
final class TemplatePolicyTest extends TestCase
{
    private const array UI_DIRECTORIES = ['components', 'ui', 'dispatcher', 'cabinet', 'security', 'admin'];

    private const array UI_FILES = ['base.html.twig'];

    #[Test]
    public function templatesDoNotContainHardcodedColors(): void
    {
        $offenders = [];

        foreach ($this->templates() as $file => $content) {
            foreach ($this->colorPatterns() as $label => $pattern) {
                if (1 === preg_match($pattern, $content)) {
                    $offenders[] = $file.' → '.$label;
                }
            }
        }

        self::assertSame([], $offenders, 'Цвета должны приходить из токенов темы');
    }

    #[Test]
    public function interfaceTemplatesDoNotContainLiteralText(): void
    {
        $offenders = [];

        foreach ($this->templates() as $file => $content) {
            if (!$this->isInterfaceTemplate($file)) {
                continue;
            }

            if (1 === preg_match('/[\x{0400}-\x{04FF}]/u', $content)) {
                $offenders[] = $file;
            }
        }

        self::assertSame([], $offenders, 'Тексты интерфейса обязаны идти через переводы');
    }

    /**
     * @return array<string, string>
     */
    private function templates(): array
    {
        $root = \dirname(__DIR__, 3).'/templates';
        $files = [];

        /** @var \RecursiveIteratorIterator<\RecursiveDirectoryIterator> $iterator */
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root));

        foreach ($iterator as $file) {
            \assert($file instanceof \SplFileInfo);

            if (!$file->isFile() || 'twig' !== $file->getExtension()) {
                continue;
            }

            $relative = str_replace('\\', '/', substr($file->getPathname(), \strlen($root) + 1));
            $files[$relative] = (string) file_get_contents($file->getPathname());
        }

        return $files;
    }

    /**
     * @return array<string, string>
     */
    private function colorPatterns(): array
    {
        return [
            'hex' => '/#[0-9a-fA-F]{3,8}\b/',
            'rgb' => '/rgba?\(/',
            'tailwind palette' => '/\b(?:bg|text|border|ring|from|to)-(?:slate|gray|zinc|neutral|stone|red|orange|amber|yellow|lime|green|emerald|teal|cyan|sky|blue|indigo|violet|purple|fuchsia|pink|rose)-\d{2,3}\b/',
        ];
    }

    private function isInterfaceTemplate(string $file): bool
    {
        if (\in_array($file, self::UI_FILES, true)) {
            return true;
        }

        foreach (self::UI_DIRECTORIES as $directory) {
            if (str_starts_with($file, $directory.'/')) {
                return true;
            }
        }

        return false;
    }
}
