<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Profile;

use App\Application\Identity\ReadProfile;
use App\Domain\Identity\Exception\UserNotFound;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Identity\ProfileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

/**
 * Профиль по идентификатору (FR-IDN-307, FR-API-106).
 *
 * Чужой профиль отдаётся как несуществующий: 404 с тем же кодом
 * USER_NOT_FOUND, что и для неизвестного идентификатора.
 */
#[Route('/api/v1/users/{id}', name: 'api_user_profile_read', methods: ['GET'])]
final readonly class ReadProfileByIdController
{
    public function __construct(
        private ReadProfile $readProfile,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    public function __invoke(string $id): JsonResponse
    {
        $profile = ($this->readProfile)($id);

        if (!$this->access->isGranted(Permission::PROFILE_VIEW, $profile)) {
            throw UserNotFound::withId($id);
        }

        return new JsonResponse(ProfileResponse::from($profile));
    }
}
