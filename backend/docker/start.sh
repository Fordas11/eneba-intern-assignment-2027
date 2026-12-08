#!/bin/sh
# Production entrypoint (Render). Local dev overrides the command in docker-compose.yml.
set -e

php artisan migrate --force
php artisan config:cache
php artisan route:cache

# PHP's built-in server; PHP_CLI_SERVER_WORKERS (set in Dockerfile) lets it serve requests in parallel.
exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}" --no-reload
