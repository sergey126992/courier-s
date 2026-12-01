<?php

declare(strict_types=1);

namespace App\Domain\Exception;

/**
 * База доменных исключений: сообщение для человека и код для кода.
 */
abstract class DomainException extends \DomainException implements DomainExceptionInterface
{
    public function __construct(
        string $message,
        private readonly string $errorCode,
    ) {
        parent::__construct($message);
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }
}
