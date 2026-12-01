<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Problem;

use Lexik\Bundle\JWTAuthenticationBundle\Event\AuthenticationFailureEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTExpiredEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTInvalidEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Event\JWTNotFoundEvent;
use Lexik\Bundle\JWTAuthenticationBundle\Events;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ошибки токена в едином формате RFC 7807.
 *
 * Бандл JWT по умолчанию отвечает своим коротким JSON; здесь мы подменяем
 * ответ на общий формат, чтобы клиент разбирал ошибки одним способом.
 */
final readonly class JwtFailureListener
{
    public function __construct(
        private ProblemFactory $problems,
    ) {
    }

    #[AsEventListener(event: Events::JWT_NOT_FOUND)]
    public function onTokenMissing(JWTNotFoundEvent $event): void
    {
        $this->respond($event, 'UNAUTHORIZED');
    }

    #[AsEventListener(event: Events::JWT_INVALID)]
    public function onTokenInvalid(JWTInvalidEvent $event): void
    {
        $this->respond($event, 'TOKEN_INVALID');
    }

    #[AsEventListener(event: Events::JWT_EXPIRED)]
    public function onTokenExpired(JWTExpiredEvent $event): void
    {
        $this->respond($event, 'TOKEN_EXPIRED');
    }

    private function respond(AuthenticationFailureEvent $event, string $code): void
    {
        $request = $event->getRequest();

        if (null === $request) {
            // Вне HTTP-контекста подменять нечего: остаётся ответ бандла.
            return;
        }

        $event->setResponse($this->problems->create($request, Response::HTTP_UNAUTHORIZED, $code));
    }
}
