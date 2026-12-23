#!/bin/sh
# Waits for PostgreSQL, applies the migrations, loads the demo data once, then starts the server.
set -e

if [ "$1" = 'frankenphp' ]; then
    tries=0
    until php bin/console dbal:run-sql -q 'SELECT 1' >/dev/null 2>&1; do
        tries=$((tries + 1))
        if [ "$tries" -ge 60 ]; then
            echo 'PostgreSQL did not answer within 60 seconds.' >&2
            exit 1
        fi
        sleep 1
    done

    php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration
    php bin/console app:seed-demo
fi

exec docker-php-entrypoint "$@"
