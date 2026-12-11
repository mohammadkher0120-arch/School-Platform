#!/bin/sh
# Container start: clean the environment, prepare Laravel, migrate, then run Apache with the queue worker and the
# scheduler beside it (the free Render tier has no separate worker service). Secrets are never printed.
set -eu

cd /var/www/html

# 1. A value pasted into a dashboard often carries a trailing space, CR or LF. Trim every variable that must be exact.
trim_var() {
    name="$1"
    eval "value=\${$name:-}"
    [ -n "$value" ] || return 0
    cleaned=$(printf '%s' "$value" | tr -d '\r\n' | sed -e 's/^[[:space:]]*//' -e 's/[[:space:]]*$//')
    export "$name=$cleaned"
}
for name in APP_KEY APP_URL APP_ENV DB_URL DB_HOST DB_PORT DB_DATABASE DB_USERNAME DB_PASSWORD DB_SSLMODE \
    AWS_ENDPOINT AWS_URL AWS_BUCKET AWS_DEFAULT_REGION AWS_ACCESS_KEY_ID AWS_SECRET_ACCESS_KEY AWS_USE_PATH_STYLE_ENDPOINT \
    INSTITUTE_ADMIN_NAME INSTITUTE_ADMIN_EMAIL INSTITUTE_ADMIN_PASSWORD INSTITUTE_TIMEZONE PORT; do
    trim_var "$name"
done

# 2. Production defaults for anything the Blueprint did not set.
: "${PORT:=10000}"
: "${APP_ENV:=production}"
: "${APP_DEBUG:=false}"
: "${LOG_CHANNEL:=stderr}"
: "${TRUSTED_PROXIES:=*}"
: "${SESSION_SECURE_COOKIE:=true}"
: "${DB_CONNECTION:=pgsql}"
: "${DB_SSLMODE:=require}"
export PORT APP_ENV APP_DEBUG LOG_CHANNEL TRUSTED_PROXIES SESSION_SECURE_COOKIE DB_CONNECTION DB_SSLMODE

if [ -z "${APP_KEY:-}" ]; then
    echo "APP_KEY is not set. Generate one (php artisan key:generate --show) and set it in the service environment." >&2
    exit 1
fi
if [ -z "${DB_URL:-}" ] && [ -z "${DB_HOST:-}" ]; then
    echo "DB_URL is not set. Paste the Neon connection string into the service environment." >&2
    exit 1
fi

# 3. Directories Laravel writes to (the image has them; a mounted or rebuilt volume may not).
mkdir -p resources/views storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache

# 4. Apache listens on the port the platform assigns.
sed -ri "s/^Listen .*/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/*.conf

artisan() { runuser -u www-data -- php artisan "$@"; }

# 5. Clear stale caches, then migrate. Neon may be waking from idle, so give the first connection a few tries.
artisan config:clear >/dev/null 2>&1 || true
artisan package:discover --ansi >/dev/null
attempt=1
until artisan migrate --force --no-interaction; do
    if [ "$attempt" -ge 5 ]; then
        echo "The database migration failed after $attempt attempts." >&2
        exit 1
    fi
    attempt=$((attempt + 1))
    echo "Database not ready; retrying in 10 s ($attempt/5)." >&2
    sleep 10
done
artisan institute:sync-permissions --no-interaction
artisan institute:provision-admin-from-env --no-interaction || echo "First administrator was not provisioned; see the message above." >&2

# 6. Cache configuration, routes and views.
artisan config:cache
artisan route:cache
artisan view:cache

# 7. Background work beside Apache: the queue worker and the once-a-minute scheduler. Both restart if they stop.
(
    while true; do
        artisan queue:work --tries=3 --sleep=5 --max-time=1800 --memory=96 || true
        sleep 2
    done
) &
(
    while true; do
        artisan schedule:run --no-interaction >/dev/null 2>&1 || true
        sleep 60
    done
) &

exec apache2-foreground
