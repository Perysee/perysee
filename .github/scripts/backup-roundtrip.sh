#!/usr/bin/env bash
# Backs up, changes and restores the CI database with each dump method, then compares. Destroys the content of the
# database it is given: it only runs against perysee_test.
set -euo pipefail

[[ "${APP_ENV:-}" == 'testing' && "${DB_DATABASE:-}" == 'perysee_test' ]] || { echo 'Only for the perysee_test database.' >&2; exit 1; }

workspace="$(mktemp -d)"
trap 'rm -rf -- "$workspace"' EXIT

# Prints what a PHP expression returns inside the application.
value() {
    php artisan tinker --execute="echo $1;"
}

php artisan migrate:fresh --force
php artisan tinker --execute="DB::table('analytics_state')->insert(['name' => 'marker', 'value' => json_encode('before'), 'updated_at' => now()]);"

for method in native php; do
    php artisan perysee:backup --dump="$method" --output="$workspace/$method.zip"
    php artisan tinker --execute="DB::table('analytics_state')->delete(); Schema::create('foreign_$method', fn (\$table) => \$table->id());"
    php artisan perysee:restore "$workspace/$method.zip" --yes --no-interaction
    result="$(value "json_encode([DB::table('analytics_state')->where('name', 'marker')->count(), Schema::hasTable('foreign_$method'), app()->isDownForMaintenance()])")"
    if [[ "$result" != *'[1,true,false]'* ]]; then
        echo "The $method round trip did not bring the database back: $result" >&2
        exit 1
    fi
    echo "Round trip with the $method dump: the data is back, a table of another application is untouched."
done
