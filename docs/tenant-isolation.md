# BORDERWATCH — Tenant Isolation Design

**Document Version:** 0.1.0 (Stage 2 Foundation)

---

## 1. Organisational Hierarchy

BORDERWATCH supports configurable national institutional structures without hardcoding any country's administrative layout:

```mermaid
flowchart TD
    P["Platform"] --> C["Country (ISO 3166-1)"]
    C --> T["Tenant (Sovereign / Agency Deployment Boundary)"]
    T --> O["OrgNode: Government Organisation (optional)"]
    O --> A["OrgNode: Agency"]
    A --> D["OrgNode: Department / Command"]
    D --> U["OrgNode: Operational Unit / Border Post"]
    U --> M["User Membership + Role + Scope"]
```

- `org_nodes` uses a flexible parent-child hierarchy with tenant-defined node types (e.g., `organisation`, `agency`, `department`, `command`, `unit`, `border_post`) so each country configures its own structure.
- The **Tenant (`tenants.id`)** is the primary hard security isolation boundary.

---

## 2. Multi-Layer Isolation Controls

| Layer | Enforcement Mechanism |
|---|---|
| **Authentication** | Every session/token is bound to a verified user and an explicitly authorised active membership (`tenant_id`). Suspended or deleted users are immediately invalidated. |
| **Tenant Context Resolution** | Middleware resolves `TenantContext` strictly from the authenticated user's authorised membership (never blindly trusting request body/query `tenant_id`). If a request supplies a tenant header/slug, it is verified against active memberships and rejected with `403` on mismatch. |
| **Authorisation (RBAC + ABAC)** | Backend Laravel Policies verify `(user.tenant_id === resource.tenant_id)`, role permissions, and organisational unit scope before any read/write/export. |
| **Database Layer** | Every tenant-owned table includes non-nullable `tenant_id` indexed first in composite keys, with composite foreign keys `(tenant_id, parent_id)` where applicable to make cross-tenant joins structurally impossible. Global Eloquent `TenantScope` fails closed when `TenantContext` is missing in HTTP/job execution. |
| **File / Evidence Storage** | Private object keys are prefixed with `tenants/{tenant_uuid}/...`. Download endpoints verify tenant ownership + permission before streaming or issuing short-lived signed URLs. |
| **Background Jobs & Queues** | Every queued job serialises `tenant_id` and restores `TenantContext` at execution start; jobs fail closed if tenant context is absent or suspended. |
| **Search, Dashboards & Exports** | All aggregations, spatial queries, and CSV/JSON/PDF exports mandate an explicit `tenant_id` predicate and strip restricted fields for lower-privilege roles. |
| **Analytics** | Python analytical jobs receive only single-tenant snapshots; no cross-tenant joins, shared models, or cross-border telemetry occur. |
| **Audit Logs** | Every audit event records `tenant_id` and `actor_id`; tenant auditors can view only their own tenant's audit stream. |
| **Backups & Restoration** | Dedicated deployments use per-country databases and encryption keys. Shared deployments support per-tenant logical export and full encrypted point-in-time recovery. |

---

## 3. Platform Operator Boundary (Least Privilege)

- A `Platform Operator` manages tenant provisioning, health, and system availability, **not** tenant intelligence or evidence.
- Platform Operators have **zero default read access** to `incidents`, `community_submissions`, `evidence_items`, or `community_reporters`.
- Emergency or support ("break-glass") access requires explicit tenant authorisation, a documented reason, a strict time-to-live (TTL), and immutable audit logging visible to the tenant's Auditor.

---

## 4. Verification Requirements

Automated security tests (Stages 4 and 10) must prove:
1. Authenticated user in Tenant A receives `403` or `404` when requesting Tenant B's incidents, community submissions, evidence, dashboards, exports, or audit logs.
2. Tampering with `tenant_id` in request payloads, query params, or headers cannot bypass tenant scope or reassign record ownership.
3. Queued jobs, search queries, and analytical runs never leak records across tenants.
