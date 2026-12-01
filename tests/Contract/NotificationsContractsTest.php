<?php

declare(strict_types=1);

namespace App\Tests\Contract;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Контрактный уровень. Пока проверяется только то, что общие схемы событий
 * Laravel-версии доступны приложению; сами контракты появятся в этапе S11.
 */
final class NotificationsContractsTest extends TestCase
{
    private const string SCHEMA_DIRECTORY = __DIR__.'/../../contracts/notifications';

    #[Test]
    public function sharedNotificationSchemasAreMounted(): void
    {
        self::assertDirectoryExists(
            self::SCHEMA_DIRECTORY,
            'Каталог courier/contracts/notifications монтируется в /app/contracts (см. compose.yaml).',
        );

        $schemas = glob(self::SCHEMA_DIRECTORY.'/*.json');

        self::assertIsArray($schemas);
        self::assertNotEmpty($schemas, 'В каталоге общих схем нет ни одного JSON-файла.');
    }
}
