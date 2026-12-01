# syntax=docker/dockerfile:1

# Образ приложения courier-s. Три стадии:
#   php-base — PHP 8.5 fpm и нужные расширения;
#   vendor   — установка зависимостей без dev-пакетов;
#   runtime  — код, собранные ассеты, непривилегированный пользователь.
FROM php:8.5-fpm-alpine AS php-base

# Системные зависимости для сборки расширений PHP и работы Composer.
# $PHPIZE_DEPS содержит autoconf, gcc, g++, make и прочий инструментарий сборки;
# linux-headers нужен расширению sockets (linux/sock_diag.h).
RUN apk add --no-cache \
        bash \
        git \
        icu-dev \
        libzip-dev \
        linux-headers \
        oniguruma-dev \
        postgresql-dev \
        unzip \
        $PHPIZE_DEPS

# mbstring и Zend OPcache уже входят в базовый образ.
# Собираем только отсутствующее и не через docker-php-ext-install: у него
# `make -j install` ломает шаг install-modules у intl. Поэтому сборка
# (`make -j`) и установка (`make install`) выполняются раздельно.
RUN set -eux; \
    docker-php-source extract; \
    for ext in intl pcntl pdo_pgsql sockets zip; do \
        cd "/usr/src/php/ext/$ext"; \
        docker-php-ext-configure "$ext"; \
        make -j"$(nproc)"; \
        make install; \
        find modules -maxdepth 1 -name '*.so' -exec basename '{}' .so ';' | xargs -r docker-php-ext-enable; \
    done; \
    docker-php-source delete

# Расширение redis нужно транспорту Messenger и блокировкам symfony/lock.
# Собирается из pecl, пока доступен инструментарий сборки.
RUN pecl install redis \
    && docker-php-ext-enable redis

# Инструменты сборки больше не нужны в рантайме.
RUN apk del $PHPIZE_DEPS \
    && rm -rf /tmp/*

# Настройки PHP: часовой пояс, локаль ICU, OPcache для смонтированного кода.
COPY docker/php/app.ini /usr/local/etc/php/conf.d/zz-app.ini

# Composer из официального образа.
COPY --from=composer:2 /usr/bin/composer /usr/local/bin/composer

WORKDIR /app


# --- Стадия зависимостей -----------------------------------------------------
FROM php-base AS vendor

ENV COMPOSER_ALLOW_SUPERUSER=1

# Сначала только манифесты: слой зависимостей переиспользуется, пока lock не менялся.
COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-progress --prefer-dist --no-interaction

# Затем код: нужен для корректного classmap-автозагрузчика.
COPY . .
RUN composer dump-autoload --no-dev --classmap-authoritative --no-interaction


# --- Стадия рантайма ---------------------------------------------------------
FROM php-base AS runtime

# Непривилегированный пользователь. В compose на Windows он переопределяется
# на root, потому что Docker Desktop отдаёт примонтированные файлы как root:root.
RUN addgroup -g 1000 app \
    && adduser -u 1000 -G app -s /bin/sh -D app

WORKDIR /app

COPY --from=vendor --chown=app:app /app/vendor ./vendor
COPY --chown=app:app . .

# Ассеты бандлов и importmap собираются в образ (Node в сборке не используется).
# Полная компиляция frontend-бандла (asset-map:compile + tailwind:build)
# появится на этапе интерфейса: сейчас Tailwind ещё не настроен.
ENV APP_ENV=prod
RUN php bin/console assets:install public --no-interaction \
    && php bin/console importmap:install --no-interaction \
    && php bin/console tailwind:build --minify

RUN mkdir -p var/cache var/log \
    && chown -R app:app var public

USER app

CMD ["php-fpm"]
