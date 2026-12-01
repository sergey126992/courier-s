<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web\Security;

use App\Application\Identity\RequestPasswordReset;
use App\Application\Shared\Port\RateLimiter;
use App\Presentation\Form\Security\ForgotPasswordFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Страница запроса ссылки восстановления пароля.
 */
final class ForgotPasswordController extends AbstractController
{
    #[Route('/password/forgot', name: 'app_password_forgot', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        RequestPasswordReset $requestPasswordReset,
        RateLimiter $rateLimiter,
        TranslatorInterface $translator,
    ): Response {
        $form = $this->createForm(ForgotPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{email: string} $data */
            $data = $form->getData();

            try {
                $rateLimiter->consume('password_forgot', $request->getClientIp() ?? 'unknown');
                ($requestPasswordReset)($data['email']);

                // Одинаковый ответ для существующего и несуществующего адреса.
                return $this->redirectToRoute('app_password_forgot', ['sent' => 1]);
            } catch (\App\Domain\Shared\Exception\TooManyRequests) {
                $form->addError(new FormError($translator->trans('error.rate_limited')));
            }
        }

        return $this->render('security/password_forgot.html.twig', [
            'form' => $form,
            'sent' => $request->query->has('sent'),
        ]);
    }
}
