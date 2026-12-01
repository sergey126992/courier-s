# Архитектура `courier-s`

Документ фиксирует то, как приложение устроено фактически: слои, правила
зависимостей, сборку контейнера, границы API и формат ошибок. Требования живут
в общих ТЗ/ЧТЗ проекта и здесь не пересказываются; рядом с каждым утверждением —
ссылка на код, конфигурацию или ADR.

- Индекс решений — [adr/README.md](adr/README.md).
- Данные и PostgreSQL — [data.md](data.md).
- API и спецификации — [api.md](api.md).
- Асинхронность — [async.md](async.md), сервис оповещений — [notifications.md](notifications.md).
- Тесты — [testing.md](testing.md).

## 1. Слои

| Слой | Каталог | Что содержит | Чего не делает |
|---|---|---|---|
| Домен | `src/Domain` | сущности и объекты-значения (`Order`, `Money`, `Parcel`, `Zone`), доменные исключения и события | не знает Symfony, Doctrine, HTTP и БД |
| Сценарии | `src/Application` | операции над доменом (`CreateOrder`, `AssignCourier`, `AdvanceAssignment`), порты и read-модели | не формирует HTTP-ответы и не пишет SQL |
| Инфраструктура | `src/Infrastructure` | Doctrine-записи, мапперы, репозитории, контроллеры API, Messaging, Notifications, Security, Health, Console | не содержит бизнес-правил |
| Презентация | `src/Presentation` | веб-контроллеры, формы Symfony, Twig-компоненты и LiveComponent | не обращается к Doctrine напрямую |
| Сборка | `src/DependencyInjection`, `config/` | типизированная конфигурация, расширение бандла, компиляторные проходы, сервисы, маршруты | не содержит предметной логики |

Домен и сценарии — единственное место, где живут инварианты. Инфраструктура
подключает их к фреймворку: контроллер собирает команду, сценарий открывает
транзакцию, запись Doctrine сохраняет результат.

## 2. Правила зависимостей

Направление: `Presentation → Application → Domain`, `Infrastructure → Application/Domain`.
Обратных зависимостей нет: домен не видит ни одного класса Symfony или Doctrine.

Правило не декларация, а проверка:

| Проверка | Где |
|---|---|
| Слои и разрешённые зависимости | `deptrac.yaml`, `make deptrac` |
| Домен без фреймворка, сценарии без HTTP | `tests/Arch/ArchitectureTest.php` |
| Нет `env()` и `$_ENV` в `src/` | `tests/Arch/ArchitectureTest.php` |
| Права проверяются Voter'ом вне контроллера | `tests/Arch/AuthorizationTest.php` |
| Статус заказа меняется только через Workflow | `tests/Arch/OrderStatusMutationTest.php` |
| Презентация не тянет инфраструктуру | `tests/Arch/Ui/PresentationPurityTest.php` |
| Шаблоны не содержат бизнес-логики и сырых строк | `tests/Arch/Ui/TemplatePolicyTest.php` |

Схема зависимостей и цена решения — [ADR-0001](adr/ADR-0001-Каркас-Symfony-и-PostgreSQL.md)
и [ADR-0002](adr/ADR-0002-Сущности-хранения-и-маппер.md).

## 3. Сборка контейнера (DI)

- Автовайринг и автоконфигурация — `config/services.yaml`; руками описаны
  только неоднозначные случаи: порты к адаптерам, теги, параметры.
- Реализации стратегий помечены тегами `app.pricing.strategy` и
  `app.dispatch.strategy`; ключ задаётся `#[AsTaggedItem]`.
- Компиляторные проходы `src/DependencyInjection/PricingStrategyPass.php` и
  `DispatchStrategyPass.php` собирают ленивый `ServiceLocator` и сверяют набор
  ключей с перечислениями. Нет стратегии для транспорта или ключ вне
  перечисления — контейнер не собирается.
- Проверки на старте: `php bin/console cache:warmup`, `lint:container`,
  `debug:container --tag=…`; в CI — шаг «Прогрев контейнера» и `composer lint`.
- Расширяемость без правки вызывающего кода — [ADR-0003](adr/ADR-0003-Стратегии-на-тегах.md);
  типизированная конфигурация — [ADR-0009](adr/ADR-0009-Типизированная-конфигурация.md).

## 4. Транзакции и состояние

Граница транзакции — сценарий `Application`: `EntityManager::wrapInTransaction`
в `CreateOrder`, `AssignCourier`, `AdvanceAssignment`, `OpenShift`, `CloseShift`,
`ReassignOrder`. Внутри одной транзакции пишутся изменение, история статусов и
строка журнала событий; откат убирает всё.

Правило «домен без Doctrine» даёт вторую систему типов: запись хранения
(`OrderRecord`) и маппер (`OrderMapper`). Подробности — [data.md](data.md).

## 5. Workflow как источник переходов

- Таблица переходов заказа и этапов назначения — `config/packages/workflow.yaml`
  (`state_machine`, `audit_trail: true`, единственный writer — `orderStatus`/`assignmentStatus`).
- Guard-и: `src/Infrastructure/Workflow/Guard/OrderTransitionRoleGuard.php`
  (роль автора перехода) и `DeliveryRequiresPickupGuard.php` (вручение только
  после забора).
- Домен сохраняет инвариант пары статусов и бросает исключение, расхождение
  конфигурации и домена ловится тестами `tests/Unit/Workflow` и
  `tests/Integration/Order/OrderTransitionsTest.php`.
- Решение и цена — [ADR-0005](adr/ADR-0005-Workflow-как-источник-переходов.md).

## 6. Граница API: чтение и запись

| Граница | Префикс | Реализация | Спецификация |
|---|---|---|---|
| Чтение | `/api` | ресурсы API Platform: `src/Infrastructure/ApiPlatform/Resource`, провайдеры в `.../State` | `docs/api/openapi.api-platform.json` |
| Запись и аутентификация | `/api/v1` | тонкие контроллеры `src/Infrastructure/Http/Controller/Api/V1` с DTO и атрибутами Nelmio | `docs/api/openapi.write.json` |

Читающие ресурсы: карточка заказа `/api/orders/{id}`, зоны `/api/zones`,
правила транспорта `/api/transport-rules`, публичный трекинг `/api/tracking/{code}`.
Запись: заказы, назначения, смены, трекинг, отчёты, профиль, аутентификация —
полный список в `docs/api/openapi.write.json`.

Обе спецификации генерируются из кода и сверяются в CI; подробности,
страницы документации и коды ошибок — [api.md](api.md). Решение —
[ADR-0004](adr/ADR-0004-Граница-API.md).

## 7. Ошибки: один формат на всё приложение

`src/Infrastructure/Http/Problem/ProblemListener.php` перехватывает исключения
раньше стандартного обработчика и отдаёт `application/problem+json`:

| Поле | Значение |
|---|---|
| `type` | `https://courier-s.local/problems/<code-в-kebab-case>` |
| `title`, `detail` | тексты из `translations/messages.*.yaml`, без стектрейсов |
| `status` | HTTP-статус |
| `instance` | URI запроса |
| `code` | машиночитаемый код домена или платформы |
| `request_id` | тот же идентификатор, что в логах (`X-Request-Id`) |
| `errors` | для 422 — список полей с ключами переводов |

Коды и статусы: 401 `UNAUTHORIZED`/`INVALID_CREDENTIALS`, 403 `ACCESS_DENIED`,
`EMAIL_NOT_VERIFIED`, `INVALID_SIGNATURE`, 404 `ROUTE_NOT_FOUND`/`*_NOT_FOUND`,
405 `METHOD_NOT_ALLOWED`, 409 `CONCURRENT_MODIFICATION`,
`ORDER_STATUS_TRANSITION_NOT_ALLOWED`, `COURIER_NOT_AVAILABLE`,
`NO_COURIER_AVAILABLE`, `SHIFT_HAS_ACTIVE_ASSIGNMENT`, 422 `VALIDATION_FAILED`,
`IDEMPOTENCY_KEY_CONFLICT`, 429 `RATE_LIMITED` с `Retry-After`, 500
`INTERNAL_ERROR`, 503 `DISTANCE_PROVIDER_UNAVAILABLE`,
`NOTIFICATION_SERVICE_UNAVAILABLE`.

Отсутствующий токен в API тоже даёт RFC 7807 —
`src/Infrastructure/Http/Problem/ProblemAuthenticationEntryPoint.php`.

## 8. Презентация

- Каталог компонентов: `src/Presentation/Twig/Component` + `templates/components/ui/*.twig`,
  страница проверки `/ui` (`templates/ui/kit.html.twig`) — состав и токены в
  [components/ui/README.md](components/ui/README.md).
- Интерактивные части — LiveComponent: `AddressAutocomplete`, `DispatcherQueue`,
  `NotificationPreferences` (`templates/components/*.html.twig`).
- Мелкий JS — Stimulus-контроллеры `assets/controllers`, навигация — Turbo
  (`config/packages/ux_turbo.yaml`).
- Стили — Tailwind без Node: `make assets` (`tailwind:build`), бинарь зафиксирован
  в `config/packages/symfonycasts_tailwind.yaml`. Решение — [ADR-0007](adr/ADR-0007-AssetMapper-и-Tailwind.md).
- Веб-вход — `form_login` с CSRF и ограничением попыток (`config/packages/security.yaml`);
  профиль прав — Voter'ы `src/Infrastructure/Security/Voter`.

## 9. Где смотреть

| Вопрос | Файл |
|---|---|
| Слои и их правила | `src/Domain`, `src/Application`, `src/Infrastructure`, `src/Presentation`, `deptrac.yaml` |
| Контейнер и теги | `config/services.yaml`, `src/DependencyInjection` |
| Транзакция сценария | `src/Application/Order/CreateOrder.php`, `src/Application/Dispatch` |
| Переходы статусов | `config/packages/workflow.yaml`, `src/Infrastructure/Workflow` |
| Чтение API | `src/Infrastructure/ApiPlatform`, `docs/api/openapi.api-platform.json` |
| Запись API | `src/Infrastructure/Http/Controller/Api/V1`, `docs/api/openapi.write.json` |
| Ошибки | `src/Infrastructure/Http/Problem` |
| Интерфейс | `src/Presentation`, `templates/`, `assets/` |
| Решения | `docs/adr` |
