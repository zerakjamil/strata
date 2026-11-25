#!/usr/bin/env bash
lsof -ti:8001 | xargs kill -9 2>/dev/null || true
lsof -ti:8002 | xargs kill -9 2>/dev/null || true
rm -f /tmp/laravel_with_strata.pid /tmp/laravel_without_strata.pid
echo "Stopped Laravel servers on ports 8001 and 8002."
