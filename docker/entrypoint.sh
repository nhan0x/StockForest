#!/usr/bin/env bash
set -euo pipefail

ROLE="${CONTAINER_ROLE:-app}"

if [ "${SF_AUTO_MIGRATE:-true}" = "true" ] && [ "$ROLE" = "app" ]; then
    echo "[StockForest] Running PostgreSQL migrations..."
    php artisan migrate --force --no-interaction
    echo "[StockForest] Syncing Admin account from .env (SF_ADMIN_*)..."
    php artisan sf:admin:sync --no-interaction
    echo "[StockForest] Ensuring initial catalog data..."
    php artisan db:seed --class="App\\Modules\\Catalog\\Database\\Seeders\\CatalogDemoSeeder" --force --no-interaction || true
fi

if [ "${APP_ENV:-local}" = "production" ] && [ "$ROLE" = "app" ]; then
    echo "[StockForest] Caching Laravel configuration, routes, and views..."
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
fi

if [ "$ROLE" = "queue" ]; then
    echo "[StockForest] Starting Redis queue worker..."
    exec php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
elif [ "$ROLE" = "scheduler" ]; then
    echo "[StockForest] Starting Laravel scheduler..."
    exec php artisan schedule:work
else
    exec "$@"
fi
