<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Listener;

use App\Application\Order\IdempotencyRecord;
use App\Application\Order\Port\IdempotencyStorage;
use App\Infrastructure\Http\Problem\ProblemFactory;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorageInterface;

/**
 * Идемпотентность создания заказа (FR-ORD-108…112).
 *
 * Слой работает до операции: ключ обязателен, повтор с тем же телом получает
 * сохранённый ответ, другое тело — конфликт ключа, одновременный повтор —
 * конфликт состояния. Ключ скоупится пользователем, поэтому отправители
 * не мешают друг другу.
 */
final readonly class IdempotencyListener implements EventSubscriberInterface
{
    /**
     * Атрибут запроса с занятым ключом: нужен слою ответа.
     */
    public const string ATTRIBUTE = 'idempotency_record';

    public const string HEADER = 'Idempotency-Key';

    /**
     * Ограничения на ключ из ЧТЗ 8.2.
     */
    private const int MIN_LENGTH = 16;

    private const int MAX_LENGTH = 64;

    private const string ROUTE = 'api_order_create';

    public function __construct(
        private IdempotencyStorage $storage,
        private ProblemFactory $problems,
        private TokenStorageInterface $tokenStorage,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            // После фаервола (8) и до контроллера: операция не должна начаться
            // повторно, если ключ уже занят.
            KernelEvents::REQUEST => ['onKernelRequest', 4],
            KernelEvents::RESPONSE => ['onKernelResponse', -10],
        ];
    }

    public function onKernelRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (!$event->isMainRequest() || self::ROUTE !== $request->attributes->get('_route')) {
            return;
        }

        $userId = $this->tokenStorage->getToken()?->getUser()?->getUserIdentifier();

        if (null === $userId) {
            return;
        }

        $key = (string) $request->headers->get(self::HEADER, '');

        if (\strlen($key) < self::MIN_LENGTH || \strlen($key) > self::MAX_LENGTH) {
            $event->setResponse($this->headerProblem($request));

            return;
        }

        $record = $this->storage->begin($userId, $key, $this->hash($request));

        if ($record->owned) {
            $request->attributes->set(self::ATTRIBUTE, $record);

            return;
        }

        if ($record->isReplay()) {
            if ($record->requestHash !== $this->hash($request)) {
                $event->setResponse($this->problems->create($request, 422, 'IDEMPOTENCY_KEY_CONFLICT'));

                return;
            }

            $event->setResponse($this->replay($record));

            return;
        }

        $event->setResponse($this->problems->create($request, 409, 'IDEMPOTENCY_KEY_IN_PROGRESS'));
    }

    public function onKernelResponse(ResponseEvent $event): void
    {
        $request = $event->getRequest();
        $record = $request->attributes->get(self::ATTRIBUTE);

        if (!$record instanceof IdempotencyRecord) {
            return;
        }

        $response = $event->getResponse();

        if ($response->isSuccessful()) {
            $this->storage->complete($record, $response->getStatusCode(), (string) $response->getContent());

            return;
        }

        // Неуспешный запрос не должен блокировать ключ: клиент исправит данные и повторит.
        $this->storage->release($record);
    }

    private function replay(IdempotencyRecord $record): JsonResponse
    {
        $response = JsonResponse::fromJsonString(
            (string) $record->responseBody,
            $record->responseCode ?? Response::HTTP_OK,
        );
        $response->headers->set('Idempotent-Replay', 'true');

        return $response;
    }

    /**
     * Ключ запроса: метод, путь и тело. Случайный заголовок в хеш не входит.
     */
    private function hash(Request $request): string
    {
        return hash('sha256', $request->getMethod().' '.$request->getPathInfo().' '.$request->getContent());
    }

    private function headerProblem(Request $request): JsonResponse
    {
        return $this->problems->create($request, 422, 'VALIDATION_FAILED', [[
            'field' => 'header.'.self::HEADER,
            'message' => 'error.idempotency_key',
        ]]);
    }
}
