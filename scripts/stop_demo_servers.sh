#!/usr/bin/env bash
echo "=== Stopping Demo Servers ==="
if [ -f /tmp/strata_server.pid ]; then
    kill "$(cat /tmp/strata_server.pid)" 2>/dev/null || true
    rm -f /tmp/strata_server.pid
fi
if [ -f /tmp/postgres_server.pid ]; then
    kill "$(cat /tmp/postgres_server.pid)" 2>/dev/null || true
    rm -f /tmp/postgres_server.pid
fi
lsof -ti:8001 | xargs kill -9 2>/dev/null || true
lsof -ti:8002 | xargs kill -9 2>/dev/null || true
echo "Servers on 8001 and 8002 stopped."
