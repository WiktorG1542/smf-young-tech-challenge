FROM php:8.3-cli-alpine

RUN apk add --no-cache tesseract-ocr tesseract-ocr-data-eng tesseract-ocr-data-pol poppler-utils fontconfig ttf-dejavu

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts --no-autoloader

COPY . .
RUN composer dump-autoload --optimize \
    && cp .env.example .env \
    && sed -i \
        -e 's|^APP_ENV=.*|APP_ENV=production|' \
        -e 's|^APP_DEBUG=.*|APP_DEBUG=false|' \
        -e 's|^# DB_DATABASE=.*|DB_DATABASE=/app/data/database.sqlite|' \
        -e 's|^LOG_CHANNEL=.*|LOG_CHANNEL=stderr|' \
        .env \
    && cp docker/php.ini /usr/local/etc/php/conf.d/app.ini \
    && chmod +x docker/start.sh \
    && adduser -D -u 1000 app \
    && mkdir -p /app/data \
        storage/app/receipts \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/views \
        storage/logs \
    && chown -R app:app /app/data /app/storage /app/bootstrap/cache

USER app

ENV APP_DATA=/app/data \
    OLLAMA_URL=http://host.docker.internal:11434 \
    OLLAMA_MODEL=llama3.2 \
    TESSERACT_LANGS=eng+pol

EXPOSE 8080

CMD ["/bin/sh", "/app/docker/start.sh"]
