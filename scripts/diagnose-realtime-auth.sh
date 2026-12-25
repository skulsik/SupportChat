#!/usr/bin/env bash

set +e

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || exit 1

REPORT="/tmp/supportchat-diagnostics-$(date +%Y%m%d-%H%M%S).log"

exec > >(tee "$REPORT") 2>&1

section() {
    echo
    echo "================================================================"
    echo " $1"
    echo "================================================================"
}

run() {
    echo
    echo "+ $*"
    "$@"
    echo "EXIT CODE: $?"
}

section "1. PROJECT AND DOCKER"

echo "Project: $ROOT"
echo "Date: $(date -Is)"
echo "Docker: $(docker --version 2>&1)"
echo "Compose: $(docker compose version 2>&1)"

run docker compose ps -a

section "2. DOCKER HEALTH"

for service in mysql backend nginx frontend queue reverb scheduler backend-init; do
    echo
    echo "--- $service ---"
    docker compose ps "$service"
done

section "3. APPLICATION CONFIGURATION"

for service in backend queue reverb scheduler; do
    echo
    echo "--- $service ---"

    docker compose exec -T "$service" php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

        $key = (string) config("app.key");

        echo "APP_KEY_FINGERPRINT="
            . substr(hash("sha256", $key), 0, 16) . PHP_EOL;

        echo "APP_ENV=" . config("app.env") . PHP_EOL;
        echo "SESSION_DRIVER=" . config("session.driver") . PHP_EOL;
        echo "SESSION_COOKIE=" . config("session.cookie") . PHP_EOL;
        echo "SESSION_DOMAIN=" . (config("session.domain") ?? "null") . PHP_EOL;
        echo "SESSION_PATH=" . config("session.path") . PHP_EOL;
        echo "SESSION_SECURE=" . var_export(config("session.secure"), true) . PHP_EOL;
        echo "SANCTUM_GUARD=" . implode(",", config("sanctum.guard")) . PHP_EOL;
        echo "SANCTUM_STATEFUL=" . implode(",", config("sanctum.stateful")) . PHP_EOL;
        echo "CACHE_STORE=" . config("cache.default") . PHP_EOL;
        echo "QUEUE_CONNECTION=" . config("queue.default") . PHP_EOL;
        echo "BROADCAST_CONNECTION=" . config("broadcasting.default") . PHP_EOL;
    ' 2>&1

    echo "EXIT CODE: $?"
done

section "4. ENVIRONMENT FILE (SAFE FIELDS ONLY)"

if [ -f backend/.env ]; then
    grep -E '^(APP_ENV|APP_DEBUG|APP_URL|SESSION_DRIVER|SESSION_COOKIE|SESSION_DOMAIN|SESSION_PATH|SESSION_LIFETIME|SANCTUM_STATEFUL_DOMAINS|DB_CONNECTION|DB_HOST|DB_DATABASE|DB_USERNAME|CACHE_STORE|QUEUE_CONNECTION|BROADCAST_CONNECTION)=' backend/.env \
        | sed -E 's/(PASSWORD|SECRET|KEY)=.*/\1=[REDACTED]/'
else
    echo "ERROR: backend/.env not found"
fi

section "5. API ROUTES AND MIDDLEWARE"

docker compose exec -T backend php artisan route:list \
    --path=api \
    -v \
    --except-vendor 2>&1

echo
echo "--- Broadcasting auth route ---"

docker compose exec -T backend php artisan route:list \
    --path=broadcasting/auth \
    -v 2>&1

echo
echo "--- API middleware group ---"

docker compose exec -T backend php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    print_r(app("router")->getMiddlewareGroups()["api"] ?? []);
' 2>&1

section "6. SESSION DATABASE"

docker compose exec -T backend php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    try {
        $rows = DB::table("sessions")
            ->orderByDesc("last_activity")
            ->limit(20)
            ->get(["id", "user_id", "ip_address", "last_activity"]);

        foreach ($rows as $row) {
            echo json_encode([
                "session_id_hash" => substr(hash("sha256", $row->id), 0, 16),
                "user_id" => $row->user_id,
                "ip" => $row->ip_address,
                "last_activity" => date("Y-m-d H:i:s", $row->last_activity),
                "age_seconds" => time() - $row->last_activity,
            ], JSON_UNESCAPED_SLASHES) . PHP_EOL;
        }
    } catch (Throwable $e) {
        echo "SESSION DATABASE ERROR: " . get_class($e)
            . ": " . $e->getMessage() . PHP_EOL;
    }
' 2>&1

section "7. REQUIRED DATABASE TABLES"

docker compose exec -T backend php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    $tables = [
        "users",
        "sessions",
        "tickets",
        "ticket_messages",
        "outbox_events",
        "jobs",
        "failed_jobs",
        "cache",
        "cache_locks",
    ];

    foreach ($tables as $table) {
        try {
            $exists = Schema::hasTable($table);
            echo $table . ": " . ($exists ? "EXISTS" : "MISSING") . PHP_EOL;
        } catch (Throwable $e) {
            echo $table . ": ERROR " . $e->getMessage() . PHP_EOL;
        }
    }
' 2>&1

section "8. AUTHENTICATION AND SANCTUM CONFIGURATION"

echo "--- bootstrap/app.php ---"
sed -n '1,100p' backend/bootstrap/app.php

echo
echo "--- config/sanctum.php ---"
sed -n '1,110p' backend/config/sanctum.php

echo
echo "--- config/cors.php ---"
cat backend/config/cors.php

echo
echo "--- config/session.php relevant fields ---"
grep -n -A5 -B2 -E "'driver'|'cookie'|'domain'|'secure'|'same_site'|'lifetime'" \
    backend/config/session.php

section "9. INITIALIZATION SCRIPT"

sed -n '1,180p' backend/docker/entrypoint-init.sh

section "10. BACKEND LOGS"

echo "--- Recent authentication/session errors ---"

docker compose logs --since=30m backend 2>&1 \
    | grep -Ei 'unauthenticated|decrypt|decryptException|session|sanctum|csrf|exception|error' \
    | tail -n 100

echo
echo "--- Laravel log ---"

docker compose exec -T backend sh -lc '
    if [ -f storage/logs/laravel.log ]; then
        tail -n 150 storage/logs/laravel.log \
            | grep -Ei "unauthenticated|decrypt|session|sanctum|csrf|exception|error" \
            | tail -n 80
    else
        echo "No storage/logs/laravel.log"
    fi
' 2>&1

section "11. REVERB LOGS"

docker compose logs --since=30m reverb 2>&1 | tail -n 100

section "12. QUEUE AND SCHEDULER"

echo "--- Queue ---"
docker compose logs --since=30m queue 2>&1 | tail -n 60

echo
echo "--- Scheduler ---"
docker compose logs --since=30m scheduler 2>&1 | tail -n 60

section "13. HTTP ENDPOINT CHECKS"

for endpoint in \
    "http://localhost:8000/up" \
    "http://localhost:8000/sanctum/csrf-cookie" \
    "http://localhost:8000/api/user" \
    "http://localhost:8000/api/tickets" \
    "http://localhost:3000"; do

    echo
    echo "--- $endpoint ---"

    curl -sS \
        -o /dev/null \
        -w 'HTTP=%{http_code} TIME=%{time_total}s TYPE=%{content_type}\n' \
        "$endpoint" \
        2>&1

done

section "14. FRONTEND REALTIME IMPLEMENTATION"

for file in \
    frontend/composables/useRealtime.ts \
    frontend/composables/useApi.ts \
    frontend/composables/useAuth.ts \
    frontend/pages/tickets/index.vue \
    frontend/pages/tickets/'[id].vue'; do

    echo
    echo "--- $file ---"

    if [ -f "$file" ]; then
        grep -n -E \
            'customHandler|credentials|broadcasting/auth|onConnected|subscribeTo|loadTickets|refreshTicket|401|disconnect|connect|connection' \
            "$file" | head -n 100
    else
        echo "FILE NOT FOUND"
    fi
done

section "15. NGINX CONFIGURATION"

cat docker/nginx/default.conf 2>/dev/null || true

section "16. COMPOSE VALIDATION"

docker compose config -q
echo "Compose config exit code: $?"

section "17. FINAL REPORT"

echo "Diagnostic report: $REPORT"
echo "No application configuration or database records were modified."
echo "No containers were restarted."
echo
echo "END OF DIAGNOSTICS"
