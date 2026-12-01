<?php

declare(strict_types=1);

namespace App\Infrastructure\Security\Jwt;

use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTAuthenticatedEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Кладёт данные токена (jti и exp) в атрибуты запроса:
 * их использует выход из системы, чтобы отозвать именно этот токен.
 */
#[AsEventListener(event: Events::JWT_AUTHENTICATED)]
final readonly class JwtRequestAttributesListener
{
    public function __construct(
        private RequestStack $requestStack,
    ) {
    }

    public function __invoke(JWTAuthenticatedEvent $event): void
    {
        $request = $this->requestStack->getCurrentRequest();

        if (null === $request) {
            return;
        }

        $payload = $event->getPayload();

        $request->attributes->set('jwt_jti', $payload['jti'] ?? null);
        $request->attributes->set('jwt_exp', isset($payload['exp']) ? (int) $payload['exp'] : null);
    }
}
