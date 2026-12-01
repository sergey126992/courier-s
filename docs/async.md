# Асинхронность: Messenger, Outbox, Inbox, расписание

Как в `courier-s` устроена фоновая работа: какие транспорты и сообщения есть,
какие middleware включены, как событие попадает в журнал и во внешнюю шину, что
происходит при сбоях и как это видно снаружи.

- Решение «Messenger внутри, EventBus наружу» — [adr/ADR-0006-Messenger-и-EventBus.md](adr/ADR-0006-Messenger-и-EventBus.md).
- Интеграция с сервисом оповещений — [notifications.md](notifications.md),
  [adr/ADR-0008-Сервис-оповещений-courier-notifier.md](adr/ADR-0008-Сервис-оповещений-courier-notifier.md).
- Конфигурация порогов — `config/packages/courier.yaml`, секция `courier.outbox`/`courier.inbox`.

## 1. Транспорты и шина

`config/packages/messenger.yaml`:

| Транспорт | DSN | Назначение |
|---|---|---|
| `async` | `MESSENGER_TRANSPORT_DSN` (`redis://redis:6379/messages`) | фоновая работа: публикация журнала, отчёты, исходы уведомлений, почта, смена контакта, очистка |
| `failed` | `MESSENGER_FAILED_TRANSPORT_DSN` (`redis://redis:6379/failed`) | сообщения, обработка которых не удалась: разбор командами `messenger:failed:*` |
| `scheduler_courier` | `schedule://courier` | расписание `#[AsSchedule('courier')]` |

В тестах (`.env.test`) транспорты синхронные и локальные:
`MESSENGER_TRANSPORT_DSN=sync://`, `MESSENGER_FAILED_TRANSPORT_DSN=in-memory://`,
`LOCK_DSN=flock` — внешние сетевые ожидания в прогоне не участвуют.

Middleware шины (`messenger.bus.default`) включены в таком порядке:

1. `src/Infrastructure/Messaging/Middleware/DoctrineTransactionMiddleware.php` —
   обработчик выполняется в транзакции, падение откатывает всё.
2. `.../IdempotencyMiddleware.php` — для сообщений, пришедших из очереди, проверяет
   `inbox_messages` по `messageId`; повтор до обработчика не доходит.
3. `.../CorrelationIdMiddleware.php` — переносит `correlation_id` в контекст логов.

## 2. Сообщения и обработчики

| Сообщение (`src/Application/Messaging/Message`) | Обработчик (`src/Infrastructure/Messaging/Handler`) | Что делает |
|---|---|---|
| `PublishOutboxMessages` | `PublishOutboxMessagesHandler` | вызывает публикатор журнала; сбой БД повторяется через `RecoverableMessageHandlingException` |
| `ProcessNotificationOutcome` | `ProcessNotificationOutcomeHandler` | записывает исход доставки в `notification_deliveries`, отмечает `inbox_messages` |
| `BuildOrderReport` | `BuildOrderReportHandler` | строит отчёт для `mode=async` |
| `SendUserContactChanged` | `SendUserContactChangedHandler` | публикует событие смены контакта |
| `PurgeExpiredKeys` | `PurgeExpiredKeysHandler` | чистит истёкшие ключи идемпотентности и отметки Inbox |
| `Symfony\Component\Mailer\Messenger\SendEmailMessage` | штатный обработчик Mailer | отправка писем через Mailpit |

Маршрутизация всех перечисленных — в `routing:` того же `messenger.yaml`.

## 3. Outbox: запись, публикация, повторы

- Доменное событие пишется в `outbox_messages` **в той же транзакции**, что и
  бизнес-изменение (`src/Infrastructure/Outbox/OutboxDomainEventDispatcher.php`):
  откат транзакции убирает и событие.
- Публикатор (`src/Infrastructure/Notifications/OutboxPublisher.php`) берёт пачку
  одной транзакцией с `SELECT … FOR UPDATE SKIP LOCKED`
  (`src/Infrastructure/Outbox/DoctrineOutboxStore.php`), поэтому второй процесс
  берёт другие строки. Дополнительно стоит блокировка Redis
  (`LockFactory`, ключ `courier.outbox.publish`) — второй воркер просто не входит.
- Перед отправкой конверт проверяется по JSON Schema; результат:
  - успех — `published_at` заполняется;
  - нарушение схемы — `EVENT_CONTRACT_INVALID`, неизвестный тип/версия —
    `EVENT_CONTRACT_UNKNOWN`;
  - сбой отправки — `EVENT_PUBLISH_FAILED`.
  Во всех ошибочных случаях строка остаётся в журнале, `attempts` растёт,
  `available_at` сдвигается на `min(max_attempts, attempts + 1) × retry_backoff_seconds`.
- Параметры (`courier.outbox`): `batch_size: 100`, `max_attempts: 10`,
  `retry_backoff_seconds: 30`, `lag_degraded_seconds: 60`, `lag_fail_seconds: 300`.
- Список отклонённых строк — `php bin/console outbox:failed`
  (`src/Infrastructure/Console/OutboxFailedCommand.php`): тип события, код ошибки,
  число попыток и время следующей попытки.

## 4. Inbox и идемпотентность потребителя

- Таблица `inbox_messages` (TTL `courier.inbox.ttl` — 604800 секунд) отмечает
  обработанные входящие сообщения по `messageId`.
- Идемпотентность включается только для `ProcessNotificationOutcome`: повторная
  доставка того же исхода не создаёт второго эффекта
  (`IdempotencyMiddleware` + `RecordNotificationOutcome`).
- Проекция `notification_deliveries` дополнительно защищена первичным ключом
  `message_id` — идемпотентность на уровне данных, а не только кода.

## 5. Расписание

`src/Infrastructure/Messaging/CourierSchedule.php`:

| Задача | Интервал |
|---|---|
| `PublishOutboxMessages` | каждые 5 секунд — короткий интервал, чтобы лаг был виден в `/health` |
| `PurgeExpiredKeys` | раз в час |

Расписание `stateful` (состояние в кэше) и `processOnlyLastMissedRun(true)`:
после простоя отрабатывает последний пропущенный запуск, а не вся очередь
запусков. Исполняет контейнер `scheduler` (`messenger:consume scheduler_courier`).

## 6. Воркеры и эксплуатация

| Команда | Что делает |
|---|---|
| `make consume` | интерактивный `messenger:consume async` в контейнере `app` (`--time-limit=3600 --memory-limit=256M -vv`) |
| контейнер `worker` | тот же потребитель в фоне |
| контейнер `scheduler` | потребитель расписания |
| `php bin/console notifier:consume-outcomes [--limit=N]` | читает обратные события сервиса оповещений |
| `php bin/console messenger:failed:show` (и `:retry`, `:remove`) | разбор транспорта `failed` |
| `php bin/console outbox:failed` | строки журнала, отклонённые контрактом или отправкой |

Память воркера ограничена (`--memory-limit=256M`), поэтому сценарии не должны
держать большие графы сущностей: чтение списков и отчётов идёт read-моделями.

## 7. Наблюдаемость

- `GET /health` включает проверку `outbox`
  (`src/Infrastructure/Health/Probe/OutboxHealthProbe.php`): `lag=<сек> pending=<n> failed=<n>`.
  Статус: `ok` ниже 60 секунд лага, `degraded` от 60, `fail` от 300.
- Если таблицы журнала ещё нет, проверка отдаёт `no_data`, а не падение.
- `request_id`/`correlation_id` попадают в логи (`RequestIdListener`,
  `RequestIdLogger`, `CorrelationIdMiddleware`), поэтому событие журнала можно
  связать с HTTP-запросом.
- Порядок проверок состояния сервиса и пороги описаны в README и
  [architecture.md](architecture.md) (раздел об ошибках и health).

## 8. Чем подтверждено

| Проверка | Тест |
|---|---|
| Очередь, маршрутизация, middleware | `tests/Functional/Messaging/MessageQueueTest.php` |
| Журнал и `SKIP LOCKED` | `tests/Integration/Outbox/OutboxJournalTest.php` |
| Повторы и отказы публикации | `tests/Integration/Outbox/OutboxPublishFailureTest.php` |
| Очистка и health-порог | `tests/Integration/Outbox/PurgeAndHealthTest.php` |
| Отчёт в очереди | `tests/Integration/Reporting/ReportQueueTest.php` |
| Расписание | `tests/Unit/Messaging/CourierScheduleTest.php` |
| Идемпотентность входящих | `tests/Integration/Notifications/NotificationDeliveryProjectionTest.php` |
