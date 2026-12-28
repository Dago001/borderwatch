# ADR-0001: Laravel Modular Monolith and Monorepo Structure

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
BORDERWATCH spans four runtime surfaces (Laravel backend API, Next.js web application, Flutter mobile application, and Python analytical service) and 12 backend domains. Premature microservices would add distributed-transaction complexity, operational overhead, and deployment fragility for government data-centre installations.

## Decision
1. Organize the repository as a single monorepo with top-level directories: `backend/`, `web/`, `mobile/`, `analytics/`, `infra/`, and `docs/`.
2. Structure `backend/` as a **Laravel modular monolith** with explicit domain modules under `app/Modules/<Domain>/` (Iam, Tenancy, Incidents, Community, Evidence, Sync, Workflow, Geospatial, Analytics, Notifications, Audit, Lifecycle).
3. Enforce clean service interfaces between modules so high-isolation or high-scale domains (such as Evidence processing or Analytics) can be extracted later without rewriting core business logic.

## Consequences
- **Positive:** Atomic ACID transactions in MySQL across incidents, audit logs, and workflow actions; simpler sovereign/on-premise deployment; unified CI/CD and schema governance.
- **Negative / Mitigation:** Requires strict module-boundary code review and static analysis so domain modules do not couple tightly via direct cross-module model writes.
