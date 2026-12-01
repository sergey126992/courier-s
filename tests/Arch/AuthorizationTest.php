<?php

declare(strict_types=1);

namespace App\Tests\Arch;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Правила разграничения доступа (FR-IDN-308, идея 11.3).
 *
 * Право решения живёт в Voter'ах: в Presentation и Application не должно быть
 * ручных проверок роли. Единственное исключение — регистрация, где роль
 * «отправитель» назначается как бизнес-правило, а не как проверка доступа.
 */
final class AuthorizationTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    /**
     * Файлы, где роль назначается, а не проверяется.
     */
    private const array ROLE_ASSIGNMENT_ALLOWLIST = [
        'src/Application/Identity/RegisterSender.php',
    ];

    #[Test]
    public function presentationHasNoManualRoleChecks(): void
    {
        $checked = 0;

        foreach (PhpSourceScanner::phpFiles(self::SRC.'/Presentation') as $file) {
            ++$checked;

            self::assertNotContains(
                'role',
                PhpSourceScanner::memberAccesses($file),
                \sprintf('В %s читается роль для решения о доступе: используйте Voter и is_granted().', self::relativePath($file)),
            );

            $this->assertNoRoleConstants($file);
            $this->assertNoSecurityRoleComputation($file);
        }

        self::assertGreaterThan(0, $checked, 'В src/Presentation нет PHP-файлов: проверка ничего не проверила.');
    }

    #[Test]
    public function applicationHasNoManualRoleChecks(): void
    {
        $checked = 0;

        foreach (PhpSourceScanner::phpFiles(self::SRC.'/Application') as $file) {
            $relative = self::relativePath($file);

            if (\in_array($relative, self::ROLE_ASSIGNMENT_ALLOWLIST, true)) {
                continue;
            }

            ++$checked;

            self::assertNotContains(
                'role',
                PhpSourceScanner::memberAccesses($file),
                \sprintf('В %s читается роль для решения о доступе: используйте Voter.', $relative),
            );

            $this->assertNoRoleConstants($file);
            $this->assertNoSecurityRoleComputation($file);
        }

        self::assertGreaterThan(0, $checked, 'В src/Application нет PHP-файлов: проверка ничего не проверила.');
    }

    #[Test]
    public function controllersAskVotersInsteadOfCheckingRoles(): void
    {
        foreach (PhpSourceScanner::phpFiles(self::SRC.'/Infrastructure/Http/Controller') as $file) {
            $staticReferences = PhpSourceScanner::staticReferences($file);

            if (!\in_array('Permission', $staticReferences, true)) {
                continue;
            }

            $source = (string) file_get_contents($file);

            self::assertTrue(
                str_contains($source, 'isGranted(') || str_contains($source, 'denyAccessUnlessGranted('),
                \sprintf('В %s указано право, но проверка не выполняется через Voter.', self::relativePath($file)),
            );
        }
    }

    private function assertNoRoleConstants(string $file): void
    {
        foreach (PhpSourceScanner::staticReferences($file) as $reference) {
            self::assertStringEndsNotWith(
                'Role',
                ltrim($reference, '\\'),
                \sprintf('В %s роль сравнивается напрямую: решение о доступе принимает Voter.', self::relativePath($file)),
            );
        }
    }

    private function assertNoSecurityRoleComputation(string $file): void
    {
        self::assertNotContains(
            'securityRole',
            PhpSourceScanner::memberAccesses($file),
            \sprintf('В %s роль превращается в строку безопасности: это работа инфраструктуры.', self::relativePath($file)),
        );
    }

    private static function relativePath(string $file): string
    {
        return 'src/'.ltrim(str_replace('\\', '/', substr($file, \strlen(self::SRC))), '/');
    }
}
