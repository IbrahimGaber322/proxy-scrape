#!/usr/bin/env sh
set -e

cd /var/www/html

# Ensure vendor exists; install if missing or outdated
if [ ! -d vendor ]; then
  composer install --no-interaction --prefer-dist --no-progress
else
  composer dump-autoload --optimize
fi

# Laravel permissions (in case of fresh volume)
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache || true
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R 775 storage bootstrap/cache || true

# Clear and warm caches for quick reloads
php artisan config:clear || true
php artisan route:clear || true
php artisan view:clear || true

# Try to run migrations quietly (ok if DB not ready yet)
php artisan migrate --force --quiet || true

# Start php-fpm and nginx
php-fpm -D
nginx -g 'daemon off;'


