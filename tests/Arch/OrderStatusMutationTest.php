<?php

declare(strict_types=1);

namespace App\Tests\Arch;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Статус заказа меняется только через Workflow (FR-ORD-127, сценарий 15).
 *
 * Проверяется исходный код, а не поведение: прямой вызов точки записи статуса
 * вне слоя Workflow не должен появиться ни в одном будущем сценарии.
 */
final class OrderStatusMutationTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    private const string WORKFLOW_DIR = '/Infrastructure/Workflow/';

    /**
     * @return iterable<string, array{string}>
     */
    public static function statusWriteCalls(): iterable
    {
        yield 'setOrderStatus' => ['->setOrderStatus('];
        yield 'setStatus' => ['->setStatus('];
    }

    #[Test]
    #[DataProvider('statusWriteCalls')]
    public function statusIsWrittenOnlyByWorkflow(string $call): void
    {
        $offenders = [];

        foreach (PhpSourceScanner::phpFiles(self::SRC) as $file) {
            $path = str_replace('\\', '/', $file);

            if (str_contains($path, self::WORKFLOW_DIR)) {
                continue;
            }

            /** @var string $source */
            $source = file_get_contents($file);

            if (str_contains($source, $call)) {
                $offenders[] = 'src/'.ltrim(str_replace(self::SRC, '', $path), '/');
            }
        }

        self::assertSame([], $offenders, \sprintf('Запись статуса вызовом %s допустима только в слое Workflow.', $call));
    }

    #[Test]
    public function workflowConfigDeclaresOrderStateMachine(): void
    {
        $config = self::SRC.'/../config/packages/workflow.yaml';

        self::assertFileExists($config);

        /** @var string $source */
        $source = file_get_contents($config);

        self::assertStringContainsString('type: state_machine', $source);
        self::assertStringContainsString('pick_up', $source);
    }
}
