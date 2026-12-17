#!/usr/bin/env sh
set -e

cd /var/www/html

if [ ! -f .env ]; then
    cp .env.example .env
fi

php artisan key:generate --force --ansi || true

echo "Waiting for database..."
until php -r "
    \$h = getenv('DB_HOST') ?: '127.0.0.1';
    \$p = getenv('DB_PORT') ?: '5432';
    \$d = getenv('DB_DATABASE') ?: 'rag';
    \$u = getenv('DB_USERNAME') ?: 'rag';
    \$pw = getenv('DB_PASSWORD') ?: '';
    new PDO(\"pgsql:host=\$h;port=\$p;dbname=\$d\", \$u, \$pw);
" > /dev/null 2>&1; do
    sleep 1
done

php artisan migrate --force --ansi

php artisan queue:work redis --queue=ingestion --tries=3 --sleep=2 &

exec php artisan serve --host=0.0.0.0 --port=8000
