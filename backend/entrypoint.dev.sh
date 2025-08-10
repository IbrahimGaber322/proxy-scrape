#!/usr/bin/env sh
set -e

cd /var/www/html

echo "[dev-entrypoint] Starting..."

# Always run composer install (idempotent) with scripts disabled to avoid artisan during setup
install_ok=0
echo "[dev-entrypoint] Ensuring Composer dependencies..."
for i in 1 2 3; do
  if composer install --no-interaction --prefer-dist --no-progress --no-plugins --no-scripts; then
    install_ok=1
    break
  fi
  echo "[dev-entrypoint] Composer install attempt $i failed; retrying in 5s..."
  sleep 5
done

# Laravel permissions (in case of fresh volume)
mkdir -p storage/framework/{cache,sessions,views} storage/logs bootstrap/cache || true
chown -R www-data:www-data storage bootstrap/cache || true
chmod -R 775 storage bootstrap/cache || true

# Clear and warm caches for quick reloads
if [ -f vendor/autoload.php ] && [ "$install_ok" = "1" ]; then
  php artisan config:clear || true
  php artisan route:clear || true
  php artisan view:clear || true
  # Try to run migrations quietly (ok if DB not ready yet)
  php artisan migrate --force --quiet || true
else
  echo "[dev-entrypoint] Skipping artisan commands because vendor/autoload.php is missing."
fi

# Start services
echo "[dev-entrypoint] Starting php-fpm..."
php-fpm -D || {
  echo "[dev-entrypoint] php-fpm failed to start" >&2
  exit 1
}

echo "[dev-entrypoint] Starting nginx..."
exec nginx -g 'daemon off;'

# Start php-fpm and nginx
php-fpm -D
nginx -g 'daemon off;'


