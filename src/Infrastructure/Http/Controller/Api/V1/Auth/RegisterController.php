<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Auth;

use App\Application\Identity\RegisterSender;
use App\Infrastructure\Http\Request\Identity\RegisterRequest;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * Регистрация отправителя: 201 и Location на созданный ресурс.
 */
#[Route('/api/v1/auth/register', name: 'api_auth_register', methods: ['POST'])]
final readonly class RegisterController
{
    public function __construct(
        private RegisterSender $registerSender,
        private UrlGeneratorInterface $urlGenerator,
    ) {
    }

    #[OA\Post(
        summary: 'Зарегистрировать отправителя',
        description: 'Создаёт аккаунт отправителя и отправляет письмо подтверждения адреса. Роль всегда «отправитель»: чужие роли в теле не принимаются.',
        tags: ['Аутентификация'],
        requestBody: new OA\RequestBody(
            required: true,
            description: 'Почта, пароль с подтверждением и подпись профиля',
            content: new OA\JsonContent(
                ref: new Model(type: RegisterRequest::class),
                example: [
                    'email' => 'sender@example.com',
                    'password' => 'password123',
                    'passwordConfirm' => 'password123',
                    'name' => 'Иван Отправителев',
                    'phone' => '+79990000000',
                    'company' => 'ООО Ромашка',
                ],
            ),
        ),
        responses: [
            new OA\Response(
                response: 201,
                description: 'Аккаунт создан, письмо подтверждения отправлено',
                content: new OA\JsonContent(
                    properties: [
                        new OA\Property(property: 'id', type: 'string', format: 'uuid'),
                        new OA\Property(property: 'email', type: 'string', format: 'email'),
                        new OA\Property(property: 'status', type: 'string', example: 'pending_verification'),
                    ],
                ),
            ),
            new OA\Response(response: 422, description: 'Ошибка валидации или занятая почта', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(#[MapRequestPayload] RegisterRequest $payload): JsonResponse
    {
        $userId = ($this->registerSender)(
            $payload->email,
            $payload->password,
            $payload->name,
            $payload->phone,
            $payload->company,
        );

        $response = new JsonResponse(
            [
                'id' => $userId,
                'email' => mb_strtolower(trim($payload->email)),
                'status' => 'pending_verification',
            ],
            Response::HTTP_CREATED,
        );

        $response->headers->set('Location', $this->urlGenerator->generate('api_profile_read', [], UrlGeneratorInterface::ABSOLUTE_PATH));

        return $response;
    }
}
