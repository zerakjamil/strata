# Concurrency Benchmarks

## Overview
High-concurrency load testing harnesses built on Grafana k6. Evaluates sustained throughput, latency percentiles ($p50, p90, p95$), and error rates under multi-virtual-user saturation (50 concurrent clients) comparing Strata's persistent worker loop against PostgreSQL GIN baseline.

## Interface
- `k6_strata.js`: 50-VU k6 saturation script executing concurrent requests against Strata on Port 8001.
- `k6_postgres.js`: 50-VU k6 saturation script executing concurrent requests against PostgreSQL GIN baseline on Port 8002.

## Invariants
- Each scenario runs for a 10-second saturation duration with 30-50 concurrent virtual users.
- Asserts HTTP 200 response codes and non-empty hit payloads on every request.

## Side Effects
- Emits high-frequency HTTP requests to `localhost:8001` and `localhost:8002`.

## Verification
- Run: `k6 run --duration 5s --vus 10 benchmarks/k6_strata.js`
