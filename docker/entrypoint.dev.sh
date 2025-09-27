#!/bin/bash

set -e

echo "🚀 Starting SSH Key Manager (Development)"

# Wait for database to be ready
echo "⏳ Waiting for database..."

# Extract database connection details from DATABASE_URL if available
if [ -n "$DATABASE_URL" ]; then
    DB_HOST=$(echo $DATABASE_URL | sed -n 's/.*@\([^:]*\):.*/\1/p')
    DB_USER=$(echo $DATABASE_URL | sed -n 's/.*:\/\/\([^:]*\):.*/\1/p')
    DB_PASS=$(echo $DATABASE_URL | sed -n 's/.*:\/\/[^:]*:\([^@]*\)@.*/\1/p')
    DB_NAME=$(echo $DATABASE_URL | sed -n 's/.*\/\([^?]*\).*/\1/p')
else
    DB_HOST="${DB_HOST:-mariadb-test}"
    DB_USER="${DB_USER:-ssh_test}"
    DB_PASS="${DB_PASSWORD:-ssh_test_password}"
    DB_NAME="${DB_NAME:-ssh_test}"
fi

echo "Testing connection to database: $DB_USER@$DB_HOST/$DB_NAME"

# Wait for database to accept connections
until mysql -h"$DB_HOST" -u"$DB_USER" -p"$DB_PASS" -e "SELECT 1;" "$DB_NAME" > /dev/null 2>&1; do
    echo "Database not ready, waiting..."
    sleep 3
done
echo "✅ Database is ready"

# Create database schema
echo "🔄 Creating database schema..."
php bin/console doctrine:schema:update --force

# Check if we need 😍to create the first unit
echo "🔍 Checking if initial setup is needed..."
if ! php bin/console doctrine:query:sql "SELECT COUNT(*) FROM units" | grep -q "1"; then
    echo "ℹ️  No units found. Database ready for first organization registration."
else
    echo "✅ Organization data already exists"
fi

# Install/update composer dependencies if needed (for development)
if [ "$APP_ENV" = "dev" ] || [ "$APP_ENV" = "test" ]; then
    echo "📦 Installing/updating composer dependencies..."
    composer install
fi

# Clear cache
echo "🧹 Clearing cache..."
php bin/console cache:clear

echo "🎉 SSH Key Manager ready!"

# Start the application
exec "$@"
