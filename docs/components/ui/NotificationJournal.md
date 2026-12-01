# Журнал уведомлений — экран администратора сервиса оповещений

Каноническая карточка компонента — `.github/components/ui/NotificationJournal.md`.
Здесь остаётся короткая выжимка, чтобы не было двух противоречащих описаний.

- Маршруты: `GET /admin/notifications` (`app_admin_notifications`),
  `POST /admin/notifications/{id}/retry` (`app_admin_notifications_retry`, CSRF-токен
  `notifications-retry`).
- Доступ: право `Permission::REPORT_VIEW`.
- Код: `src/Presentation/Controller/Web/AdminNotificationJournalController.php`,
  шаблон `templates/admin/notifications.html.twig`.
- Данные: порт `App\Application\Notifications\Port\NotificationJournal` →
  `NotificationJournalProxy` поверх `NotifierApiClient`; своей копии журнала нет.
- Недоступность сервиса: страница отвечает 200 с предупреждением и без действий, повтор
  из JSON-запроса получает `503 application/problem+json` с `NOTIFICATION_SERVICE_UNAVAILABLE`.
- Связанный документ: [docs/notifications.md](../../notifications.md) (журнал, контракты
  событий, настройки и поведение при недоступности).
