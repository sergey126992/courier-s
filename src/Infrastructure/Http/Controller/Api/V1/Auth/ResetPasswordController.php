<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\ResetPassword;
use App\Infrastructure\Http\Request\Identity\ResetPasswordRequest;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Установка нового пароля по одноразовому токену.
 */
#[Route('/api/v1/auth/password/reset', name: 'api_auth_password_reset', methods: ['POST'])]
final readonly class ResetPasswordController
{
    public function __construct(
        private ResetPassword $resetPassword,
    ) {
    }

    #[OA\Post(
        summary: 'Установить новый пароль',
        description: 'Принимает одноразовый токен из письма и новый пароль с подтверждением. Просроченный или поддельный токен отклоняется.',
        tags: ['Аутентификация'],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: ResetPasswordRequest::class),
                example: ['token' => 'reset-token-from-mail', 'password' => 'password123', 'passwordConfirm' => 'password123'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Пароль изменён', content: new OA\JsonContent(properties: [new OA\Property(property: 'status', type: 'string', example: 'password_changed')])),
            new OA\Response(response: 422, description: 'Ошибка валидации или недействительный токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(#[MapRequestPayload] ResetPasswordRequest $payload): JsonResponse
    {
        ($this->resetPassword)($payload->token, $payload->password);

        return new JsonResponse(['status' => 'password_changed']);
    }
}
