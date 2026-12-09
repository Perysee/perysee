#!/bin/sh
set -eu

cd "${PERYSEE_ROOT:-/var/www/perysee}"

# Runs a command as the web server user when the container starts as root, as is otherwise.
as_app() {
    if [ "$(id -u)" = "0" ]; then
        runuser -u www-data -- "$@"
    else
        "$@"
    fi
}

# Apply the migrations of a newer image to an instance that is already installed. A first start leaves the
# installation to `perysee:install`, which the installer runs once the database answers. Migrations are additive.
if [ "${PERYSEE_RUN_MIGRATIONS:-false}" = "true" ] \
    && [ -f storage/app/private/installation/installed ] \
    && [ "$(id -u)" = "0" ]; then
    runuser -u www-data -- php artisan migrate --force
fi

# Framework caches (ADR 014): the configuration comes from the environment of the container, so it is cached at
# every start of an installed instance, after the migrations. A failure leaves the instance uncached, never down.
if [ "${PERYSEE_FRAMEWORK_CACHES:-true}" = "true" ] && [ -f storage/app/private/installation/installed ]; then
    if ! { as_app php artisan config:cache --no-interaction >/dev/null && as_app php artisan view:cache --no-interaction >/dev/null; }; then
        echo "perysee: the framework caches could not be built; the instance runs without them." >&2
        as_app php artisan config:clear --no-interaction >/dev/null 2>&1 || true
        as_app php artisan view:clear --no-interaction >/dev/null 2>&1 || true
    fi
fi

exec "$@"
