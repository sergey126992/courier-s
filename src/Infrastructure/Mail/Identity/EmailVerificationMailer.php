<?php

declare(strict_types=1);

namespace App\Infrastructure\Mail\Identity;

use App\Application\Identity\Port\EmailVerificationSender;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\HttpFoundation\UriSigner;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

/**
 * Письмо с подписанной ссылкой подтверждения email.
 *
 * Ссылка ведёт на маршрут приложения, чтобы страницу подтверждения можно было
 * оформить в интерфейсе. Срок жизни ссылки — сутки; подпись проверяет UriSigner.
 */
final readonly class EmailVerificationMailer implements EmailVerificationSender
{
    private const string LINK_TTL = 'PT24H';

    public function __construct(
        private MailerInterface $mailer,
        private UrlGeneratorInterface $urlGenerator,
        private UriSigner $uriSigner,
        private TranslatorInterface $translator,
        private string $fromAddress,
    ) {
    }

    public function send(string $userId, string $email, string $name): void
    {
        $url = $this->urlGenerator->generate(
            'api_auth_email_verify',
            ['id' => $userId, 'hash' => self::hashFor($email)],
            UrlGeneratorInterface::ABSOLUTE_URL,
        );

        $signedUrl = $this->uriSigner->sign($url, new \DateInterval(self::LINK_TTL));

        $message = (new TemplatedEmail())
            ->from($this->fromAddress)
            ->to($email)
            ->subject($this->translator->trans('email.verification.subject'))
            ->htmlTemplate('mail/email_verification.html.twig')
            ->context(['name' => $name, 'url' => $signedUrl]);

        $this->mailer->send($message);
    }

    /**
     * Хеш email в ссылке: не даёт подменить идентификатор пользователя.
     */
    public static function hashFor(string $email): string
    {
        return substr(hash('sha256', mb_strtolower(trim($email))), 0, 40);
    }
}
