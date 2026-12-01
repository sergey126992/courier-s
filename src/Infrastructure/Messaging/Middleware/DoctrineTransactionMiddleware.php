<?php

declare(strict_types=1);

namespace App\Infrastructure\Messaging\Middleware;

use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Middleware\MiddlewareInterface;
use Symfony\Component\Messenger\Middleware\StackInterface;

/**
 * Транзакция вокруг обработчика (пункт 25 плана).
 *
 * Падение обработчика откатывает всё изменение целиком: половина эффекта
 * не останется. Вложенные транзакции Doctrine поддерживает через savepoint.
 */
final readonly class DoctrineTransactionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private EntityManagerInterface $entityManager,
    ) {
    }

    public function handle(Envelope $envelope, StackInterface $stack): Envelope
    {
        return $this->entityManager->wrapInTransaction(fn (): Envelope => $stack->next()->handle($envelope, $stack));
    }
}
