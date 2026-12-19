#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -f .env && -f vendor/autoload.php && -f public/build/manifest.json && ! -e public/hot ]] || {
    echo 'Complete the README local setup and stop the Vite development server first.'
    exit 1
}
export APP_URL=http://127.0.0.1:8190 SESSION_COOKIE=duerecover_local_8190
export REMINDER_EMAIL_LIVE=false REMINDER_WHATSAPP_LIVE=false
exec php artisan serve --host=127.0.0.1 --port=8190 --tries=1 --no-reload --no-interaction
