<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\RequestPasswordReset;
use App\Application\Shared\Port\RateLimiter;
use App\Infrastructure\Http\Request\Identity\ForgotPasswordRequest;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Запрос ссылки восстановления пароля.
 *
 * Ответ всегда 202: существование адреса наружу не раскрывается.
 */
#[Route('/api/v1/auth/password/forgot', name: 'api_auth_password_forgot', methods: ['POST'])]
final readonly class ForgotPasswordController
{
    public function __construct(
        private RequestPasswordReset $requestPasswordReset,
        private RateLimiter $rateLimiter,
    ) {
    }

    #[OA\Post(
        summary: 'Запросить восстановление пароля',
        description: 'Отправляет письмо со ссылкой сброса. Ответ всегда 202: существование адреса наружу не раскрывается. Частота ограничена по адресу клиента.',
        tags: ['Аутентификация'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: ForgotPasswordRequest::class),
                example: ['email' => 'sender@example.com'],
            ),
        ),
        responses: [
            new OA\Response(response: 202, description: 'Запрос принят', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'accepted')])),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много запросов', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(Request $request, #[MapRequestPayload] ForgotPasswordRequest $payload): JsonResponse
    {
        $this->rateLimiter->consume('password_forgot', $request->getClientIp() ?? 'unknown');

        ($this->requestPasswordReset)($payload->email);

        return new JsonResponse(['status' => 'accepted'], Response::HTTP_ACCEPTED);
    }
}
