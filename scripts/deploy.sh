#!/usr/bin/env bash
# Install a reviewed copy on the Linux host. Receives a gzip archive on stdin.
set -euo pipefail
[[ $1 =~ ^[a-f0-9]{40}-[0-9]+-[0-9]+$ ]]
root=/var/www/duerecover
cd "$root"
[[ -f shared/.env && -d shared/storage && ! -e shared/storage/framework/down ]]
release="$root/releases/$1"
mkdir "$release"
tar -xzf - --no-same-owner -C "$release"
cd "$release"
ln -s "$root/shared/.env" .env
ln -s "$root/shared/storage" storage
mkdir -p bootstrap/cache
composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader
php artisan config:cache
php artisan app:production-check
php artisan route:cache
php artisan event:cache
php artisan view:cache
php artisan migrate --force --no-interaction
if [ -n "${DUERECOVER_BILLING_PROVIDER:-}" ]; then
    php artisan app:launch-check --provider="$DUERECOVER_BILLING_PROVIDER" --no-interaction
fi
ln -s "$release" "$root/next-$1"
mv -Tf "$root/next-$1" "$root/current"
php artisan queue:restart
