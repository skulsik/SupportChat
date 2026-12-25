#!/usr/bin/env bash

set -u

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT" || exit 1

CLIENT="frontend/scripts/realtime-reconnect-client.cjs"
LOG="/tmp/supportchat-reconnect-test.log"

cleanup() {
    echo
    echo "Лог теста: $LOG"
}
trap cleanup EXIT

echo "=== SupportChat: полный тест Reverb reconnect ==="

if ! docker compose ps --status running --services | grep -qx frontend; then
    echo "ERROR: frontend не запущен"
    exit 1
fi

if ! docker compose exec -T frontend node -e "require('ws')" >/dev/null 2>&1; then
    echo "ERROR: пакет ws не найден в frontend-контейнере"
    echo "Проверьте зависимости frontend."
    exit 1
fi

: > "$LOG"

echo "[1/6] Запускаем тестовый клиент..."

docker compose exec -T -d frontend sh -lc \
    "node /app/scripts/realtime-reconnect-client.cjs > /tmp/realtime-reconnect-client.log 2>&1"

echo "[2/6] Ожидаем первичную авторизацию приватного канала..."

READY=0

for i in $(seq 1 40); do
    OUTPUT="$(docker compose exec -T frontend cat /tmp/realtime-reconnect-client.log 2>/dev/null || true)"
    echo "$OUTPUT" > "$LOG"

    if echo "$OUTPUT" | grep -q 'READY_FOR_RESTART'; then
        READY=1
        break
    fi

    if echo "$OUTPUT" | grep -q '\[FAIL:'; then
        echo "$OUTPUT"
        echo "ОШИБКА: тест завершился до отключения Reverb"
        exit 1
    fi

    sleep 1
done

if [ "$READY" -ne 1 ]; then
    cat "$LOG"
    echo "ERROR: клиент не достиг READY_FOR_RESTART"
    exit 1
fi

echo "[3/6] Останавливаем Reverb..."
docker compose stop reverb || exit 1

sleep 3

echo "[4/6] Запускаем Reverb..."
docker compose start reverb || exit 1

echo "[5/6] Ожидаем повторного подключения и проверки API..."

DONE=0

for i in $(seq 1 60); do
    OUTPUT="$(docker compose exec -T frontend cat /tmp/realtime-reconnect-client.log 2>/dev/null || true)"
    echo "$OUTPUT" > "$LOG"

    if echo "$OUTPUT" | grep -q '\[SUCCESS\]'; then
        DONE=1
        break
    fi

    if echo "$OUTPUT" | grep -q '\[FAIL:'; then
        break
    fi

    sleep 1
done

echo
echo "================ РЕЗУЛЬТАТ ТЕСТА ================"
cat "$LOG"

if [ "$DONE" -eq 1 ]; then
    echo
    echo "PASS: вся цепочка прошла успешно."
    exit 0
fi

echo
echo "FAIL: тест не прошёл. Смотри первый маркер [FAIL:...] выше."
echo
echo "Последние ошибки Laravel:"
docker compose exec -T backend sh -lc \
    "tail -n 80 storage/logs/laravel.log 2>/dev/null" || true

exit 1
