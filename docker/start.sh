#!/usr/bin/env bash
set -euo pipefail

PORT="${PORT:-8080}"
DB_DATABASE="${DB_DATABASE:-/data/database.sqlite}"

mkdir -p "$(dirname "${DB_DATABASE}")"
if [[ ! -f "${DB_DATABASE}" ]]; then
    touch "${DB_DATABASE}"
fi

export DB_CONNECTION="${DB_CONNECTION:-sqlite}"
export DB_DATABASE

php artisan config:clear
php artisan route:clear
php artisan view:clear

php artisan migrate --force --no-interaction

SEED_VERSION="mono-rcsa-pemba-template-v1"
SEED_MARKER="${SEED_MARKER_PATH:-/data/.seed_version}"
mkdir -p "$(dirname "${SEED_MARKER}")"
if [[ ! -f "${SEED_MARKER}" ]] || [[ "$(cat "${SEED_MARKER}")" != "${SEED_VERSION}" ]]; then
    php artisan db:seed --force --no-interaction
    printf '%s' "${SEED_VERSION}" > "${SEED_MARKER}"
fi

exec php artisan serve --host=0.0.0.0 --port="${PORT}"
