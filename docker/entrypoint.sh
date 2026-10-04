#!/bin/sh
set -e

# Ensure writable storage layout (named volume may be empty on first boot).
mkdir -p storage/app/private/docspace storage/app/tmp storage/framework/cache storage/framework/sessions storage/framework/views storage/logs

if [ "${APP_ENV}" = "production" ]; then
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache
    php artisan event:cache
fi

if [ "${RUN_MIGRATIONS}" = "true" ]; then
    php artisan migrate --force
    # Reference data only (roles, plans, feature flags) — idempotent.
    php artisan db:seed --class=Database\\Seeders\\RolesAndPermissionsSeeder --force
    php artisan db:seed --class=Database\\Seeders\\PlansSeeder --force
    php artisan db:seed --class=Database\\Seeders\\FeatureFlagsSeeder --force
fi

exec "$@"
