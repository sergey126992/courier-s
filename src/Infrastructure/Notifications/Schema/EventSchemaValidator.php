<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications\Schema;

use App\Application\Outbox\Port\ContractChecker;
use Opis\JsonSchema\Schema;
use Opis\JsonSchema\SchemaLoader;
use Opis\JsonSchema\Validator;

/**
 * Полная проверка конверта события по общим JSON Schema (draft 2020-12).
 *
 * Каталог схем задаётся конфигурацией (`courier.notifications.contracts_path`) и монтируется
 * только для чтения: тот же набор файлов читает сервис оповещений. Схемы индексируются по
 * `x-event-type` + `x-schema-version`, компилируются один раз и живут в памяти процесса.
 *
 * Неизвестный тип или версия — `EVENT_CONTRACT_UNKNOWN`: событие остаётся в журнале, повторов
 * по контракту нет. Нарушение схемы — `EVENT_CONTRACT_INVALID`. Наружу отдаётся только код:
 * значения полей события в ошибку и лог не попадают.
 */
final class EventSchemaValidator implements ContractChecker
{
    public const string UNKNOWN = 'EVENT_CONTRACT_UNKNOWN';

    public const string INVALID = 'EVENT_CONTRACT_INVALID';

    private const string DRAFT = '2020-12';

    /**
     * @var array<string, Schema>|null
     */
    private ?array $schemas = null;

    private readonly SchemaLoader $loader;

    private readonly Validator $validator;

    public function __construct(
        private readonly string $contractsPath,
    ) {
        $this->loader = new SchemaLoader();
        $this->validator = new Validator($this->loader);
    }

    /**
     * @param array<string, mixed> $envelope
     */
    public function check(string $eventType, array $envelope): ?string
    {
        $version = $envelope['schema_version'] ?? null;

        if (!\is_string($version) || '' === $version) {
            return self::UNKNOWN;
        }

        $schema = $this->schemas()[$this->key($eventType, $version)] ?? null;

        if (null === $schema) {
            return self::UNKNOWN;
        }

        $instance = json_decode(
            json_encode($envelope, \JSON_THROW_ON_ERROR),
            false,
            512,
            \JSON_THROW_ON_ERROR,
        );

        return null === $this->validator->schemaValidation($instance, $schema) ? null : self::INVALID;
    }

    /**
     * @return array<string, Schema>
     */
    private function schemas(): array
    {
        if (null !== $this->schemas) {
            return $this->schemas;
        }

        $schemas = [];

        foreach (glob($this->contractsPath.'/*.json') ?: [] as $file) {
            $raw = file_get_contents($file);

            if (false === $raw) {
                throw new \RuntimeException(\sprintf('Contract schema "%s" is not readable.', basename($file)));
            }

            /** @var array<string, mixed> $header */
            $header = json_decode($raw, true, 512, \JSON_THROW_ON_ERROR);
            $type = $header['x-event-type'] ?? null;
            $version = $header['x-schema-version'] ?? null;

            if (!\is_string($type) || '' === $type || !\is_string($version) || '' === $version) {
                throw new \RuntimeException(\sprintf('Contract schema "%s" does not declare an event type and a schema version.', basename($file)));
            }

            $document = json_decode($raw, false, 512, \JSON_THROW_ON_ERROR);

            if (!$document instanceof \stdClass) {
                throw new \RuntimeException(\sprintf('Contract schema "%s" is not a JSON object.', basename($file)));
            }

            $schemas[$this->key($type, $version)] = $this->loader->loadObjectSchema($document, null, self::DRAFT);
        }

        return $this->schemas = $schemas;
    }

    private function key(string $eventType, string $version): string
    {
        return $eventType.'@'.$version;
    }
}
