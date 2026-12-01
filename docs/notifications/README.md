# Уведомления — указатель

Каноническое описание интеграции с сервисом оповещений перенесено в
[`docs/notifications.md`](../notifications.md). Чтобы не было двух источников,
здесь остаётся только навигация:

- [notifications.md](../notifications.md) — топология RabbitMQ и имена из
  конфигурации, общие JSON Schema без копий, путь события и обратные события,
  проекция `notification_deliveries`, настройки пользователя и коды
  `PREFERENCE_*`/`TELEGRAM_*`, админ-журнал, поведение при недоступности, тесты.
- [adr/ADR-0008-Сервис-оповещений-courier-notifier.md](../adr/ADR-0008-Сервис-оповещений-courier-notifier.md)
  — почему сервис используется как есть.
- [adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md](../adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md)
  — числовые `notifier_id` в контрактах `v1`.
- [components/ui/NotificationJournal.md](../components/ui/NotificationJournal.md)
  — экран администратора (каноническая карточка компонента —
  `.github/components/ui/NotificationJournal.md`).
- [async.md](../async.md) — журнал, публикатор и повторы.
