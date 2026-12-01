<?php

declare(strict_types=1);

namespace App\Tests\Arch;

/**
 * Минимальный разбор PHP-файлов для архитектурных тестов.
 *
 * Работает на встроенном tokenizer, поэтому не тянет внешних зависимостей
 * и не спотыкается о строки и комментарии.
 */
final class PhpSourceScanner
{
    private const array IGNORED_BEFORE_CALL = [
        T_OBJECT_OPERATOR,
        T_NULLSAFE_OBJECT_OPERATOR,
        T_DOUBLE_COLON,
        T_FUNCTION,
        T_NEW,
    ];

    /**
     * @return \Generator<string>
     */
    public static function phpFiles(string $directory): \Generator
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
        );

        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && 'php' === $file->getExtension()) {
                yield $file->getPathname();
            }
        }
    }

    /**
     * Полные имена, импортированные через `use`.
     *
     * @return list<string>
     */
    public static function imports(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $imports = [];

        foreach ($tokens as $index => $token) {
            if (!\is_array($token) || \T_USE !== $token[0]) {
                continue;
            }

            $next = self::nextSignificant($tokens, $index);

            // `use (...)` внутри замыкания — это не импорт.
            if ('(' === $next) {
                continue;
            }

            $name = '';
            for ($i = $index + 1, $count = \count($tokens); $i < $count; ++$i) {
                $part = $tokens[$i];

                if (';' === $part || ',' === $part) {
                    if ('' !== $name) {
                        $imports[] = $name;
                    }

                    if (';' === $part) {
                        break;
                    }

                    $name = '';

                    continue;
                }

                if (\is_array($part) && \in_array($part[0], [\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED, \T_NS_SEPARATOR], true)) {
                    $name .= $part[1];
                }
            }
        }

        return $imports;
    }

    /**
     * Полные имена классов, использованные в коде напрямую, без `use`.
     *
     * @return list<string>
     */
    public static function absoluteClassNames(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $names = [];

        foreach ($tokens as $token) {
            if (\is_array($token) && \T_NAME_FULLY_QUALIFIED === $token[0]) {
                $names[] = ltrim($token[1], '\\');
            }
        }

        return $names;
    }

    /**
     * Имена вызванных функций из заданного списка.
     *
     * @param list<string> $functionNames
     *
     * @return list<string>
     */
    public static function calledFunctions(string $file, array $functionNames): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $found = [];

        foreach ($tokens as $index => $token) {
            if (!\is_array($token) || \T_STRING !== $token[0]) {
                continue;
            }

            $name = strtolower($token[1]);

            if (!\in_array($name, $functionNames, true)) {
                continue;
            }

            $previous = self::previousSignificant($tokens, $index);

            if (\is_array($previous) && \in_array($previous[0], self::IGNORED_BEFORE_CALL, true)) {
                continue;
            }

            if ('(' !== self::nextSignificant($tokens, $index)) {
                continue;
            }

            $found[] = $name;
        }

        return $found;
    }

    /**
     * Имена свойств и методов, к которым обращаются через `->` или `?->`.
     *
     * @return list<string>
     */
    public static function memberAccesses(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $names = [];

        foreach ($tokens as $index => $token) {
            if (!\is_array($token) || !\in_array($token[0], [\T_OBJECT_OPERATOR, \T_NULLSAFE_OBJECT_OPERATOR], true)) {
                continue;
            }

            $next = self::nextSignificant($tokens, $index);

            if (\is_array($next) && \T_STRING === $next[0]) {
                $names[] = $next[1];
            }
        }

        return $names;
    }

    /**
     * Имена классов, к которым обращаются через `::`.
     *
     * @return list<string>
     */
    public static function staticReferences(string $file): array
    {
        $tokens = token_get_all((string) file_get_contents($file));
        $names = [];

        foreach ($tokens as $index => $token) {
            if (!\is_array($token) || \T_DOUBLE_COLON !== $token[0]) {
                continue;
            }

            $previous = self::previousSignificant($tokens, $index);

            if (\is_array($previous) && \in_array($previous[0], [\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED], true)) {
                $names[] = $previous[1];
            }
        }

        return $names;
    }

    /**
     * @param list<array<int, int|string>|string> $tokens
     */
    private static function nextSignificant(array $tokens, int $index): array|string|null
    {
        for ($i = $index + 1, $count = \count($tokens); $i < $count; ++$i) {
            $candidate = $tokens[$i];

            if (\is_array($candidate) && \in_array($candidate[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true)) {
                continue;
            }

            return $candidate;
        }

        return null;
    }

    /**
     * @param list<array<int, int|string>|string> $tokens
     */
    private static function previousSignificant(array $tokens, int $index): array|string|null
    {
        for ($i = $index - 1; $i >= 0; --$i) {
            $candidate = $tokens[$i];

            if (\is_array($candidate) && \in_array($candidate[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true)) {
                continue;
            }

            return $candidate;
        }

        return null;
    }
}
