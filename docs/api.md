# API и спецификации

Документ описывает фактическую поверхность HTTP в `courier-s`: где читающие и
пишущие маршруты, как выгружаются и проверяются спецификации, как устроены
аутентификация, права, ошибки, идемпотентность и публичный трекинг.

- Граница «чтение/запись» и слои — [architecture.md](architecture.md), решение —
  [adr/ADR-0004-Граница-API.md](adr/ADR-0004-Граница-API.md).
- Идемпотентность и Outbox — [async.md](async.md).
- События для сервиса оповещений — [notifications.md](notifications.md).

## 1. Две поверхности

| Поверхность | Префикс | Реализация | Что там |
|---|---|---|---|
| Чтение | `/api` (API Platform) | `src/Infrastructure/ApiPlatform/Resource` + провайдеры в `.../State` | карточка заказа `/api/orders/{id}`, зоны `/api/zones`, правила транспорта `/api/transport-rules`, публичный трекинг `/api/tracking/{code}` |
| Запись и аутентификация | `/api/v1` (контроллеры) | `src/Infrastructure/Http/Controller/Api/V1` | регистрация и вход, профиль, расчёт, заказы, назначения, смены, трекинг, отчёты, журнал уведомлений через веб-экран |

Префикс API Platform задан `config/routes/api_platform.yaml` (`prefix: /api`),
маршруты `/api/v1` — атрибутами рядом с контроллерами
(`config/routes/api.yaml`). JSON-LD остаётся форматом описания коллекций,
клиенты интерфейса получают обычный JSON (`config/packages/api_platform.yaml`).

Документация открыта без входа (`config/packages/security.yaml`):

| Страница | Адрес |
|---|---|
| API Platform UI (чтение) | `http://127.0.0.1:8090/api/docs` |
| Nelmio UI (запись и аутентификация) | `http://127.0.0.1:8090/api/v1/docs` |
| JSON-спецификация записи | `http://127.0.0.1:8090/api/v1/docs.json` |

## 2. Спецификации в репозитории

| Файл | Источник | Содержимое |
|---|---|---|
| `docs/api/openapi.api-platform.json` | `api:openapi:export` | четыре читающих маршрута `/api/*` с полной моделью ресурсов |
| `docs/api/openapi.write.json` | `nelmio:apidoc:dump` | операции `/api/v1/*`: аутентификация, профиль, заказы, назначения, смены, трекинг, отчёты; Nelmio перечисляет и читающие маршруты API Platform как GET, потому что они тоже описаны в приложении |

Выгрузка и проверка — цели `Makefile`, одинаковые локально и в CI:

```bash
make docs          # перезаписать docs/api/openapi.*.json
make docs-check    # сгенерировать во временный файл и сравнить с зафиксированным
```

`docs-check` не меняет файлы: расхождение печатает `diff` и завершается с
ненулевым кодом. В CI (`courier-s/.github/workflows/ci.yml`) после генерации
выполняется `git diff --exit-code docs/api` — устаревшая спецификация ломает
пайплайн. Ручных копий схем нет: и чтение, и запись описываются из кода
(`docs/api` — только артефакты).

## 3. Аутентификация и права

- Веб: `form_login` с CSRF и ограничением попыток (`config/packages/security.yaml`),
  сессия, «запомнить меня».
- API: JWT (`lexik_jwt_authentication`), заголовок `Authorization: Bearer <token>`,
  firewall `api` без сессии. Приватные ключи генерируются `make keys` и в
  репозитории не хранятся.
- Публичные адреса: `/health`, `/login`, `/register`, `/api/docs`, `/api/v1/docs`,
  `/api/v1/auth/*` (регистрация, вход, восстановление, подтверждение),
  `/api/v1/tracking/*` и `/api/tracking/*` (право даёт подпись ссылки), `/tracking/*`.
  Всё остальное `/api` требует `ROLE_USER`.
- Отказ без токена приходит в формате RFC 7807 через
  `src/Infrastructure/Http/Problem/ProblemAuthenticationEntryPoint.php`,
  а не редиректом на форму входа.

Права — константы домена `src/Domain/Security/Permission.php`, решения — Voter'ы
`src/Infrastructure/Security/Voter`. Роли и их доменные права описаны в
`src/Domain/Identity/Role.php`; веб-переключение пользователя
(`?_switch_user=<email>`) включено только в `dev`.

## 4. Формат ошибок

Все ошибки — `application/problem+json` (RFC 7807) из единого слушателя
`src/Infrastructure/Http/Problem/ProblemListener.php`: поля `type`, `title`,
`status`, `detail`, `instance`, `code`, `request_id`, для 422 — `errors`
(список `field`/`message`). Тексты берутся из `translations/`, значения полей
и стектрейсы наружу не уходят.

| Статус | Коды |
|---|---|
| 401 | `UNAUTHORIZED`, `INVALID_CREDENTIALS` |
| 403 | `ACCESS_DENIED`, `EMAIL_NOT_VERIFIED`, `INVALID_SIGNATURE`, `FORBIDDEN` |
| 404 | `ROUTE_NOT_FOUND`, `USER_NOT_FOUND`, `ORDER_NOT_FOUND`, `ASSIGNMENT_NOT_FOUND`, `SHIFT_NOT_FOUND` |
| 405 | `METHOD_NOT_ALLOWED` |
| 409 | `CONCURRENT_MODIFICATION`, `ORDER_STATUS_TRANSITION_NOT_ALLOWED`, `COURIER_NOT_AVAILABLE`, `NO_COURIER_AVAILABLE`, `COURIER_SHIFT_ALREADY_OPEN`, `COURIER_SHIFT_OVERLAP`, `COURIER_SHIFT_NOT_OPEN`, `COURIER_INACTIVE`, `SHIFT_HAS_ACTIVE_ASSIGNMENT`, `ASSIGNMENT_NOT_ACTIVE`, `IDEMPOTENCY_KEY_IN_PROGRESS`, `REPORT_CURRENCY_MISMATCH` |
| 422 | `VALIDATION_FAILED`, `IDEMPOTENCY_KEY_CONFLICT`; сюда же попадают доменные коды, для которых нет явного статуса (по умолчанию) |
| 429 | `RATE_LIMITED` + заголовок `Retry-After` |
| 500 | `INTERNAL_ERROR`, `UNKNOWN_SELECTION_STRATEGY`, `ORDER_STATUS_HISTORY_IS_IMMUTABLE`, `TRACKING_POINTS_ARE_IMMUTABLE` |
| 503 | `DISTANCE_PROVIDER_UNAVAILABLE`, `NOTIFICATION_SERVICE_UNAVAILABLE` |

Полное соответствие — `ProblemListener::statusForDomainCode`; незнакомый код
домена отдаётся как 422. Коды сервиса оповещений (`PREFERENCE_*`, `TELEGRAM_*`,
`NOTIFICATION_ALREADY_SENT`) приходят из его problem+json и описаны в
[notifications.md](notifications.md).

## 5. `Idempotency-Key`

Работает только для `POST /api/v1/orders`
(`src/Infrastructure/Http/Listener/IdempotencyListener.php`):

| Ситуация | Ответ |
|---|---|
| ключа нет или он пуст | 422 `VALIDATION_FAILED` с полем `Idempotency-Key` |
| длина вне 16–64 символов | 422 `VALIDATION_FAILED` |
| ключ уже выполнен, тело совпадает | сохранённый ответ и его код (201), тот же заказ |
| тот же ключ, другое тело | 422 `IDEMPOTENCY_KEY_CONFLICT` |
| запрос с этим ключом ещё выполняется | 409 `IDEMPOTENCY_KEY_IN_PROGRESS` |

Ключи хранятся в `idempotency_keys` (уникальность `(user_id, key)`, состояния
`in_progress`/`completed`, срок `courier.idempotency.ttl` — 86400 секунд),
очистка истёкших — сообщение `PurgeExpiredKeys`.

## 6. Пагинация и лимиты

- `GET /api/v1/orders`: фильтры `status[]`, `from`, `to`, курсор `cursor`,
  `limit` (по умолчанию 20, максимум 100), `direction=next|prev`. Сортировка
  задана сервером, поле сортировки клиентом не принимается.
- `GET /api/v1/orders/{order}/candidates`: необязательный `strategy`
  (`nearest`, `least_loaded`, `best_eta`), лимит кандидатов из конфигурации.
- `GET /api/v1/reports/orders`: `from`, `to`, `mode=sync|async`; по умолчанию
  период — с первого дня текущего месяца; `mode=async` отвечает 202 с
  `report_id` и считает отчёт в очереди.

Ограничения частоты — секция `courier.rate_limits` (`config/packages/courier.yaml`):

| Сценарий | Лимит |
|---|---|
| вход | 10 за 15 минут с адреса, 5 за 15 минут на почту |
| восстановление пароля и повторное письмо | 3 за 15 минут / 3 за час |
| расчёт | 60 в минуту |
| создание заказов | 30 в минуту |
| геоточки и позиция курьера | 120 в минуту |
| публичный трекинг и отчёты | 60 и 30 в минуту |

Лимиты применяются и к веб-форме входа (`login_throttling` в
`config/packages/security.yaml`), отказ — 429 с `Retry-After`.

## 7. Публичный трекинг

- Подписанная ссылка выпускается `GET /api/v1/orders/{order}/tracking-link`
  (`src/Infrastructure/Tracking/SignedTrackingLinkIssuer.php`, `UriSigner`,
  срок `courier.tracking.link_ttl_hours` — 168 часов).
- JSON: `GET /api/v1/tracking/{code}?expires=…&_hash=…` (контроллер) и
  `GET /api/tracking/{code}` (ресурс API Platform для той же read-модели).
- HTML: `GET /tracking/{code}?expires=…&_hash=…`.
- Порядок проверок: подпись и срок → лимит частоты → данные. Без подписи,
  с истёкшим сроком или испорченным адресом — 403 `INVALID_SIGNATURE`.
- Ответ — белый список: `status`, `status_label`, `eta_minutes`, `eta_at`,
  `district`, `updated_at`. Адресов, координат, цены и номера заказа в публичном
  ответе нет (`src/Infrastructure/Http/Response/Tracking/PublicTrackingResponse.php`).

## 8. Чем подтверждено

| Проверка | Тест |
|---|---|
| Коды и формат ошибок | `tests/Functional/ProblemDetailsTest.php`, `tests/Unit/Pricing/DomainProblemDetailsTest.php` |
| Права по ролям и зонам | `tests/Functional/Security/AccessZonesTest.php`, `tests/Unit/Security/Voter` |
| Идемпотентность создания | `tests/Functional/Order/CreateOrderTest.php` |
| Публичный трекинг и подпись | `tests/Functional/Tracking/PublicTrackingTest.php`, `PublicTrackingResourceTest.php` |
| Лимиты частоты | `tests/Functional/Security/RateLimitTest.php` |
| Спецификации | `make docs-check`, шаг CI `git diff --exit-code docs/api`, `tests/Functional/ApiPlatform/ApiDocumentationTest.php` |
