#!/bin/sh
set -e

# Сервис ничего не шифрует, но Laravel ждёт ключ. Если его не передали — берём случайный.
export APP_KEY="${APP_KEY:-base64:$(php -r 'echo base64_encode(random_bytes(32));')}"

# При старте, а не при сборке образа: кэш конфига зависит от переменных окружения.
php artisan config:cache
php artisan route:cache
php artisan view:cache

exec "$@"
