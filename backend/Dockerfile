FROM php:8.4-cli-bookworm

# pdo_pgsql: Postgres driver. zip/unzip: needed by Composer to unpack packages.
# pcntl: lets the checkout race test fork real parallel buyer processes.
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpq-dev libzip-dev unzip \
    && docker-php-ext-install pdo_pgsql zip pcntl \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Install dependencies first so this layer is cached when only app code changes.
# Local dev passes COMPOSER_FLAGS="" to also get dev packages (PHPUnit).
ARG COMPOSER_FLAGS="--no-dev"
COPY composer.json composer.lock ./
RUN composer install $COMPOSER_FLAGS --no-scripts --no-autoloader --prefer-dist --no-interaction

COPY . .
RUN composer dump-autoload --optimize \
    && chmod -R ug+rwX storage bootstrap/cache

ENV PHP_CLI_SERVER_WORKERS=4 \
    LOG_CHANNEL=stderr

EXPOSE 8000
CMD ["sh", "docker/start.sh"]
