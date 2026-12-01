#!/usr/bin/env sh

set -eu

mkdir -p \
    storage/app/private \
    storage/app/public \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    public/uploads

chown -R www-data:www-data bootstrap/cache storage public/uploads

exec "$@"
