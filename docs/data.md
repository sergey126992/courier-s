# Данные и PostgreSQL

Как устроено хранение в `courier-s`: таблицы, правила PostgreSQL, которые нельзя
выразить маппингом, деньги, транзакции и проверки схемы. Требования — в общих
ТЗ/ЧТЗ; здесь только фактическая реализация и ссылки на код.

- Решение о сущностях хранения — [adr/ADR-0002-Сущности-хранения-и-маппер.md](adr/ADR-0002-Сущности-хранения-и-маппер.md).
- Числовые псевдоидентификаторы контрактов — [adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md](adr/ADR-0012-Числовые-идентификаторы-и-notifier-id.md).
- Слои и транзакции — [architecture.md](architecture.md); отчётные планы —
  [performance/Отчёт по заказам — планы до и после.md](<performance/Отчёт по заказам — планы до и после.md>).

## 1. Базы и окружения

| Что | Значение |
|---|---|
| СУБД | PostgreSQL 18 (`postgres:18-alpine`) |
| Рабочая база | `courier_s`, порт хоста `5433` |
| Тестовая база | `courier_s_test` в том же кластере (`.env.test` → `DATABASE_URL`) |
| Схема | ведётся только миграциями `migrations/` |
| Сравнение схемы | `make schema` (`doctrine:schema:validate`) в CI и в `make check` |

`doctrine.dbal.schema_filter` (`config/packages/doctrine.yaml`) исключает из
сравнения объекты, которые ведёт не ORM: `order_number_seq`, последовательности
`*_notifier_seq`, `idempotency_keys`, `outbox_messages`, `inbox_messages`,
`notification_deliveries`. Иначе валидатор предлагал бы их удалить.

## 2. Таблицы

| Домен | Таблицы |
|---|---|
| Пользователи | `users`, `sender_profiles`, `courier_profiles`, `password_reset_tokens` |
| География | `zones`, `service_areas` |
| Заказы | `orders`, `order_status_history`, `idempotency_keys` |
| Диспетчеризация | `courier_shifts`, `assignments`, `courier_last_positions` |
| Трекинг | `assignment_positions`, `tracking_points` |
| Надёжность | `outbox_messages`, `inbox_messages`, `notification_deliveries` |

Записи Doctrine — `src/Infrastructure/Persistence/Doctrine/Entity/{Identity,Geography,Order,Dispatch,Tracking}`.
У `orders` есть внутренний `version` для оптимистичной блокировки, у `users`,
`orders` и `assignments` — колонка `notifier_id BIGINT` с `DEFAULT nextval(...)`,
которая из PHP только читается.

## 3. Правила PostgreSQL, которые не выразить маппингом

| Правило | DDL | Зачем | Миграция |
|---|---|---|---|
| Одно активное назначение на курьера | `CREATE UNIQUE INDEX assignments_one_active_per_courier ON assignments (courier_id) WHERE status IN ('assigned', 'accepted', 'picked_up')` | частичный уникальный индекс вместо проверки «есть ли уже» | `Version20261123110000` |
| Смены не пересекаются | `ALTER TABLE courier_shifts ADD CONSTRAINT courier_shifts_no_overlap EXCLUDE USING gist (courier_id WITH =, tstzrange(started_at, ended_at, '[)') WITH &&)` | пересечение диапазонов времени проверяет база | `Version20261123110000`; расширение `btree_gist` нужно для `=` вместе с `&&` |
| Поиск зоны по полигону | `CREATE INDEX idx_zones_boundary_gin ON zones USING gin (boundary jsonb_path_ops)` | `jsonb`-полигон и фильтры по нему | `Version20261122114500` |
| Время как лента | `CREATE INDEX ... USING brin (occurred_at)` для `order_status_history`, `USING brin (recorded_at)` для `tracking_points` | дешёвый индекс на растущей по времени таблице | `Version20261122153000`, `Version20261123140000` |
| Покрывающие индексы очереди | `orders_queue_covering (status, created_at) INCLUDE (transport_type, price_amount)`, `orders_sender_keyset (sender_id, created_at DESC, id DESC)` | очередь диспетчера и keyset-кабинет без чтения таблицы | `Version20261123110000` |
| Индексы отчёта | `orders_requested_covering (requested_at) INCLUDE (transport_type, price_amount, price_currency, eta_minutes)`; `orders_cancelled_at_covering (cancelled_at) INCLUDE (price_currency) WHERE cancelled_at IS NOT NULL`; `order_status_history_delivered_covering (occurred_at) INCLUDE (order_id) WHERE to_status = 'delivered'`; `assignments_delivered_covering (order_id) INCLUDE (courier_id) WHERE status = 'delivered'` | две формы запроса отчёта без последовательного чтения | `Version20261123170000` |
| Номера заказов | `CREATE SEQUENCE order_number_seq`, номер пишется один раз | уникальность и предсказуемый порядок | `Version20261122153000` |
| Псевдоидентификаторы контрактов | `user_notifier_seq`, `order_notifier_seq`, `assignment_notifier_seq` + `DEFAULT nextval(...) NOT NULL` + уникальные индексы | числовые `int64`-идентификаторы для сервиса оповещений | `Version20261123200000` |
| Допустимые значения | `CHECK` на статусы заказа и назначения, транспорт, валюту `^[A-Z]{3}$`, нижний регистр email и кодов зон, неотрицательные суммы | значения не «плывут» даже при записи в обход приложения | миграции доменов |

Пересечение смен и частичный уникальный индекс дополнительно проверяются
`tests/Integration/Schema/PostgresRulesTest.php`; поведение отчётных индексов —
`tests/Performance/OrderReportPlanTest.php`.

## 4. Деньги, вес, координаты

- Деньги — целые минорные единицы (`price_amount BIGINT`, `price_currency VARCHAR(3)`),
  в домене — объект-значение `src/Domain/Pricing/Money.php`. Дробных чисел в
  денежных полях нет ни в базе, ни в JSON API; сумма наружу отдаётся как
  `{amount, currency}` (`src/Infrastructure/Serializer/Normalizer/MoneyNormalizer.php`).
- Разбивка цены — `price_breakdown JSONB` (строки `BreakdownLine`), при чтении
  восстанавливается в `PriceQuote`.
- Вес — граммы (`integer`), габариты — сантиметры, расстояние — `DECIMAL(8,3)` км,
  координаты — `DECIMAL(9,6)`, то есть не более шести знаков после запятой.
- Время — `TIMESTAMPTZ` в UTC; часовой пояс приложения — `courier.timezone`
  (`Europe/Moscow`), локали и тексты — `translations/`.

## 5. Запись, маппер, чтение

| Задача | Где | Как |
|---|---|---|
| Перевод домена в строку и обратно | `src/Infrastructure/Persistence/Doctrine/Mapper/Order/OrderMapper.php` | домен не знает про ORM; маппер собирает запись и восстанавливает доменный объект |
| Репозиторий записи | `.../Repository/Order/DoctrineOrderRepository.php` | `get`, `save` в единице работы, без `save()` на каждое поле |
| Чтение списков | `.../Repository/Order/DoctrineOrderListReader.php` | keyset-пагинация через `OrderCursor` |
| Чтение отчёта | `.../Repository/Reporting/{OrderReportSql,DoctrineOrderReportReader}.php` | два SQL-оператора, без графа сущностей |
| Идемпотентность | `.../Repository/Order/DoctrineIdempotencyStorage.php` | атомарный upsert по `(user_id, key)`, состояние `in_progress`/`completed` |
| Журналы Outbox/Inbox | `src/Infrastructure/Outbox/{DoctrineOutboxStore,InboxStore}.php` | DBAL, маппинга у журналов нет |
| Проекция уведомлений | `src/Infrastructure/Notifications/Persistence/DoctrineNotificationDeliveryRepository.php` | ключ идемпотентности — `message_id` |

Проверки маппинга: `tests/Integration/Order/OrderMappingTest.php` (домен → запись →
домен), `tests/Integration/Dispatch/ShiftAndAssignmentStorageTest.php`,
`tests/Integration/Tracking/TrackingStorageTest.php`.

## 6. Транзакции

- Граница — сценарий: `EntityManager::wrapInTransaction` в
  `src/Application/Order/{CreateOrder,CancelOrder}.php` и
  `src/Application/Dispatch/{AssignCourier,AdvanceAssignment,OpenShift,CloseShift,ReassignOrder}.php`.
- В одной транзакции: изменение агрегата, строка истории статусов, строка журнала
  `outbox_messages`. Откат убирает событие вместе с бизнес-изменением.
- Публикация журнала — своя транзакция на пачку (`Connection::transactional` в
  `src/Infrastructure/Notifications/OutboxPublisher.php`) с `FOR UPDATE SKIP LOCKED`.
- Долгие чтения (отчёт) транзакцию не открывают и состояние не меняют.

## 7. Миграции

| Файл | Что создаёт |
|---|---|
| `Version20261122045941` | `users`, `sender_profiles`, уникальность email, `CHECK` роли и регистра |
| `Version20261122063606` | `password_reset_tokens` |
| `Version20261122114500` | `zones` (GIN по `boundary`), `service_areas` |
| `Version20261122153000` | `orders`, `order_status_history` (BRIN), `order_number_seq` |
| `Version20261122163000` | `idempotency_keys` |
| `Version20261123100000` | `courier_profiles`, `courier_shifts`, `assignments`, `courier_last_positions` |
| `Version20261123110000` | частичный уникальный индекс назначения, `EXCLUDE` смен, покрывающие и keyset-индексы |
| `Version20261123120000` | удаление дублирующего индекса `courier_shifts(courier_id)` |
| `Version20261123140000` | `tracking_points` (append-only, BRIN), `assignment_positions` |
| `Version20261123150000` | `outbox_messages`, `inbox_messages` |
| `Version20261123170000` | индексы отчёта «до/после» |
| `Version20261123200000` | `notifier_id` и последовательности |
| `Version20261123210000` | `notification_deliveries` |

Порядок работы: `make migrate` (создать базу при необходимости), `make fresh`
(пересоздать и применить заново), `make schema` (сверить маппинг и схему).
`down()` у каждой миграции симметричен `up()`.

## 8. Где смотреть

| Вопрос | Файл |
|---|---|
| Маппинг и записи | `src/Infrastructure/Persistence/Doctrine/Entity`, `config/packages/doctrine.yaml` |
| Мапперы | `src/Infrastructure/Persistence/Doctrine/Mapper` |
| Репозитории и read-модели | `src/Infrastructure/Persistence/Doctrine/Repository` |
| Миграции | `migrations/` |
| Правила PostgreSQL в тестах | `tests/Integration/Schema/PostgresRulesTest.php` |
| Отчёт и планы | `docs/performance`, `tests/Performance/OrderReportPlanTest.php` |
