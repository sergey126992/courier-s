<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Problem;

use App\Domain\Exception\DomainExceptionInterface;
use App\Domain\Exception\ProblemDetailsProvider;
use App\Domain\Shared\Exception\TooManyRequests;
use Psr\Log\LoggerInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Serializer\Exception\ExtraAttributesException;
use Symfony\Component\Validator\Exception\ValidationFailedException;

/**
 * Единый формат ошибок RFC 7807 (application/problem+json).
 *
 * Тип ошибки определяет HTTP-статус и машинный код, а текст берётся из
 * переводов: наружу не уходят ни стектрейсы, ни внутренние сообщения.
 */
final readonly class ProblemListener implements EventSubscriberInterface
{
    public function __construct(
        private ProblemFactory $problems,
        private LoggerInterface $logger,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        // Раньше стандартного ErrorListener (-128): ответ формируем мы,
        // стандартный обработчик увидит готовый ответ и не вмешается.
        return [
            KernelEvents::EXCEPTION => ['onKernelException', 0],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        if (!$event->isMainRequest() || null !== $event->getResponse()) {
            return;
        }

        $throwable = $event->getThrowable();
        $request = $event->getRequest();
        $problem = $this->resolve($throwable);

        $logContext = [
            'exception' => $throwable,
            'error_code' => $problem['code'],
            'status' => $problem['status'],
            'request_id' => $this->problems->requestId($request),
        ];

        if ($problem['status'] >= 500) {
            // Непредвиденное: в тело не уходит ни стектрейс, ни текст исключения.
            $this->logger->error('Unhandled exception', $logContext);
        } else {
            $this->logger->info('Request rejected', $logContext);
        }

        $event->setResponse($this->problems->create(
            $request,
            $problem['status'],
            $problem['code'],
            $problem['errors'],
            $problem['headers'],
            $problem['detail'],
        ));
    }

    /**
     * @return array{
     *     status: int,
     *     code: string,
     *     errors: list<array<string, mixed>>,
     *     headers: array<string, string>,
     *     detail: string|null
     * }
     */
    private function resolve(\Throwable $throwable): array
    {
        $validationFailure = $this->findValidationFailure($throwable);

        if (null !== $validationFailure) {
            return $this->problem(422, 'VALIDATION_FAILED', $this->mapViolations($validationFailure));
        }

        if ($throwable instanceof ExtraAttributesException) {
            // Тело запроса содержит поля вне контракта: клиенту перечисляем их.
            return $this->problem(422, 'VALIDATION_FAILED', array_map(
                static fn (string $field): array => [
                    'field' => $field,
                    'message' => 'error.request.unknown_field',
                ],
                $throwable->getExtraAttributes(),
            ));
        }

        if ($throwable instanceof \Doctrine\ORM\OptimisticLockException) {
            // Параллельное изменение заказа: клиент должен перечитать состояние.
            return $this->problem(409, 'CONCURRENT_MODIFICATION');
        }

        if ($throwable instanceof TooManyRequests) {
            return $this->problem(
                429,
                'RATE_LIMITED',
                [],
                ['Retry-After' => (string) $throwable->retryAfterSeconds()],
            );
        }

        if ($throwable instanceof DomainExceptionInterface) {
            return $this->problem(
                self::statusForDomainCode($throwable->errorCode()),
                $throwable->errorCode(),
                $this->domainErrors($throwable),
            );
        }

        if ($throwable instanceof AuthenticationException) {
            return $this->problem(401, 'UNAUTHORIZED');
        }

        if ($throwable instanceof AccessDeniedException || $throwable instanceof AccessDeniedHttpException) {
            // Отказ в правах всегда приходит одним кодом: клиенту не важно,
            // кто именно его вынес — Voter, firewall или контроллер.
            return $this->problem(403, 'ACCESS_DENIED');
        }

        if ($throwable instanceof NotFoundHttpException) {
            return $this->problem(404, 'ROUTE_NOT_FOUND');
        }

        if ($throwable instanceof MethodNotAllowedHttpException) {
            return $this->problem(405, 'METHOD_NOT_ALLOWED');
        }

        if ($throwable instanceof HttpExceptionInterface) {
            $status = $throwable->getStatusCode();

            return $this->problem(
                $status,
                self::codeForStatus($status),
                [],
                $throwable->getHeaders(),
                $status >= 500 ? null : $throwable->getMessage(),
            );
        }

        return $this->problem(500, 'INTERNAL_ERROR');
    }

    /**
     * @param list<array<string, mixed>> $errors
     * @param array<string, string>      $headers
     *
     * @return array{status: int, code: string, errors: list<array<string, mixed>>, headers: array<string, string>, detail: string|null}
     */
    private function problem(int $status, string $code, array $errors = [], array $headers = [], ?string $detail = null): array
    {
        return [
            'status' => $status,
            'code' => $code,
            'errors' => $errors,
            'headers' => $headers,
            'detail' => $detail,
        ];
    }

    /**
     * Предметные подробности доменной ошибки: поле запроса и значения,
     * которые помогут клиенту исправить данные (предел веса, радиус, транспорт).
     *
     * @return list<array<string, mixed>>
     */
    private function domainErrors(DomainExceptionInterface $throwable): array
    {
        if (!$throwable instanceof ProblemDetailsProvider) {
            return [];
        }

        $details = $throwable->problemDetails();

        return [
            [
                'field' => $details['field'],
                // Ключ перевода: текст подставит ProblemFactory.
                'message' => 'problem.'.strtolower($throwable->errorCode()).'.error',
            ] + $details['details'],
        ];
    }

    /**
     * Соответствие доменных кодов и HTTP-статусов (ЧТЗ: FR-API-103, FR-API-106).
     */
    private static function statusForDomainCode(string $code): int
    {
        return match ($code) {
            'INVALID_CREDENTIALS' => 401,
            'EMAIL_NOT_VERIFIED', 'INVALID_SIGNATURE', 'ROLE_CHANGE_FORBIDDEN' => 403,
            'USER_NOT_FOUND', 'ORDER_NOT_FOUND', 'ASSIGNMENT_NOT_FOUND', 'SHIFT_NOT_FOUND' => 404,
            // Курьер без профиля: действие недоступно его роли (FR-DSP-105).
            'FORBIDDEN' => 403,
            // Конфликты состояния смены и назначения (ЧТЗ, раздел 8.2).
            'COURIER_SHIFT_ALREADY_OPEN', 'COURIER_SHIFT_OVERLAP', 'COURIER_SHIFT_NOT_OPEN',
            'COURIER_INACTIVE', 'SHIFT_HAS_ACTIVE_ASSIGNMENT',
            'NO_COURIER_AVAILABLE', 'COURIER_NOT_AVAILABLE', 'ASSIGNMENT_NOT_ACTIVE' => 409,
            // Лента геоточек только дополняется: изменение — дефект кода.
            'TRACKING_POINTS_ARE_IMMUTABLE' => 500,
            // Неизвестное правило подбора — ошибка конфигурации, а не данных клиента.
            'UNKNOWN_SELECTION_STRATEGY' => 500,
            // Недопустимый переход — конфликт состояния заказа (ЧТЗ, раздел 8.1).
            'ORDER_STATUS_TRANSITION_NOT_ALLOWED' => 409,
            // В периоде есть заказы с чужой валютой: отчёт не строится (FR-RPT-154).
            'REPORT_CURRENCY_MISMATCH' => 409,
            // Изменение истории — дефект кода, а не данных клиента.
            'ORDER_STATUS_HISTORY_IS_IMMUTABLE' => 500,
            // Провайдер расстояний недоступен: это отказ внешней зависимости,
            // а не ошибка данных клиента, поэтому 503 (ЧТЗ, раздел 8.1).
            'DISTANCE_PROVIDER_UNAVAILABLE' => 503,
            // Сервис оповещений выключен или не ответил (пункт 37 плана).
            'NOTIFICATION_SERVICE_UNAVAILABLE' => 503,
            'RATE_LIMITED' => 429,
            default => 422,
        };
    }

    private function findValidationFailure(\Throwable $throwable): ?ValidationFailedException
    {
        for ($current = $throwable; null !== $current; $current = $current->getPrevious()) {
            if ($current instanceof ValidationFailedException) {
                return $current;
            }
        }

        return null;
    }

    /**
     * @return list<array{field: string, message: string}>
     */
    private function mapViolations(ValidationFailedException $exception): array
    {
        $errors = [];

        foreach ($exception->getViolations() as $violation) {
            $errors[] = [
                'field' => $violation->getPropertyPath() ?: 'request',
                'message' => (string) $violation->getMessage(),
            ];
        }

        return $errors;
    }

    private static function codeForStatus(int $status): string
    {
        return match ($status) {
            400 => 'BAD_REQUEST',
            401 => 'UNAUTHORIZED',
            403 => 'FORBIDDEN',
            404 => 'NOT_FOUND',
            405 => 'METHOD_NOT_ALLOWED',
            409 => 'CONFLICT',
            415 => 'UNSUPPORTED_MEDIA_TYPE',
            422 => 'UNPROCESSABLE_ENTITY',
            429 => 'RATE_LIMITED',
            503 => 'SERVICE_UNAVAILABLE',
            default => 'HTTP_ERROR',
        };
    }
}
