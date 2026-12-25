#!/bin/sh

set -eu

USER_COUNT="$(php -r '
require "vendor/autoload.php";

$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo Illuminate\Support\Facades\DB::table("users")->count();
')"

case "$USER_COUNT" in
    ''|*[!0-9]*)
        echo "[init] ERROR: Cannot determine users count."
        exit 1
        ;;
esac

if [ "$USER_COUNT" -eq 0 ]; then
    echo "[init] Empty database detected. Creating demo data..."
    php artisan db:seed --force
else
    echo "[init] Existing users detected ($USER_COUNT). Skipping demo seeding."
fi
