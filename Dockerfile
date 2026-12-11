# syntax=docker/dockerfile:1
FROM dunglas/frankenphp:1-php8.4

RUN install-php-extensions pcntl intl opcache zip
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY docker/php.ini $PHP_INI_DIR/conf.d/zz-app.ini

WORKDIR /app

# Зависимости отдельным слоем: правка кода не запускает их установку заново.
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist

COPY . .
RUN composer dump-autoload --optimize --no-dev \
    && cp vendor/laravel/octane/src/Commands/stubs/frankenphp-worker.php public/frankenphp-worker.php \
    && chmod +x docker/entrypoint.sh \
    && chown -R www-data:www-data storage bootstrap/cache /data /config

USER www-data
EXPOSE 8000

HEALTHCHECK --interval=10s --timeout=3s --start-period=10s CMD curl -fsS http://127.0.0.1:8000/up || exit 1

ENTRYPOINT ["docker/entrypoint.sh"]
# Нагрузка чисто процессорная, поэтому воркеров столько же, сколько ядер.
CMD ["sh", "-c", "exec php artisan octane:frankenphp --host=0.0.0.0 --port=8000 --workers=${OCTANE_WORKERS:-$(nproc)} --max-requests=${OCTANE_MAX_REQUESTS:-10000}"]
