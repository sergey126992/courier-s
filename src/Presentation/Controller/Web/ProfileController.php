<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Identity\ReadProfile;
use App\Domain\Security\Permission;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\User\UserInterface as SecurityUserInterface;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

/**
 * Личный кабинет: свой профиль на веб-странице.
 *
 * Доступ к странице закрыт правилом access_control (ROLE_USER), а видимость
 * действий решает `is_granted()` в шаблоне.
 */
final class ProfileController extends AbstractController
{
    #[Route('/profile', name: 'app_profile', methods: ['GET'])]
    public function __invoke(
        #[CurrentUser] SecurityUserInterface $user,
        ReadProfile $readProfile,
    ): Response {
        $profile = $readProfile($user->getUserIdentifier());

        $this->denyAccessUnlessGranted(Permission::PROFILE_VIEW, $profile);

        return $this->render('profile/show.html.twig', ['profile' => $profile]);
    }
}
