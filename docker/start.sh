#!/bin/sh
set -eu

DATA="${APP_DATA:-/app/data}"
mkdir -p "$DATA/uploads"

if [ -z "${APP_KEY:-}" ]; then
    if [ ! -f "$DATA/app.key" ]; then
        php artisan key:generate --show > "$DATA/app.key"
    fi
    export APP_KEY="$(cat "$DATA/app.key")"
fi

touch "$DATA/database.sqlite"
php artisan migrate --force

(
    while true; do
        php artisan queue:work --sleep=1 --tries=1 --timeout=900 || true
        echo "[start.sh] queue worker exited, restarting in 1s..." >&2
        sleep 1
    done
) &

cd /app/public
exec php -S 0.0.0.0:8080 /app/vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
