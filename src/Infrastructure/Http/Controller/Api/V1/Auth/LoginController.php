<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\LoginUser;
use App\Application\Shared\Port\RateLimiter;
use App\Infrastructure\Http\Request\Identity\LoginRequest;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Вход по email и паролю: в ответе — токен доступа.
 *
 * Попытки входа ограничены дважды: по адресу клиента и по email,
 * чтобы перебор не помогал ни с одного IP, ни по одному аккаунту.
 */
#[Route('/api/v1/auth/login', name: 'api_auth_login', methods: ['POST'])]
final readonly class LoginController
{
    public function __construct(
        private LoginUser $loginUser,
        private RateLimiter $rateLimiter,
    ) {
    }

    #[OA\Post(
        summary: 'Войти и получить токен',
        description: 'Проверяет почту и пароль. Частота попыток ограничена и по адресу клиента, и по почте, чтобы перебор не помогал ни с одного адреса, ни по одному аккаунту.',
        tags: ['Аутентификация'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: LoginRequest::class),
                example: ['email' => 'sender@example.com', 'password' => 'password123'],
            ),
        ),
        responses: [
            new OA\Response(
                response: 200,
                description: 'Токен доступа и срок его действия',
                content: new OA\JsonContent(properties: [
                    new OA\Property(property: 'token', type: 'string'),
                    new OA\Property(property: 'expires_at', type: 'string', format: 'date-time'),
                ]),
            ),
            new OA\Response(response: 401, description: 'Неверные учётные данные или почта не подтверждена', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 429, description: 'Слишком много попыток входа', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(Request $request, #[MapRequestPayload] LoginRequest $payload): JsonResponse
    {
        $this->rateLimiter->consume('login_ip', $request->getClientIp() ?? 'unknown');
        $this->rateLimiter->consume('login_email', mb_strtolower(trim($payload->email)));

        $token = ($this->loginUser)($payload->email, $payload->password);

        return new JsonResponse(
            [
                'token' => $token,
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ],
            Response::HTTP_OK,
        );
    }
}
