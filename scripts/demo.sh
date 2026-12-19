#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."
[[ -f public/build/manifest.json && ! -e public/hot ]] || { echo 'Stop Vite and run npm run build first.'; exit 1; }
umask 077
dir=$(mktemp -d "${TMPDIR:-/tmp}/duerecover.XXXXXXXX")
trap 'unlink "$dir/demo.sqlite" 2>/dev/null || true; rmdir "$dir" 2>/dev/null || true' EXIT
export APP_ENV=demo APP_DEBUG=false APP_URL=http://127.0.0.1:8176 APP_CONFIG_CACHE="$dir/config.php" APP_ROUTES_CACHE="$dir/routes.php"
export APP_KEY="base64:$(php -r 'echo base64_encode(random_bytes(32));')" DEMO_PASSWORD="$(php -r 'echo bin2hex(random_bytes(12));')"
export DB_URL='' DB_CONNECTION=sqlite DB_DATABASE="$dir/demo.sqlite" SESSION_DRIVER=database SESSION_COOKIE=duerecover_demo SESSION_SECURE_COOKIE=false CACHE_STORE=database QUEUE_CONNECTION=database
export INVOICE_WORKSPACE_ID='' INVOICE_STRIPE_SECRET='' INVOICE_STRIPE_WEBHOOK_SECRET='' INVOICE_RAZORPAY_KEY_SECRET='' INVOICE_RAZORPAY_WEBHOOK_SECRET=''
export ACCOUNTING_WORKSPACE_ID='' QBO_REFRESH_TOKEN='' XERO_REFRESH_TOKEN='' ZOHO_REFRESH_TOKEN=''
export CLIENT_PORTAL_DOMAINS='' VOICE_WORKSPACE_ID='' TWILIO_ACCOUNT_SID='' TWILIO_AUTH_TOKEN='' TWILIO_VOICE_FROM=''
export INBOX_WORKSPACE_ID='' WHATSAPP_APP_SECRET='' WHATSAPP_VERIFY_TOKEN='' POSTMARK_API_KEY='' REMINDER_POSTMARK_API=false
export MAIL_MAILER=array OPENAI_API_KEY='' SUPER_ADMIN_IDS='' STRIPE_SECRET='' STRIPE_WEBHOOK_SECRET='' RAZORPAY_KEY_SECRET='' RAZORPAY_WEBHOOK_SECRET='' WHATSAPP_TOKEN='' REMINDER_EMAIL_LIVE=false REMINDER_WHATSAPP_LIVE=false
touch "$DB_DATABASE"
php artisan migrate -n
php artisan db:seed --class=ChallengeDemoSeeder -n
echo "$APP_URL  mira@example.test  $DEMO_PASSWORD"
php artisan serve --host=127.0.0.1 --port=8176 --tries=1 --no-reload
