<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Jwt;

use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\InvalidTokenException;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Проверяет версию токена.
 *
 * После смены пароля версия пользователя увеличивается, и все ранее выданные
 * токены (даже не попавшие в денилист) перестают действовать.
 */
#[AsEventListener(event: Events::JWT_AUTHENTICATED)]
final readonly class TokenVersionListener
{
    public function __invoke(JWTAuthenticatedEvent $event): void
    {
        $user = $event->getToken()->getUser();

        if (!$user instanceof UserRecord) {
            return;
        }

        $version = $event->getPayload()['ver'] ?? null;

        if (!is_numeric($version)) {
            throw new InvalidTokenException('Token version is missing.');
        }

        if ((int) $version !== $user->tokenVersion()) {
            throw new InvalidTokenException('Token version is outdated.');
        }
    }
}
