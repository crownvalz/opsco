#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"

# Prefer the Railway volume when present so ephemeral container paths are never used.
if [[ -d /data ]]; then
    DB_DATABASE="/data/database.sqlite"
fi
DB_DATABASE="${DB_DATABASE:-/data/database.sqlite}"

mkdir -p "$(dirname "${DB_DATABASE}")"
if [[ ! -f "${DB_DATABASE}" ]]; then
    touch "${DB_DATABASE}"
fi

export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export DB_DATABASE
# Keep request-time config from falling back to /app/database/database.sqlite.
unset DB_URL || true
rm -f /app/.env /app/bootstrap/cache/config.php || true

mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache \
    database

php artisan config:clear --no-interaction || true
php artisan route:clear --no-interaction || true
php artisan view:clear --no-interaction || true

if [[ ! -e public/storage ]]; then
    php artisan storage:link --force --no-interaction || true
fi

php artisan migrate --force --no-interaction

SEED_VERSION="mono-rcsa-pemba-template-v1"
SEED_MARKER="${SEED_MARKER_PATH:-/data/.seed_version}"
mkdir -p "$(dirname "${SEED_MARKER}")"
if [[ ! -f "${SEED_MARKER}" ]] || [[ "$(cat "${SEED_MARKER}")" != "${SEED_VERSION}" ]]; then
    php artisan db:seed --force --no-interaction
    printf '%s' "${SEED_VERSION}" > "${SEED_MARKER}"
fi

PASSWORD_RESET_VERSION="officemate-uat-users-v4"
PASSWORD_RESET_MARKER="${PASSWORD_RESET_MARKER_PATH:-/data/.password_reset_version}"
if [[ ! -f "${PASSWORD_RESET_MARKER}" ]] || [[ "$(cat "${PASSWORD_RESET_MARKER}")" != "${PASSWORD_RESET_VERSION}" ]]; then
    php artisan users:reset-uat-passwords --password='OfficeMate@2026' --no-interaction
    printf '%s' "${PASSWORD_RESET_VERSION}" > "${PASSWORD_RESET_MARKER}"
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT}"
