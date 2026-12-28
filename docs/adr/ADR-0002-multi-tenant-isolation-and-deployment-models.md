# ADR-0002: Multi-Tenant Isolation Strategy and Sovereign Deployment Models

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
BORDERWATCH is an international platform serving independent government agencies across countries with strict data sovereignty and legal residency rules. Shared logical tenancy alone is insufficient for high-sensitivity sovereign deployments, yet the platform must still support multi-tenant deployments where approved.

## Decision
1. Support three deployment models from the same codebase:
   - **Model A (Shared Platform):** Single cluster with defence-in-depth logical isolation (`tenant_id` on every tenant-owned table, composite foreign keys `(tenant_id, id)`, central `TenantContext` derived exclusively from authenticated membership, per-tenant object storage prefixes, tenant-scoped queue payloads, and automated cross-tenant isolation tests).
   - **Model B (Dedicated Country Deployment):** Dedicated application, MySQL 8.4 database, evidence bucket/storage, and encryption keys per country.
   - **Model C (Private / Government-Hosted):** Containerised deployment inside a government data centre or sovereign private cloud with zero external data egress.
2. Never accept `tenant_id` from untrusted request bodies or query strings to override the authenticated user's authorised tenant membership.
3. Prohibit automatic cross-border data replication or shared intelligence databases.
4. Restrict Platform Operators from automatic access to tenant intelligence/evidence; privileged support access must be explicitly authorised, time-limited, and logged.

## Consequences
- **Positive:** Meets both pilot/multi-agency needs and strict national data sovereignty requirements without forking the codebase.
- **Negative / Mitigation:** Requires disciplined tenant-context propagation into queues, exports, search, and analytics; enforced via mandatory automated security tests.
