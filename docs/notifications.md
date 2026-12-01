# Уведомления: `courier-s` и сервис `courier-notifier`

Каноническое описание интеграции: топология брокера, общие контракты событий,
обратные события и проекция доставки, настройки пользователя, админ-журнал и
поведение при недоступности сервиса. Требования — в общих ТЗ/ЧТЗ; здесь только
реализация.

- Решение о сервисе — [adr/ADR-0008-Сервис-оповещений-courier-notifier.md](adr/ADR-0008-Сервис-оповещений-courier-notifier.md).
- Числовые идентификаторы в контрактах — [adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md](adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md).
- Журнал, Outbox и повторы — [async.md](async.md).
- Экран администратора — [components/ui/NotificationJournal.md](components/ui/NotificationJournal.md)
  (каноническая карточка компонента — `.github/components/ui/NotificationJournal.md`).

Короткий указатель прежнего файла — [notifications/README.md](notifications/README.md).

## 1. Разделение ответственности

`courier-s` — источник событий: пишет их в журнал в транзакции бизнес-изменения
и публикует в RabbitMQ. Сервис `courier-notifier` (внешний проект, Go +
RabbitMQ) проверяет конверт, доставляет по каналам и возвращает исходы.
`courier-s` не отправляет письма и push сам и не держит копии журнала сервиса:
журнал читается и повторяется через служебный API, а локально хранится только
проекция исходов доставки (`notification_deliveries`).

## 2. Топология RabbitMQ

Имена задаются конфигурацией `courier.notifications` (`config/packages/courier.yaml`)
и окружением; значения стенда — в `.env`, префикс `courier_s.` отделяет потоки
`courier-s` от Laravel-версии.

| Ключ | Env | Значение стенда |
|---|---|---|
| `amqp_url` | `AMQP_URL` | `amqp://notifier:notifier@rabbitmq:5672/` |
| `exchange` | `NOTIFICATIONS_EXCHANGE` | `courier_s.events` |
| `dlx_exchange` | `NOTIFICATIONS_DLX_EXCHANGE` | `courier_s.events.dlx` |
| `dlq_queue` | `NOTIFICATIONS_DLQ_QUEUE` | `courier_s.notifications.dlq` |
| `streams.orders` | `NOTIFICATIONS_ORDERS_STREAM` | `courier_s.events.orders` |
| `streams.contacts` | `NOTIFICATIONS_CONTACTS_STREAM` | `courier_s.events.contacts` |
| `streams.notifications` | `NOTIFICATIONS_NOTIFICATIONS_STREAM` | `courier_s.events.notifications` |
| `routing` | `NOTIFICATIONS_ROUTING` | `order=orders,courier=orders,user=contacts,notification=notifications` |
| `outcomes.exchange` | `NOTIFICATIONS_OUTCOMES_EXCHANGE` | `courier_s.events` |
| `outcomes.queue` | `NOTIFICATIONS_OUTCOMES_QUEUE` | `courier_s.events.notifications.courier_s` |
| `outcomes.binding` | `NOTIFICATIONS_OUTCOMES_BINDING` | `notifications.#` |

Публикация ленива: соединение открывается при первом событии
(`src/Infrastructure/Notifications/Amqp/AmqpConnectionFactory.php`), поэтому
остановленный брокер не мешает запуску приложения. Параметры соединения:
`NOTIFICATIONS_PUBLISH_TIMEOUT`, `NOTIFICATIONS_RECONNECT_ATTEMPTS`,
`NOTIFICATIONS_RECONNECT_DELAY_MS`; prefetch потребителя исходов —
`outcomes.prefetch`.

Профиль compose `notifications-s` поднимает `rabbitmq` (UI `http://127.0.0.1:15673`),
`notifier-db`, `notifier-api` (`http://127.0.0.1:8092`), `notifier-worker`,
`notifier-scheduler`, `notifier-migrate` и наш `notifications-consumer`.

## 3. Контракты событий

Схемы — JSON Schema draft 2020-12 в общем каталоге
`../courier/contracts/notifications/*.json`, смонтированном в контейнеры только
для чтения (`compose.yaml`). Копий в `courier-s` нет; их отсутствие проверяет
`tests/Contract/NotificationsContractsTest.php`. Путь задаёт
`courier.notifications.contracts_path` (env `NOTIFICATIONS_CONTRACTS_PATH`,
по умолчанию `/app/contracts/notifications`).

| Событие | Схема v1 | Числовые поля payload |
|---|---|---|
| `order.created` | `order-created.v1.json` | `order_id`, `sender_id` |
| `order.assigned` | `order-assigned.v1.json` | `order_id`, `sender_id`, `courier_id`, `assignment_id` |
| `order.picked_up` | `order-picked-up.v1.json` | `order_id`, `sender_id`, `courier_id`, `assignment_id` |
| `order.delivered` | `order-delivered.v1.json` | `order_id`, `sender_id`, `courier_id`, `assignment_id` |
| `order.failed` | `order-failed.v1.json` | `order_id`, `sender_id`, `courier_id`, `assignment_id` |
| `user.contact_changed` | `user-contact-changed.v1.json` | `user_id` |

Почему версия одна и идентификаторы числовые: сервис разбирает payload в
структуры с `int64`, поэтому UUID в контракт не попадают. `courier-s` выдаёт
каждой строке псевдоидентификатор `notifier_id` через последовательность
(`user_notifier_seq`, `order_notifier_seq`, `assignment_notifier_seq`),
переводит его `src/Infrastructure/Notifications/NotifierIdResolver.php`, а
конверт собирает `EventPayloadFactory` (`event_id` — UUID сообщения журнала,
`occurred_at` — ISO-8601, `locale` — из конфигурации).
`src/Infrastructure/Outbox/MappedEventNameResolver.php` объявляет `version = 1`.

Проверка до отправки — `src/Infrastructure/Notifications/Schema/EventSchemaValidator.php`
(порт `ContractChecker`, `opis/json-schema`, кэш схем в памяти): конверт целиком,
включая `format` (`uuid`, `email`, `date-time`). Результаты:

| Ситуация | Код в журнале |
|---|---|
| неизвестный тип или версия | `EVENT_CONTRACT_UNKNOWN` |
| нарушение схемы | `EVENT_CONTRACT_INVALID` |
| сбой отправки в брокер | `EVENT_PUBLISH_FAILED` |
| нет `notifier_id` | `NotifierIdentityMissing` → `EVENT_PUBLISH_FAILED` |

Значения полей в ошибку и лог не попадают; строка остаётся в `outbox_messages`
и повторяется, событие не теряется.

## 4. Путь события и обратные события

1. Доменное событие → `outbox_messages` в транзакции сценария
   (`OutboxDomainEventDispatcher`).
2. Планировщик каждые 5 секунд ставит `PublishOutboxMessages`; публикатор берёт
   пачку `SKIP LOCKED`, проверяет схему и вызывает порт `EventBus`.
3. `ConfigurableEventBus` выбирает шину по `courier.notifications.enabled`:
   включено — `AmqpEventBus` (php-amqplib), выключено — `FakeEventBus`
   (конверты в памяти, без сети; так работают тесты и dev без профиля).
4. Сервис доставляет и возвращает `notification.sent` / `notification.failed`
   в свой обмен; `notifications-consumer` (`notifier:consume-outcomes`) читает
   durable-очередь и передаёт сообщение в `ProcessNotificationOutcome`.
5. `RecordNotificationOutcome` проверяет `inbox_messages` по `message_id`,
   отмечает обработку и пишет строку в проекцию `notification_deliveries`:
   `message_id` (PK), `notification_id`, `order_id` (UUID заказа или NULL),
   `recipient_id`, `channel`, `status` (`sent`/`failed`), `attempt`,
   `error_code`, `occurred_at`, `created_at`.

## 5. Настройки пользователя

- Экран и LiveComponent — `src/Presentation/Twig/Component/NotificationPreferences.php`,
  шаблон `templates/components/notification_preferences.html.twig`.
- Данные идут только через порты: `PreferencesProxy` (порт `Preferences`),
  `ChannelBindingsProxy` (привязки каналов), `NotifierApiClient` (служебный API,
  таймаут и повторы из `courier.notifications.api.*`).
- Доменные объекты настроек — `src/Application/Notifications` (`Preference`,
  `QuietHours`, `PreferencesSnapshot`, `PreferenceChange`, `ChannelBinding`,
  `TelegramBindingLink`).
- Коды отказа сервиса приходят как есть и показываются текстом:
  `PREFERENCE_INVALID_CHANNEL`, `PREFERENCE_INVALID_EVENT_TYPE`,
  `PREFERENCE_EVENT_TYPE_NOT_ALLOWED`, `PREFERENCE_INVALID_LOCALE`,
  `PREFERENCE_INVALID_QUIET_HOURS`, `PREFERENCE_CRITICAL_CHANNEL_REQUIRED`,
  `TELEGRAM_CHANNEL_DISABLED`, `TELEGRAM_BINDING_ABSENT`,
  `TELEGRAM_LINK_TOKEN_INVALID`, `TELEGRAM_LINK_TOKEN_EXPIRED`.
- Если сервис не знает получателя (например, демо-учётки, созданные фабриками без
  доменных событий) или ни один выбранный канал недоступен, он фиксирует отказ
  `NOTIFICATION_CHANNEL_UNAVAILABLE` и публикует обратное событие
  `notification.failed`.

## 6. Админ-журнал

- `GET /admin/notifications` (`app_admin_notifications`) и
  `POST /admin/notifications/{id}/retry` (`app_admin_notifications_retry`,
  CSRF-токен `notifications-retry`), право `Permission::REPORT_VIEW`.
- Своей копии журнала нет: чтение, повтор и состояние `/health` идут через порт
  `NotificationJournal` → `NotificationJournalProxy` поверх `NotifierApiClient`.
- Фильтры статусов: `created`, `queued`, `sent`, `error`, `failed`; каналы —
  `email`, `push`, `telegram`; пагинация — курсор (`NotificationJournalQuery`).
- Коды сервиса: `NOTIFICATION_ALREADY_SENT`, `NOT_FOUND`, `INVALID_CURSOR`
  передаются как есть и показываются по коду.
- Состояние сервиса — `NotificationServiceStatus` (`ok`, `degraded`, `unavailable`).

## 7. Поведение при недоступности

| Ситуация | Что видит пользователь | Что происходит с данными |
|---|---|---|
| уведомления выключены (`NOTIFICATIONS_ENABLED=false`) | экран настроек сообщает, что сервис выключен | события публикует `FakeEventBus`, журнал не растёт |
| сервис недоступен, страница журнала | страница отвечает 200 с предупреждением и без действий | своей копии нет, данные не теряются |
| сервис недоступен, повтор из API | 503 `application/problem+json` с `NOTIFICATION_SERVICE_UNAVAILABLE` | строка журнала не меняется |
| брокер остановлен | заказы работают, `/health` показывает растущий лаг `outbox` | строки копятся в `outbox_messages`, публикуются после старта без дублей |

Отказ в правах на экран даёт 403 `ACCESS_DENIED` (общий формат ошибок,
[api.md](api.md)).

## 8. Как проверить

```bash
make notifications-up       # профиль: RabbitMQ, база сервиса, API, воркеры, потребитель исходов
make notifications-health   # ps профиля + /health сервиса на 8092
docker compose exec -T app php bin/phpunit --testsuite=Contract
docker compose exec app php bin/console notifier:consume-outcomes --limit=10
docker compose exec app php bin/console outbox:failed
```

| Проверка | Тест |
|---|---|
| Схемы и отсутствие копий | `tests/Contract/NotificationsContractsTest.php` |
| Конверт и публикация по контракту | `tests/Contract/EventContractTest.php`, `EventContractWiringTest.php` |
| Публикация из журнала | `tests/Contract/OutboxContractPublishingTest.php` |
| Псевдоидентификаторы | `tests/Integration/Notifications/NotifierIdResolverTest.php` |
| Проекция доставки | `tests/Integration/Notifications/NotificationDeliveryProjectionTest.php` |
| Смена контакта при регистрации | `tests/Integration/Notifications/ContactChangedOnRegistrationTest.php` |
| Настройки и прокси | `tests/Unit/Notifications/*ProxyTest.php` |

## 9. Границы

- Сервис оповещений не переписывается и не входит в этот репозиторий: его код,
  миграции и каналы (email, push, Telegram) — внешняя система.
- `courier-s` не хранит адреса доставки, токены устройств и тексты сообщений.
- Метрики и DLQ сервиса — его собственные артефакты; со стороны `courier-s`
  видны только через служебный API и `/health`.
