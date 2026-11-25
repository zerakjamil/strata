# Interactive Demo & Verification Server

## Overview
Containerized verification runtime and side-by-side comparative HTTP servers. Provides persistent in-process worker loops on Port 8001 (Strata) and Port 8002 (PostgreSQL baseline) for live latency benchmarking and API exploration.

## Interface
- `strata-server.php`: Persistent Octane-style worker listening on Port 8001 serving sub-millisecond search requests.
  - `StrataHttpHandler::handle(string $method, string $uri, array $queryParams = [], ?string $rawBody = null): void`
- `postgres-server.php`: PostgreSQL GIN baseline server listening on Port 8002 for comparative benchmarking.
- Subdirectories:
  - `hoppscotch`: Pre-configured request collections for Hoppscotch, Postman, and OpenAPI 3.0.

## Invariants
- `strata-server.php` maintains open binary segment file descriptors across request cycles to simulate persistent application workers.
- Returns `X-Execution-Time-Ms` response headers on all requests.

## Side Effects
- Listens on TCP sockets (ports 8001 and 8002 inside containers).
- Connects to PostgreSQL database on port 5432.

## Verification
- Run: `curl -s http://localhost:8001/api/health`
