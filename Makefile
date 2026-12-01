# Окружение courier-s: все команды идут через docker compose.
# На хосте не нужны ни PHP, ни Composer, ни зависимости проекта.
COMPOSE ?= docker compose
# Разовые команды выполняются в отдельном контейнере: не зависят от запущенного app.
RUN ?= $(COMPOSE) run --rm app
CONSOLE ?= $(RUN) php bin/console

.DEFAULT_GOAL := help

.PHONY: help up down ps logs shell keys migrate fresh consume test test-parallel coverage lint validate schema cs cs-fix stan deptrac check docs docs-check demo notifications-up notifications-down notifications-logs notifications-health

help: ## Список целей
	@grep -E '^[a-zA-Z_-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN {FS = ":.*?## "}; {printf "  %-16s %s\n", $$1, $$2}'

up: ## Собрать образ и поднять всё окружение
	$(COMPOSE) up -d --build

down: ## Остановить окружение (тома сохраняются)
	$(COMPOSE) down

ps: ## Состояние сервисов
	$(COMPOSE) ps

logs: ## Логи всех сервисов
	$(COMPOSE) logs -f --tail=200

shell: ## Оболочка внутри контейнера приложения
	$(COMPOSE) exec app sh

keys: ## Сгенерировать ключи JWT
	$(CONSOLE) lexik:jwt:generate-keypair --skip-if-exists

migrate: ## Применить миграции (создаёт базу, если её нет)
	$(CONSOLE) doctrine:database:create --if-not-exists
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

fresh: ## Пересоздать базу и применить миграции
	$(CONSOLE) doctrine:database:drop --force --if-exists
	$(CONSOLE) doctrine:database:create
	$(CONSOLE) doctrine:migrations:migrate --no-interaction --allow-no-migration

consume: ## Обработчик очереди в интерактивном режиме
	$(COMPOSE) exec app php bin/console messenger:consume async --time-limit=3600 --memory-limit=256M -vv

validate: ## Манифесты Composer согласованы с lock-файлом
	$(RUN) composer validate --strict

cs: ## Стиль кода (только проверка)
	$(RUN) php vendor/bin/php-cs-fixer check --diff

cs-fix: ## Стиль кода (исправление)
	$(RUN) php vendor/bin/php-cs-fixer fix

stan: ## Статический анализ
	$(RUN) php vendor/bin/phpstan analyse --no-progress --memory-limit=512M

deptrac: ## Границы слоёв
	$(RUN) php vendor/bin/deptrac analyse --no-progress

assets: ## Сборка Tailwind для локального просмотра
	$(CONSOLE) tailwind:build

lint: ## Синтаксис контейнера, Twig и YAML
	$(RUN) php bin/console lint:container
	$(RUN) php bin/console lint:twig templates
	$(RUN) php bin/console lint:yaml config

schema: ## Маппинг Doctrine совпадает со схемой базы
	$(CONSOLE) doctrine:schema:validate

test: ## Все наборы тестов на реальном PostgreSQL
	$(RUN) php bin/console cache:warmup --env=test
	$(RUN) php vendor/bin/phpunit

test-parallel: ## Параллельный прогон тестов
	$(RUN) php vendor/bin/paratest

coverage: ## Отчёт о покрытии в var/coverage
	$(RUN) php vendor/bin/phpunit --coverage-html var/coverage --coverage-text

# Порядок шагов совпадает с CI (.github/workflows/ci.yml).
check: validate cs stan deptrac lint migrate schema test ## Все автопроверки

docs: ## Выгрузить спецификации API в docs/api (чтение — API Platform, запись — Nelmio)
	$(RUN) php bin/console api:openapi:export --output=docs/api/openapi.api-platform.json
	$(RUN) sh -c "php bin/console nelmio:apidoc:dump --format=json > docs/api/openapi.write.json"

docs-check: ## Спецификации API в docs/api совпадают с кодом (файлы не меняются)
	$(RUN) sh -c "php bin/console api:openapi:export --output=/tmp/openapi.api-platform.json > /dev/null && diff -u docs/api/openapi.api-platform.json /tmp/openapi.api-platform.json"
	$(RUN) sh -c "php bin/console nelmio:apidoc:dump --format=json > /tmp/openapi.write.json && diff -u docs/api/openapi.write.json /tmp/openapi.write.json"

demo: ## Наполнить базу демонстрационным набором (учётные записи, зоны, заказы)
	$(CONSOLE) courier:demo-data

# --- Профиль сервиса оповещений (RabbitMQ + courier-notifier) -----------------
# Имена exchange и очередей с префиксом courier_s. заданы в compose.yaml;
# приложение публикует события по конфигурации courier.notifications из .env.
notifications-up: ## Поднять профиль оповещений (RabbitMQ, база сервиса, роли)
	$(COMPOSE) --profile notifications-s up -d --build

notifications-down: ## Остановить профиль оповещений (тома сохраняются)
	$(COMPOSE) --profile notifications-s down

notifications-logs: ## Логи сервисов профиля оповещений
	$(COMPOSE) --profile notifications-s logs -f --tail=200

notifications-health: ## Состояние профиля и ответ /health сервиса на 8092
	$(COMPOSE) --profile notifications-s ps
	curl -fsS http://127.0.0.1:8092/health
