#!/usr/bin/env sh
set -eu

PORT="${PORT:-80}"

# Bind Apache dynamically to Railway's injected PORT and ensure only mpm_prefork is loaded
rm -f /etc/apache2/mods-enabled/mpm_event.* /etc/apache2/mods-enabled/mpm_worker.*
sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

# Ensure runtime and mounted volume directories exist and are writable by Apache
mkdir -p storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache public/uploads
if [ -d /usr/local/share/seed-uploads ]; then
  cp -rn /usr/local/share/seed-uploads/. public/uploads/ || true
fi
chown -R www-data:www-data storage bootstrap/cache public/uploads

if [ ! -L public/storage ]; then
  php artisan storage:link || true
fi

if [ -n "${APP_KEY:-}" ]; then
  php artisan optimize
fi

exec apache2-foreground
