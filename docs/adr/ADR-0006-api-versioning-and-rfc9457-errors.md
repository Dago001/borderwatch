# ADR-0006: Versioned REST API (`/api/v1`) and RFC 9457 Problem Details

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
Web, Flutter mobile, and future authorised government integrations require stable, predictable, machine-readable API contracts with consistent error handling and security controls.

## Decision
1. Namespace all REST endpoints under `/api/v1/` and maintain an OpenAPI 3.1 specification in `docs/api/openapi.yaml`.
2. Use explicit API Resource DTOs/serializers—never expose raw Eloquent models or internal database columns directly.
3. Return errors in **RFC 9457 Problem Details** (`application/problem+json`) with `type`, `title`, `status`, `detail`, `instance`, `correlation_id`, and optional field-level `errors`.
4. Standardise cursor/page pagination, allowlisted sorting/filtering, `X-Correlation-Id` request tracing, `Idempotency-Key` support on mutating sync endpoints, and per-route rate limiting.

## Consequences
- **Positive:** Consistent error handling across web and Flutter clients, simplified integration documentation, and reduced risk of excessive data exposure.
- **Negative / Mitigation:** Slight boilerplate for explicit DTOs/Resources; rewarded by stronger security boundaries and backward-compatible API evolution.
