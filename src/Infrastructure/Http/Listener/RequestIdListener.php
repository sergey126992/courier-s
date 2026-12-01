<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Listener;

use App\Infrastructure\Http\RequestId\RequestIdContext;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Uid\Uuid;

/**
 * Идентификатор запроса: принимаем валидный X-Request-Id от клиента,
 * иначе генерируем UUID v7; отдаём его в заголовке ответа и в контексте логов.
 */
final readonly class RequestIdListener implements EventSubscriberInterface
{
    public const string ATTRIBUTE = 'request_id';
    public const string HEADER = 'X-Request-Id';

    private const string PATTERN = '/^[A-Za-z0-9._-]{8,64}$/';

    public function __construct(
        private RequestIdContext $context,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // Выше роутера (32) и фаервола (8): идентификатор есть у любого запроса.
            KernelEvents::REQUEST => ['onKernelRequest', 1024],
            KernelEvents::RESPONSE => ['onKernelResponse', 0],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $request = $event->getRequest();
        $requestId = $this->normalize($request->headers->get(self::HEADER));

        $request->attributes->set(self::ATTRIBUTE, $requestId);
        $request->headers->set(self::HEADER, $requestId);
        $this->context->set($requestId);
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        if (!$event->isMainRequest()) {
            return;
        }

        $requestId = $event->getRequest()->attributes->get(self::ATTRIBUTE) ?? $this->context->get();

        if (!\is_string($requestId) || '' === $requestId) {
            return;
        }

        $event->getResponse()->headers->set(self::HEADER, $requestId);
    }

    private function normalize(?string $candidate): string
    {
        if (null !== $candidate && 1 === preg_match(self::PATTERN, $candidate)) {
            return $candidate;
        }

        return Uuid::v7()->toRfc4122();
    }
}
