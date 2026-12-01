<?php

declare(strict_types=1);

namespace App\Domain\Shared\Exception;

/**
 * Локаль пришла в домен в неверном формате.
 */
final class InvalidLocale extends \InvalidArgumentException
{
    public static function becauseOfFormat(string $value): self
    {
        return new self(\sprintf('Локаль "%s" не соответствует формату (например, ru или ru_RU).', $value));
    }
}
