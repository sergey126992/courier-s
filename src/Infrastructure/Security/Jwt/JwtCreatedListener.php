<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Jwt;

use App\Infrastructure\Persistence\Doctrine\Entity\Identity\UserRecord;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTCreatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;

/**
 * Формирует полезную нагрузку токена.
 *
 * В токен попадают только технические данные: идентификатор пользователя,
 * роли, номер токена и срок жизни. Персональных данных нет.
 */
#[AsEventListener(event: Events::JWT_CREATED)]
final readonly class JwtCreatedListener
{
    public function __invoke(JWTCreatedEvent $event): void
    {
        $payload = $event->getData();
        $user = $event->getUser();

        $payload['sub'] = $user->getUserIdentifier();
        $payload['roles'] = $user->getRoles();
        $payload['jti'] = bin2hex(random_bytes(16));

        // Версия токена: смена пароля увеличивает её и гасит все старые токены.
        $payload['ver'] = $user instanceof UserRecord ? $user->tokenVersion() : 0;

        $event->setData($payload);
    }
}
