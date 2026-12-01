<?php

declare(strict_types=1);

namespace App\Infrastructure\Notifications;

use App\Application\Notifications\Port\NotificationJournal;
use App\Application\Notifications\ReadModel\NotificationJournalEntry;
use App\Application\Notifications\ReadModel\NotificationJournalPage;
use App\Application\Notifications\ReadModel\NotificationJournalQuery;
use App\Application\Notifications\ReadModel\NotificationServiceStatus;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;

/**
 * Журнал уведомлений через служебный API сервиса оповещений (US-15).
 *
 * Своей копии журнала монолит не держит: страница читает сервис, повтор
 * выполняет сервис, а состояние берётся из его `/health`. Имя ресурса, адрес,
 * токен, таймаут и повторы живут в конфигурации `courier.notifications.*`, в
 * коде литералов нет. Ответ 4xx с problem+json превращается в отказ с кодом
 * сервиса и передаётся дальше без подмены (FR-NTF-453).
 */
final readonly class NotificationJournalProxy implements NotificationJournal
{
    private const string PATH = '/api/v1/notifications';

    private const string HEALTH_PATH = '/health';

    public function __construct(
        private NotifierApiClient $api,
    ) {
    }

    public function page(NotificationJournalQuery $query): NotificationJournalPage
    {
        $body = $this->api->request('GET', self::PATH, $this->parameters($query));
        $items = $body['data'] ?? null;

        if (!\is_array($items)) {
            throw NotificationServiceUnavailable::invalidResponse();
        }

        $entries = [];

        foreach ($items as $item) {
            if (\is_array($item)) {
                $entries[] = $this->entry($item);
            }
        }

        $cursor = $body['next_cursor'] ?? null;

        return new NotificationJournalPage(
            $entries,
            \is_string($cursor) && '' !== $cursor ? $cursor : null,
        );
    }

    public function retry(string $id): NotificationJournalEntry
    {
        return $this->entry($this->api->request(
            'POST',
            self::PATH.'/'.\rawurlencode($id).'/retry',
        ));
    }

    public function status(): NotificationServiceStatus
    {
        try {
            $body = $this->api->request('GET', self::HEALTH_PATH);
        } catch (NotificationServiceUnavailable $exception) {
            return NotificationServiceStatus::unavailable($exception->errorCode());
        } catch (NotificationServiceRejected $exception) {
            // Сервис ответил отказом на проверку здоровья: считаем его
            // недоступным, но код причины сохраняем для журнала.
            return NotificationServiceStatus::unavailable($exception->errorCode());
        }

        $status = $body['status'] ?? null;

        if (!\is_string($status) || '' === $status) {
            return NotificationServiceStatus::unavailable();
        }

        $available = NotificationServiceStatus::OK === $status;

        return new NotificationServiceStatus($available, $status);
    }

    /**
     * @return array<string, scalar>
     */
    private function parameters(NotificationJournalQuery $query): array
    {
        $parameters = ['limit' => $query->limit];

        if (null !== $query->status) {
            $parameters['status'] = $query->status;
        }

        if (null !== $query->channel) {
            $parameters['channel'] = $query->channel;
        }

        if (null !== $query->cursor) {
            $parameters['cursor'] = $query->cursor;
        }

        return $parameters;
    }

    /**
     * @param array<string, mixed> $item
     */
    private function entry(array $item): NotificationJournalEntry
    {
        $id = $item['id'] ?? null;

        if (\is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }

        if (!\is_int($id)) {
            throw NotificationServiceUnavailable::invalidResponse();
        }

        $errorCode = $item['error_code'] ?? null;

        return new NotificationJournalEntry(
            $id,
            (string) ($item['event_type'] ?? ''),
            (string) ($item['channel'] ?? ''),
            (int) ($item['recipient_id'] ?? 0),
            (string) ($item['recipient_role'] ?? ''),
            (string) ($item['status'] ?? ''),
            (int) ($item['attempts'] ?? 0),
            \is_string($errorCode) && '' !== $errorCode ? $errorCode : null,
            (string) ($item['created_at'] ?? ''),
        );
    }
}
