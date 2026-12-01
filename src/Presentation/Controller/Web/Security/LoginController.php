<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web\Security;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

/**
 * Вход и выход.
 *
 * Страница входа показывает форму; пару email/пароль проверяет firewall.
 * Маршрут выхода нужен только как адрес: сам запрос перехватывает
 * firewall по имени маршрута (`logout.path`), контроллер не выполняется.
 */
final class LoginController extends AbstractController
{
    #[Route('/login', name: 'app_login', methods: ['GET', 'POST'])]
    public function login(AuthenticationUtils $authenticationUtils): Response
    {
        // Личный кабинет появится на этапе S9: пока вошедшего ведём на страницу состояния.
        if (null !== $this->getUser()) {
            return $this->redirectToRoute('health_check');
        }

        return $this->render('security/login.html.twig', [
            'last_username' => $authenticationUtils->getLastUsername(),
            'error' => $authenticationUtils->getLastAuthenticationError(),
        ]);
    }

    #[Route('/logout', name: 'app_logout', methods: ['GET'])]
    public function logout(): never
    {
        throw new \LogicException('Этот код выполняет firewall: маршрут нужен только как адрес выхода.');
    }
}
