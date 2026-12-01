<?php

declare(strict_types=1);

namespace App\Application\Notifications\Port;

use App\Application\Notifications\ReadModel\NotificationJournalEntry;
use App\Application\Notifications\ReadModel\NotificationJournalPage;
use App\Application\Notifications\ReadModel\NotificationJournalQuery;
use App\Application\Notifications\ReadModel\NotificationServiceStatus;
use App\Domain\Notifications\Exception\NotificationServiceRejected;
use App\Domain\Notifications\Exception\NotificationServiceUnavailable;

/**
 * Журнал уведомлений сервиса (US-15, пункт 37 плана).
 *
 * Приложение не хранит и не кэширует журнал: источник истины — сервис
 * оповещений. Порт отдаёт страницу журнала, повтор строки и состояние
 * сервиса, а коды отказа сервиса пробрасывает как есть.
 */
interface NotificationJournal
{
    /**
     * @throws NotificationServiceUnavailable
     * @throws NotificationServiceRejected
     */
    public function page(NotificationJournalQuery $query): NotificationJournalPage;

    /**
     * Ставит строку в повтор.
     *
     * @throws NotificationServiceUnavailable
     * @throws NotificationServiceRejected    код сервиса, например `NOTIFICATION_ALREADY_SENT`
     */
    public function retry(string $id): NotificationJournalEntry;

    /**
     * Состояние сервиса: недоступность — это значение, а не исключение.
     */
    public function status(): NotificationServiceStatus;
}
