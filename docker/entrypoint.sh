#!/bin/sh
set -eu

if [ "${1:-}" = "apache2-foreground" ]; then
    echo "Applying pending database migrations..."
    php bin/migrate.php

    seed_marker="${STORAGE_PATH:-/var/www/wms/storage}/.initial-seed-complete"
    if [ ! -f "$seed_marker" ]; then
        admin_password="${SEED_ADMIN_PASSWORD:-}"
        if [ -z "${SEED_ADMIN_EMAIL:-}" ] || [ "${#admin_password}" -lt 10 ]; then
            echo "Set SEED_ADMIN_EMAIL and a SEED_ADMIN_PASSWORD of at least 10 characters in .env.docker before first start." >&2
            exit 1
        fi
        echo "Seeding initial data and creating the first administrator..."
        php bin/seed.php
        mkdir -p "$(dirname "$seed_marker")"
        touch "$seed_marker"
    fi
fi

exec "$@"
