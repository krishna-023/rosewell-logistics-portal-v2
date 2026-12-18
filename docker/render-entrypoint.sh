
#!/bin/sh
set -eu

# Use Render's assigned port
PORT="${PORT:-10000}"

sed -i "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
sed -i "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf

cd /var/www/html
# Clear Laravel cached configuration and routes
php artisan config:clear
php artisan route:clear

echo "Laravel configuration and routes cleared."

# Create Laravel storage directories
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    storage/app/google \
    storage/app/private/messages \
    bootstrap/cache

# Create/prepare the configured private message attachment directory.
ATTACHMENTS_ROOT="${MESSAGING_ATTACHMENTS_ROOT:-/var/www/html/storage/app/private/messages}"
mkdir -p "$ATTACHMENTS_ROOT"

# Load Google service account credentials when configured
if [ -n "${GOOGLE_SHEETS_CREDENTIALS_BASE64:-}" ]; then
    printf '%s' "$GOOGLE_SHEETS_CREDENTIALS_BASE64" \
        | base64 -d > storage/app/google/service-account.json
    chmod 600 storage/app/google/service-account.json
fi

# Set Laravel permissions
chown -R www-data:www-data storage bootstrap/cache
chown -R www-data:www-data "$ATTACHMENTS_ROOT"

# Prepare production application
php artisan config:clear

# Run database migrations
php artisan migrate --force

# Seeding is opt-in. This service may share a production database with another website.
# Set RUN_DATABASE_SEEDER=true only when you intentionally need to provision an initial admin.
if [ "${RUN_DATABASE_SEEDER:-false}" = "true" ]; then
    php artisan db:seed --force
fi

# Cache compiled Blade views
php artisan view:cache

# Start Apache
exec apache2-foreground
