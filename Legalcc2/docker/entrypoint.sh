#!/bin/sh
set -eu

php -r '
$host = getenv("DB_HOST") ?: "mysql";
$port = getenv("DB_PORT") ?: "3306";
$user = getenv("DB_USERNAME") ?: "legalcloud";
$pass = getenv("DB_PASSWORD") ?: "";
for ($i = 0; $i < 40; $i++) {
    try {
        new PDO("mysql:host={$host};port={$port}", $user, $pass);
        exit(0);
    } catch (Throwable $e) {
        sleep(1);
    }
}
fwrite(STDERR, "MySQL no respondio.\n");
exit(1);
'

if [ -z "${APP_KEY:-}" ]; then
    php artisan key:generate --force
fi

if [ "${LEGALCLOUD_MIGRATE:-1}" = "1" ]; then
    php artisan migrate --force
fi

exec "$@"
