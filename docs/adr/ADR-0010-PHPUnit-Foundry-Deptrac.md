# ADR-0010. PHPUnit + Foundry + Deptrac, PHP-CS-Fixer

- **Статус:** принято
- **Дата:** 2026-11-24
- **Этап:** S0 (пункты 3–4 плана)

## Контекст

Нужен набор инструментов, который проверяет домен, маппинг, HTTP-контракт,
события и границы слоёв на реальном PostgreSQL, работает в Docker и повторяется
в CI. Ориентир — дисциплина Laravel-версии (Pest, Larastan, Pint, Pest arch), но
без переноса инструментов один в один.

## Решение

1. Тесты — PHPUnit 13 с пятью наборами (`Unit`, `Integration`, `Functional`,
   `Contract`, `Arch`) и отдельным `tests/Performance` вне наборов.
2. Данные — `zenstruck/foundry` (фабрики в `src/Factory`, истории в `src/Story`);
   изоляция — `dama/doctrine-test-bundle` (транзакция на тест).
3. Границы — `qossmic/deptrac` (`deptrac.yaml`) плюс собственные arch-тесты.
4. Статический анализ — PHPStan 2 с `phpstan-symfony` и `phpstan-doctrine`
   (`phpstan.neon`, `make stan`); стиль — PHP-CS-Fixer (`make cs`).
5. Ускорение — `brianium/paratest` (`make test-parallel`); покрытие — отдельная
   цель `make coverage`.
6. Всё вместе — `composer check` / `make check` и шаги CI.

## Альтернативы

1. **Pest.** Отвергнуто: проект показывает нативный PHPUnit-стиль и атрибуты;
   синтаксис Pest не добавляет ценности рядом с функциональными тестами Symfony.
2. **Larastan.** Отвергнуто: инструмент для Laravel; здесь нужны
   `phpstan-symfony` и `phpstan-doctrine`.
3. **Pint.** Отвергнуто: Laravel-обёртка над PHP-CS-Fixer; прямой конфиг прозрачнее.
4. **Только arch-тесты без Deptrac.** Отвергнуто: Deptrac описывает разрешённые
   зависимости декларативно, тесты фиксируют конкретные запреты — они дополняют
   друг друга.
5. **SQLite для скорости.** Отвергнуто: частичные индексы, `EXCLUDE`, `jsonb` и
   BRIN проверяются только на PostgreSQL.

## Последствия

### Что получили

- Один шлюз (`make check`) локально и в CI; тесты на реальном PostgreSQL.
- Границы слоёв проверяются автоматически, а не на ревью.

### Чем платим

- Нужен запущенный PostgreSQL (Docker) даже для части интеграционных тестов;
  на Windows bind-mount замедляет прогон — полный шлюз удобнее в Linux-окружении.
- Пять наборов и наборы фабрик требуют дисциплины: тест должен попасть в свой
  набор, иначе он не запускается в CI.
- Покрытие пока без порогов: отчёт пишется, но прогон не падает (см. ADR-0001).

## Ссылки

- `phpunit.dist.xml`, `tests/`, `deptrac.yaml`, `phpstan.neon`, `.php-cs-fixer.dist.php`
- `Makefile`, `composer.json`, `.github/workflows/ci.yml`
- [../testing.md](../testing.md), [ADR-0001](ADR-0001-Каркас-Symfony-и-PostgreSQL.md)
