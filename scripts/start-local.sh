#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
ENGINE_DIR="$ROOT_DIR/engine"
ENGINE_VENV="$ENGINE_DIR/.venv/bin"
LARAVEL_PID=""
ENGINE_PID=""
QUEUE_PID=""
SCHEDULER_PID=""

cleanup() {
    for pid in "$LARAVEL_PID" "$ENGINE_PID" "$QUEUE_PID" "$SCHEDULER_PID"; do
        if [ -n "$pid" ] && kill -0 "$pid" 2>/dev/null; then
            kill "$pid" 2>/dev/null || true
        fi
    done
}

trap cleanup EXIT INT TERM

if [ ! -x "$ENGINE_VENV/uvicorn" ]; then
    echo "Missing engine/.venv. Create it with: python3 -m venv engine/.venv && engine/.venv/bin/pip install -r engine/requirements.txt" >&2
    exit 1
fi

if [ ! -f "$ENGINE_DIR/.env" ]; then
    echo "Missing engine/.env. Copy engine/.env.example and set SAVECLIPP_API_SECRET first." >&2
    exit 1
fi

mkdir -p "$ROOT_DIR/storage/logs"
export QUEUE_CONNECTION=database

(cd "$ROOT_DIR" && php artisan serve --host=127.0.0.1 --port="${LARAVEL_PORT:-8000}") > "$ROOT_DIR/storage/logs/laravel-server.log" 2>&1 &
LARAVEL_PID=$!
(cd "$ENGINE_DIR" && "$ENGINE_VENV/uvicorn" app.main:app --host=127.0.0.1 --port="${ENGINE_PORT:-8090}") > "$ROOT_DIR/storage/logs/saveclipp-engine.log" 2>&1 &
ENGINE_PID=$!
(cd "$ROOT_DIR" && php artisan queue:work database --queue=media-tools,downloads --sleep=1 --tries=3 --timeout=3600 --backoff=10,30,60) > "$ROOT_DIR/storage/logs/queue-worker.log" 2>&1 &
QUEUE_PID=$!
(cd "$ROOT_DIR" && php artisan schedule:work) > "$ROOT_DIR/storage/logs/scheduler.log" 2>&1 &
SCHEDULER_PID=$!

echo "Laravel: http://127.0.0.1:${LARAVEL_PORT:-8000}"
echo "SaveClipp Engine: http://127.0.0.1:${ENGINE_PORT:-8090}"
echo "Press Ctrl-C to stop all local services."

while true; do
    sleep 1
done
