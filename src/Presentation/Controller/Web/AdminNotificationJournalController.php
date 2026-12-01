<?php

declare(strict_types=1);

namespace App\Presentation\Controller\Web;

use App\Application\Notifications\Port\NotificationJournal;
use App\Application\Notifications\ReadModel\NotificationJournalPage;
use App\Application\Notifications\ReadModel\NotificationJournalQuery;
use App\Application\Notifications\ReadModel\NotificationServiceStatus;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;
use App\Domain\Security\Permission;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\IsGranted;

/**
 * Прокси-страница администратора сервиса оповещений (US-15, пункт 37 плана).
 *
 * Журнал, повтор строки и состояние сервиса приходят только из сервиса
 * оповещений через порт `NotificationJournal`: своей копии журнала у монолита
 * нет. Недоступность сервиса не роняет страницу — она остаётся открытой с
 * понятным предупреждением, а действия скрываются. Отказ сервиса на повторе
 * показывается текстом по коду (`NOTIFICATION_ALREADY_SENT`, `NOT_FOUND`),
 * внутренние детали наружу не уходят.
 */
final class AdminNotificationJournalController extends AbstractController
{
    private const string CSRF_TOKEN_ID = 'notifications-retry';

    public function __construct(
        private readonly NotificationJournal $journal,
    ) {
    }

    #[Route('/admin/notifications', name: 'app_admin_notifications', methods: ['GET'])]
    #[IsGranted(Permission::REPORT_VIEW)]
    public function __invoke(Request $request): Response
    {
        $query = NotificationJournalQuery::fromStrings(
            $request->query->get('status'),
            $request->query->get('channel'),
            $request->query->get('cursor'),
        );

        $service = $this->journal->status();
        $page = new NotificationJournalPage([]);

        if ($service->available) {
            try {
                $page = $this->journal->page($query);
            } catch (NotificationServiceUnavailable) {
                // Проверка здоровья прошла, а журнал не отдан: страница
                // остаётся читаемой, действия скрываются.
                $service = NotificationServiceStatus::unavailable();
            }
        }

        return $this->render('admin/notifications.html.twig', [
            'service' => $service,
            'page' => $page,
            'status' => $query->status,
            'channel' => $query->channel,
            'statusOptions' => $this->statusOptions(),
            'channelOptions' => $this->channelOptions(),
        ]);
    }

    #[Route('/admin/notifications/{id}/retry', name: 'app_admin_notifications_retry', methods: ['POST'], requirements: ['id' => '\d+'])]
    #[IsGranted(Permission::REPORT_VIEW)]
    public function retry(string $id, Request $request): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            throw $this->createAccessDeniedException();
        }

        try {
            $this->journal->retry($id);
            $this->addFlash('success', 'notifications.journal.retry.sent');
        } catch (NotificationServiceRejected $exception) {
            [$tone, $key] = $this->rejection($exception->errorCode());
            $this->addFlash($tone, $key);
        } catch (NotificationServiceUnavailable $exception) {
            if ($this->prefersJson($request)) {
                // API-подобный вызов: `ProblemListener` отдаёт 503
                // `application/problem+json` с кодом и без внутреннего текста.
                throw $exception;
            }

            $this->addFlash('error', 'notifications.journal.retry.service_unavailable');
        }

        return $this->redirectToRoute('app_admin_notifications', $this->filters($request));
    }

    /**
     * @return array<string, string>
     */
    private function statusOptions(): array
    {
        $options = ['' => 'notifications.journal.filter.all_statuses'];

        foreach (NotificationJournalQuery::STATUSES as $status) {
            $options[$status] = 'notifications.journal.status.'.$status;
        }

        return $options;
    }

    /**
     * @return array<string, string>
     */
    private function channelOptions(): array
    {
        $options = ['' => 'notifications.journal.filter.all_channels'];

        foreach (NotificationJournalQuery::CHANNELS as $channel) {
            $options[$channel] = 'notifications.preferences.channel.'.$channel;
        }

        return $options;
    }

    /**
     * @return array{0: string, 1: string} тон сообщения и ключ перевода
     */
    private function rejection(string $code): array
    {
        return match ($code) {
            // Строка уже отправлена: это не ошибка администратора, а ответ сервиса.
            'NOTIFICATION_ALREADY_SENT' => ['warning', 'notifications.journal.retry.already_sent'],
            'NOT_FOUND' => ['error', 'notifications.journal.retry.not_found'],
            default => ['error', 'notifications.journal.retry.rejected'],
        };
    }

    /**
     * Фильтры возвращаются на страницу после повтора: пользователь остаётся
     * в том же срезе журнала.
     *
     * @return array<string, string>
     */
    private function filters(Request $request): array
    {
        $parameters = [];

        foreach (['status', 'channel', 'cursor'] as $name) {
            $value = $request->request->getString($name);

            if ('' !== $value) {
                $parameters[$name] = $value;
            }
        }

        return $parameters;
    }

    private function prefersJson(Request $request): bool
    {
        return str_contains(mb_strtolower($request->headers->get('Accept', '')), 'json');
    }
}
