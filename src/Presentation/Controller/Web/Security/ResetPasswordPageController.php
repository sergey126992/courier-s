<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web\Security;

use App\Application\Identity\ResetPassword;
use App\Domain\Identity\Exception\InvalidSignature;
use App\Presentation\Form\Security\ResetPasswordFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Страница установки нового пароля по ссылке из письма.
 *
 * Ссылка защищена подписью и сроком, форма — CSRF-токеном.
 */
final class ResetPasswordPageController extends AbstractController
{
    #[Route('/password/reset/{token}', name: 'app_password_reset', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        string $token,
        ResetPassword $resetPassword,
        UriSigner $uriSigner,
        TranslatorInterface $translator,
    ): Response {
        if (!$uriSigner->checkRequest($request)) {
            throw InvalidSignature::create();
        }

        $form = $this->createForm(ResetPasswordFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{plainPassword: string} $data */
            $data = $form->getData();

            try {
                ($resetPassword)($token, $data['plainPassword']);

                $this->addFlash('success', 'password_reset.flash_done');

                return $this->redirectToRoute('app_login');
            } catch (InvalidSignature) {
                $form->addError(new FormError($translator->trans('problem.invalid_signature.detail')));
            }
        }

        return $this->render('security/password_reset.html.twig', [
            'form' => $form,
            'token' => $token,
        ]);
    }
}
