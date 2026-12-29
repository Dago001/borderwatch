# BORDERWATCH Load & Stress Benchmarking (`EXT-05`)

This directory provides a reproducible [k6](https://k6.io/) load-testing suite (`k6-staging-benchmark.js`) for establishing verified latency (`p95`/`p99`) and concurrency baselines on target staging or agency hardware.

> **Important:** Run ONLY against a dedicated staging environment seeded with synthetic data (`PilotAcceptanceSeeder`). Never run load tests against production or live government databases.

## Prerequisites
- Install `k6` (`https://grafana.com/docs/k6/latest/set-up/install-k6/`) or run via Docker (`grafana/k6`).
- Ensure the staging MySQL 8.4 LTS, Redis, Laravel API, and queue worker are running with `APP_DEBUG=false`.

## Running a Benchmark
```bash
k6 run \
  -e TARGET_URL=https://staging.borderwatch.example \
  -e OFFICER_EMAIL=officer.north@pilot.test \
  -e OFFICER_PASSWORD="<STAGING_SYNTHETIC_PASSWORD>" \
  -e VUS=25 \
  -e HOLD=3m \
  --summary-export=k6-summary.json \
  infra/loadtest/k6-staging-benchmark.js
```

## Recording Benchmark Evidence
For formal pilot readiness (`EXT-05`), record the following alongside `k6-summary.json`:
1. Host hardware specs (CPU cores, RAM, disk IOPS, MySQL `innodb_buffer_pool_size`, PHP-FPM `pm.max_children`).
2. Virtual user count (`VUS`), duration, and total requests/sec (`http_reqs`).
3. Observed `p95` and `p99` latencies for `bw_incident_read_ms`, `bw_incident_write_ms`, and `bw_geospatial_ms`.
4. Error rate (`bw_error_rate`) and MySQL slow-query log observations.
