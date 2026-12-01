<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controller\Api\V1\Profile;

use App\Application\Identity\ReadProfile;
use App\Domain\Security\Permission;
use App\Infrastructure\Http\Response\Identity\ProfileResponse;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Свой профиль: только собственные данные.
 *
 * Право проверяет Voter, а не контроллер: здесь только вызов проверки.
 */
#[Route('/api/v1/profile', name: 'api_profile_read', methods: ['GET'])]
final readonly class ReadProfileController
{
    public function __construct(
        private ReadProfile $readProfile,
        private AuthorizationCheckerInterface $access,
    ) {
    }

    public function __invoke(#[CurrentUser] SecurityUserInterface $user): JsonResponse
    {
        $profile = ($this->readProfile)($user->getUserIdentifier());

        if (!$this->access->isGranted(Permission::PROFILE_VIEW, $profile)) {
            throw new AccessDeniedException();
        }

        return new JsonResponse(ProfileResponse::from($profile));
    }
}
