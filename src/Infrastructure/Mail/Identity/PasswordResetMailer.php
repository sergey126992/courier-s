<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Identity;

use App\Application\Identity\Port\PasswordResetSender;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Письмо со ссылкой восстановления пароля.
 *
 * Ссылка ведёт на страницу смены пароля и защищена подписью и сроком.
 * Второй рубеж — одноразовый токен в базе.
 */
final readonly class PasswordResetMailer implements PasswordResetSender
{
    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $uriSigner,
        private TranslatorInterface $translator,
        private string $fromAddress,
        private int $linkTtlSeconds,
    ) {
    }

    public function send(string $userId, string $email, string $name, string $token): void
    {
        $url = $this->urlGenerator->generate(
            'app_password_reset',
            ['token' => $token],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $expiresAt = (new \DateTimeImmutable())->add(new \DateInterval(\sprintf('PT%dS', $this->linkTtlSeconds)));
        $signedUrl = $this->uriSigner->sign($url, $expiresAt);

        $message = (new TemplatedEmail())
            ->from($this->fromAddress)
            ->to($email)
            ->subject($this->translator->trans('email.password_reset.subject'))
            ->htmlTemplate('mail/password_reset.html.twig')
            ->context(['name' => $name, 'url' => $signedUrl]);

        $this->mailer->send($message);
    }
}
