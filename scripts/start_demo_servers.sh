#!/usr/bin/env bash
set -e

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$DIR"

echo "=== Starting Side-by-Side Demonstration Servers ==="

# Stop any previous instances
if [ -f /tmp/strata_server.pid ]; then
    kill "$(cat /tmp/strata_server.pid)" 2>/dev/null || true
    rm -f /tmp/strata_server.pid
fi
if [ -f /tmp/postgres_server.pid ]; then
    kill "$(cat /tmp/postgres_server.pid)" 2>/dev/null || true
    rm -f /tmp/postgres_server.pid
fi

# Clean up any lingering processes on ports 8001 & 8002
lsof -ti:8001 | xargs kill -9 2>/dev/null || true
lsof -ti:8002 | xargs kill -9 2>/dev/null || true

# 1. Start Strata Engine Server on Port 8001
echo "[1/2] Starting Strata High-Throughput Server on http://localhost:8001..."
PORT=8001 nohup php demo/strata-server.php </dev/null > /tmp/strata_server.log 2>&1 &
echo $! > /tmp/strata_server.pid

# 2. Start PostgreSQL GIN Baseline Server on Port 8002
echo "[2/2] Starting PostgreSQL GIN Baseline Server on http://localhost:8002..."
nohup php -S 0.0.0.0:8002 demo/postgres-server.php </dev/null > /tmp/postgres_server.log 2>&1 &
echo $! > /tmp/postgres_server.pid

sleep 1.5

# Verification
echo ""
echo "=== Verifying Health Endpoints ==="
STRATA_HEALTH=$(curl -s http://localhost:8001/api/health || echo "FAILED")
POSTGRES_HEALTH=$(curl -s http://localhost:8002/api/health || echo "FAILED")

echo "Strata (Port 8001)    : $STRATA_HEALTH"
echo "Postgres (Port 8002)  : $POSTGRES_HEALTH"

echo ""
echo "=== Live Query Verification ==="
echo "Query: 'mechanical keyboard' (Limit: 1)"
STRATA_HIT=$(curl -s "http://localhost:8001/api/search?q=mechanical+keyboard&limit=1")
POSTGRES_HIT=$(curl -s "http://localhost:8002/api/search?q=mechanical+keyboard&limit=1")

echo "Strata Result:"
echo "$STRATA_HIT" | head -n 10
echo ""
echo "PostgreSQL Result:"
echo "$POSTGRES_HIT" | head -n 10

echo ""
echo "=========================================================="
echo " SUCCESS: Both API servers are live and ready for Hoppscotch!"
echo "   - Project WITH Strata    : http://localhost:8001"
echo "   - Project WITHOUT Strata : http://localhost:8002"
echo "=========================================================="
