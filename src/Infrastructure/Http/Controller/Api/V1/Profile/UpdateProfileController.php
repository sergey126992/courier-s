<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Profile;

use App\Application\Identity\ReadProfile;
use App\Application\Identity\UpdateProfile;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Request\Identity\UpdateProfileRequest;
use App\Infrastructure\Http\Response\Identity\ProfileResponse;
use Nelmio\ApiDocBundle\Attribute\Model;
use OpenApi\Attributes as OA;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Изменение своего профиля. Роль через профиль не меняется.
 */
#[Route('/api/v1/profile', name: 'api_profile_update', methods: ['PATCH'])]
final readonly class UpdateProfileController
{
    public function __construct(
        private UpdateProfile $updateProfile,
        private ReadProfile $readProfile,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    #[OA\Patch(
        summary: 'Изменить свой профиль',
        description: 'Меняет подпись профиля и адрес по умолчанию. Роль через профиль не меняется: поле `role` отклоняется (422 `ROLE_CHANGE_FORBIDDEN`).',
        tags: ['Профиль'],
        security: [['bearerAuth' => []]],
        requestBody: new OA\RequestBody(
            required: true,
            content: new OA\JsonContent(
                ref: new Model(type: UpdateProfileRequest::class),
                example: ['name' => 'Иван Отправителев', 'phone' => '+79990000000', 'company' => 'ООО Ромашка'],
            ),
        ),
        responses: [
            new OA\Response(response: 200, description: 'Профиль обновлён', content: new OA\JsonContent(properties: [new OA\Property(property: 'data', type: 'object', additionalProperties: true)])),
            new OA\Response(response: 401, description: 'Требуется токен', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 403, description: 'Нет права редактирования', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
            new OA\Response(response: 422, description: 'Ошибка валидации', content: new OA\JsonContent(ref: '#/components/schemas/Problem')),
        ],
    )]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        #[MapRequestPayload] UpdateProfileRequest $payload,
    ): JsonResponse {
        $userId = $user->getUserIdentifier();
        $current = ($this->readProfile)($userId);

        if (!$this->access->isGranted(Permission::PROFILE_EDIT, $current)) {
            throw new AccessDeniedException();
        }

        $profile = ($this->updateProfile)(
            $userId,
            $payload->name,
            $payload->phone,
            $payload->company,
            $payload->defaultAddress,
            $payload->role,
        );

        return new JsonResponse(ProfileResponse::from($profile));
    }
}
