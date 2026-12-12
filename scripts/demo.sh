#!/bin/sh
# Local demo with persistent, isolated application data. Run from any directory.
set -eu
umask 077
cd "$(dirname "$0")/.."
demo="$PWD/storage/app/demo"
mkdir -p "$demo/app/private" "$demo/framework/views" "$demo/framework/cache" "$demo/framework/sessions" "$demo/logs"
export LARAVEL_STORAGE_PATH="$demo" APP_CONFIG_CACHE="$demo/config.php"
export DB_CONNECTION=sqlite DB_DATABASE="$demo/wellpoint.sqlite" DB_URL='' DB_FOREIGN_KEYS=true
export SESSION_DRIVER=database SESSION_CONNECTION=sqlite SESSION_COOKIE=wellpoint_demo SESSION_SECURE_COOKIE=false SESSION_DOMAIN=null
export APP_URL=http://127.0.0.1:8294 APP_DEBUG=false CACHE_STORE=array QUEUE_CONNECTION=sync MAIL_MAILER=array
export FMS_SUPER_ADMIN_PASSWORD='' FMS_EVIDENCE_RETENTION_DAYS='' VAPID_PUBLIC_KEY='' VAPID_PRIVATE_KEY=''
export PLAN_AI_ASSISTED_PROJECT_ENABLED=false PLAN_AI_ASSISTED_PROJECT_API_KEY=''
if [ ! -s "$demo/app.key" ]; then
    php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$demo/app.key"
fi
export APP_KEY="$(cat "$demo/app.key")"
touch "$DB_DATABASE"
php artisan migrate --no-interaction
php artisan db:seed --class=DemoSeeder --no-interaction
exec php artisan serve --host=127.0.0.1 --port=8294 --no-reload
