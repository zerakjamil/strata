#!/usr/bin/env bash
set -e

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

echo "=== Starting Both Separate Laravel Apps ==="

# Stop any previous processes on ports 8001 and 8002
lsof -ti:8001 | xargs kill -9 2>/dev/null || true
lsof -ti:8002 | xargs kill -9 2>/dev/null || true
rm -f /tmp/laravel_with_strata.pid /tmp/laravel_without_strata.pid

# 1. Start Laravel WITH Strata on Port 8001
echo "[1/2] Starting apps/laravel-with-strata on http://localhost:8001..."
(cd "$DIR/laravel-with-strata" && nohup php artisan serve --host=127.0.0.1 --port=8001 --no-reload </dev/null > /tmp/laravel_with_strata.log 2>&1 & echo $! > /tmp/laravel_with_strata.pid)

# 2. Start Laravel WITHOUT Strata on Port 8002
echo "[2/2] Starting apps/laravel-without-strata on http://localhost:8002..."
(cd "$DIR/laravel-without-strata" && nohup php artisan serve --host=127.0.0.1 --port=8002 --no-reload </dev/null > /tmp/laravel_without_strata.log 2>&1 & echo $! > /tmp/laravel_without_strata.pid)

sleep 2

echo ""
echo "=== Verifying Health Endpoints ==="
echo "Port 8001 (With Strata)    : $(curl -s http://localhost:8001/api/health)"
echo "Port 8002 (Without Strata) : $(curl -s http://localhost:8002/api/health)"
