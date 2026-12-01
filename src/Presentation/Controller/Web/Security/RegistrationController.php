<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web\Security;

use App\Application\Identity\RegisterSender;
use App\Domain\Identity\Exception\EmailAlreadyRegistered;
use App\Presentation\Form\Security\RegistrationFormType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Страница регистрации отправителя.
 *
 * Это отдельный клиент того же сценария, что и API: бизнес-логика общая,
 * отличается только способ ответа (редирект против JSON).
 */
final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function __invoke(
        Request $request,
        RegisterSender $registerSender,
        TranslatorInterface $translator,
    ): Response {
        $form = $this->createForm(RegistrationFormType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var array{name: string, email: string, phone: ?string, company: ?string} $data */
            $data = $form->getData();
            $password = $form->get('plainPassword')->getData();

            try {
                ($registerSender)(
                    $data['email'],
                    \is_string($password) ? $password : '',
                    $data['name'],
                    self::nullable($data['phone'] ?? null),
                    self::nullable($data['company'] ?? null),
                );

                $this->addFlash('success', 'auth.register.flash_created');

                return $this->redirectToRoute('app_login');
            } catch (EmailAlreadyRegistered) {
                // Текст исключения содержит email — на форме показываем общий.
                $form->get('email')->addError(new FormError($translator->trans('error.email.already_registered')));
            }
        }

        return $this->render('security/register.html.twig', ['form' => $form]);
    }

    private static function nullable(?string $value): ?string
    {
        $trimmed = null === $value ? '' : trim($value);

        return '' === $trimmed ? null : $trimmed;
    }
}
