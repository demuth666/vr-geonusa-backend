#!/bin/sh
set -eu

# Ensure writable Laravel directories exist when mounted on a fresh Docker volume.
mkdir -p \
    /app/storage/app/private \
    /app/storage/app/public \
    /app/storage/framework/cache/data \
    /app/storage/framework/sessions \
    /app/storage/framework/views \
    /app/storage/logs \
    /app/bootstrap/cache

# Build package manifest and config/view caches against runtime environment variables.
# Note: route:cache is intentionally skipped because routes/api.php defines closure routes.
php artisan package:discover --ansi --no-interaction
php artisan config:cache --no-interaction
php artisan view:cache --no-interaction

exec "$@"
