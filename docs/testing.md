# Тесты и проверки

Как устроен прогон в `courier-s`: пять наборов PHPUnit, окружение тестов,
DAMA и Foundry, контрактные и архитектурные тесты, команды локально и в CI,
ограничения Windows-хоста.

- Что именно проверяет архитектура — [architecture.md](architecture.md).
- Контракты событий — [notifications.md](notifications.md).
- Планы отчёта и замеры — [performance/Отчёт по заказам — планы до и после.md](<performance/Отчёт по заказам — планы до и после.md>).
- Решение об инструментах — [adr/ADR-0010-PHPUnit-Foundry-Deptrac.md](adr/ADR-0010-PHPUnit-Foundry-Deptrac.md).

## 1. Наборы

| Набор | Каталог | Что доказывает | Примеры |
|---|---|---|---|
| `Unit` | `tests/Unit` | правила домена, объекты-значения, компиляторные проходы, Voter'ы без ядра | `Domain/Pricing/*`, `Pricing/PricingStrategyPassTest.php`, `Workflow/OrderWorkflowDefinitionTest.php` |
| `Integration` | `tests/Integration` | маппинг, транзакции, журналы, SQL-правила PostgreSQL, проекции | `Order/OrderMappingTest.php`, `Schema/PostgresRulesTest.php`, `Outbox/OutboxJournalTest.php` |
| `Functional` | `tests/Functional` | HTTP-контракт: статусы, права, ошибки, страницы, очередь | `Order/CreateOrderTest.php`, `Tracking/PublicTrackingTest.php`, `ProblemDetailsTest.php` |
| `Contract` | `tests/Contract` | общие JSON Schema, конверт события, публикация из журнала | `EventContractTest.php`, `NotificationsContractsTest.php`, `OutboxContractPublishingTest.php` |
| `Arch` | `tests/Arch` | границы слоёв, отсутствие `env()` в `src/`, единственная точка смены статуса | `ArchitectureTest.php`, `AuthorizationTest.php`, `OrderStatusMutationTest.php`, `Ui/*` |

Отдельно лежит `tests/Performance` — не входит ни в один набор и запускается по
пути (см. § 6). Вспомогательные трейты, стабы и счётчики — `tests/Support`
(`OrderScenarioTrait`, `DispatchScenarioTrait`, `ReportDatasetTrait`,
`VoterTokens`, `CountingDistanceProvider`, `KeyedStrategyStub` и др.).

## 2. Конфигурация PHPUnit

`phpunit.dist.xml`: пять `<testsuite>` по каталогам, `bootstrap=tests/bootstrap.php`,
жёсткие флаги `failOnWarning`, `failOnRisky`, `failOnEmptyTestSuite`,
`beStrictAboutOutputDuringTests`, `executionOrder="defects"` и лимит 30 секунд на
тест. Версия — PHPUnit 13 (см. ADR-0001).

Окружение (`.env.test`):

| Переменная | Значение в тестах | Зачем |
|---|---|---|
| `APP_ENV` | `test` (принудительно в phpunit) | отдельные конфиги и профиль безопасности |
| `DATABASE_URL` | `...@pgsql:5432/courier_s_test` | отдельная база, данные разработчика не трогаются |
| `MESSENGER_TRANSPORT_DSN` | `sync://` | сообщения обрабатываются в процессе |
| `MESSENGER_FAILED_TRANSPORT_DSN` | `in-memory://` | отказы не ходят в Redis |
| `LOCK_DSN` | `flock` | блокировки не зависят от Redis и не мешают параллельному прогону |
| `NOTIFICATIONS_ENABLED` | `false` | публикация идёт в `FakeEventBus`, сеть не нужна |
| `MAILER_DSN` | `null://null` | письма не отправляются |

## 3. PostgreSQL, DAMA и Foundry

- Тесты идут на настоящем PostgreSQL 18, SQLite не используется: половина
  интересного — частичные индексы, `EXCLUDE`, `jsonb`, BRIN.
- `dama/doctrine-test-bundle` (`config/packages/dama_doctrine_test_bundle.yaml`)
  оборачивает в транзакцию каждый тест, работающий с базой, и откатывает её;
  статические соединение и кэши метаданных/запросов включены.
- `zenstruck/foundry` (`config/packages/zenstruck_foundry.yaml`): `flush_once`,
  сброс базы миграциями. Фабрики живут в `src/Factory`, демо-история —
  `src/Story/DemoStory.php`, поэтому те же данные, что в `make demo`,
  переиспользуются в проверках.
- Сценарии заполнения повторяются через трейты `tests/Support`, а не копируются.
- Число SQL-операторов проверяется профилировщиком Doctrine в `when@test`
  (`config/packages/doctrine.yaml`): `tests/Integration/Reporting/OrderReportAggregatesTest.php`
  требует, чтобы отчёт укладывался в два оператора.

## 4. Контрактные и архитектурные тесты

- `tests/Contract` читает схемы из общего каталога
  `../courier/contracts/notifications` (монтируется в контейнер): копий в проекте
  нет, их отсутствие тоже проверяется. Конверт проверяется той же схемой `v1`,
  что и сервис оповещений.
- `tests/Arch` — не стиль, а правила: домен без фреймворка, презентация без
  инфраструктуры, статус заказа меняется только через Workflow, права — только
  Voter'ом, шаблоны без бизнес-логики. Дополняются `deptrac.yaml` (`make deptrac`).
- Arch-тесты и Deptrac работают вместе: Deptrac описывает разрешённые
  зависимости между слоями, тесты фиксируют конкретные запреты.

## 5. Команды

```bash
make test          # прогрев кеша + все пять наборов на реальном PostgreSQL
make test-parallel # paratest
make coverage      # HTML- и текстовый отчёт в var/coverage
make check         # validate, cs, stan, deptrac, lint, migrate, schema, test — как в CI
make cs            # только стиль; make stan — только PHPStan; make deptrac — границы
```

Точечные прогоны:

```bash
docker compose run --rm app php vendor/bin/phpunit --testsuite=Unit
docker compose run --rm app php vendor/bin/phpunit --testsuite=Contract
docker compose run --rm app php vendor/bin/phpunit --filter PricingStrategyPassTest
docker compose run --rm app php vendor/bin/phpunit tests/Performance/OrderReportPlanTest.php
```

CI (`courier-s/.github/workflows/ci.yml`) выполняет тот же набор шагов:
манифесты, стиль, PHPStan, Deptrac, прогрев контейнера, `lint`, миграции,
`doctrine:schema:validate`, тесты с отчётом покрытия, сборку Tailwind и
сверку `docs/api` через `git diff --exit-code`.

## 6. Производительный тест

`tests/Performance/OrderReportPlanTest.php` помечен группой `performance`, в
наборы не входит. Он создаёт 20 000 заказов одним `INSERT … generate_series`
внутри транзакции, снимает `EXPLAIN (ANALYZE)` запроса отчёта и требует
отсутствия `Seq Scan on orders` и времени меньше 1,5 с; строки после прогона
откатываются. Замеры на 100 000 заказов «до/после» — в
[performance](<performance/Отчёт по заказам — планы до и после.md>) и миграции
`migrations/Version20261123170000.php`.

## 7. Ограничения локального окружения

- **Windows и Docker Desktop.** Файлы проекта монтируются с хоста и приходят в
  контейнер как `root:root`, поэтому dev-контейнеры запускаются от `root`
  (`compose.yaml`). Удаление глубоких каталогов через bind-mount иногда падает —
  если Composer или PHPUnit ругаются на `var/cache`, очистите `var/` и повторите
  (это же ограничение записано в README и ADR-0001).
- **Скорость bind-mount.** Файловые операции через монтирование на Windows
  заметно медленнее нативных; поэтому полный шлюз (`make check`) удобнее гонять
  в Linux-окружении — в CI или в отдельной Linux-копии проекта. Это практическая
  рекомендация, а не измерение в репозитории: сами тесты от окружения не зависят.
- **Браузерного E2E нет.** Интерфейс проверяется функциональными тестами
  (`tests/Functional/Cabinet`, `Ui`) и вручную на демонстрационном наборе
  (`make demo`).
- **Порты.** Тестовый кластер — `5433` на хосте, в compose-сети база доступна по
  имени `pgsql`; в CI — `127.0.0.1:5432` сервисного контейнера.

## 8. Где смотреть

| Вопрос | Файл |
|---|---|
| Наборы и флаги | `phpunit.dist.xml` |
| Окружение тестов | `.env.test`, `config/packages/doctrine.yaml` (`when@test`) |
| Данные для тестов | `src/Factory`, `src/Story`, `tests/Support` |
| Контракты | `tests/Contract`, `../courier/contracts/notifications` |
| Границы | `tests/Arch`, `deptrac.yaml` |
| Шлюз и CI | `Makefile` (`check`, `test`), `.github/workflows/ci.yml` |
