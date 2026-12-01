<?php

declare(strict_types=1);

namespace App\Application\Order;

/**
 * Курсор keyset-пагинации: время создания и идентификатор заказа.
 *
 * Кодируется в непрозрачную строку, чтобы клиент не строил запросы сам:
 * порядок задан сервером — `(created_at DESC, id DESC)` (FR-ORD-132).
 */
final readonly class OrderCursor
{
    private const string SEPARATOR = '|';

    public function __construct(
        public \DateTimeImmutable $createdAt,
        public string $id,
    ) {
    }

    /**
     * Кодирует курсор в строку для ссылок пагинации.
     */
    public function encode(): string
    {
        return rtrim(strtr(base64_encode($this->createdAt->format('Y-m-d\TH:i:s.uP').self::SEPARATOR.$this->id), '+/', '-_'), '=');
    }

    /**
     * Разбирает курсор; null — значение не является корректным курсором.
     */
    public static function decode(?string $value): ?self
    {
        if (null === $value || '' === $value) {
            return null;
        }

        $padded = strtr($value, '-_', '+/');
        $padding = \strlen($padded) % 4;

        if (0 !== $padding) {
            $padded .= str_repeat('=', 4 - $padding);
        }

        $decoded = base64_decode($padded, true);

        if (false === $decoded) {
            return null;
        }

        $parts = explode(self::SEPARATOR, $decoded, 2);

        if (2 !== \count($parts)) {
            return null;
        }

        $createdAt = \DateTimeImmutable::createFromFormat('Y-m-d\TH:i:s.uP', $parts[0]);

        if (false === $createdAt || '' === $parts[1]) {
            return null;
        }

        return new self($createdAt, $parts[1]);
    }
}
