# BORDERWATCH — System Architecture

**Document Version:** 0.1.0 (Stage 2 Foundation)

---

## 1. Architectural Style

BORDERWATCH uses a **Laravel Modular Monolith** for its core transactional backend, paired with:
- A **Next.js (React + TypeScript)** web application for operational, administrative, and community reporting interfaces.
- A **Flutter (Dart)** offline-first mobile application with encrypted SQLite (`SQLCipher`) and platform secure key storage.
- An **isolated Python analytical service** decoupled from transactional request paths.
- **MySQL 8.4 LTS** (with MySQL Spatial `SRID 4326`) as the sole central relational and geospatial database.
- **Private object/file storage** (S3-compatible MinIO/object store or private filesystem) for digital evidence.

Every backend domain module has explicit code boundaries, service interfaces, and data ownership so individual domains can be extracted into separate services in the future without rewriting the product.

---

## 2. High-Level System Context

```mermaid
flowchart LR
    subgraph Clients
        MOB["Flutter Mobile App\n(Offline-First SQLCipher)"]
        WEB["Next.js Web App\n(Officer / Admin / Community)"]
    end

    subgraph Core["BORDERWATCH Core Backend (Laravel Modular Monolith)"]
        API["REST API /api/v1\n(Auth, Tenant Context, RBAC/ABAC)"]
        MODS["Domain Modules\n(IAM, Tenants, Incidents, Community,\nEvidence, Sync, Workflow, Geo, Audit)"]
        QUEUE["Queue Workers\n(Hashing, Derivatives, Notifications, Analytics Dispatch)"]
    end

    subgraph Data["Tenant-Isolated Data & Storage"]
        DB["MySQL 8.4 LTS\n(Transactional + Spatial SRID 4326)"]
        OBJ["Private Evidence Storage\n(Original + Derivatives, No Public URLs)"]
        CACHE["Redis / DB Queue\n(Rate Limits, Jobs)"]
    end

    subgraph Analytics["Isolated Analytical Service"]
        PY["Python Analytics Service\n(Duplicate/Related Detection, Trends,\nExplainable Indicators)"]
    end

    MOB -->|"HTTPS + Idempotency Keys"| API
    WEB -->|"HTTPS + CSRF/Token"| API
    API --> MODS
    MODS --> DB
    MODS --> OBJ
    MODS --> CACHE
    CACHE --> QUEUE
    QUEUE --> DB
    QUEUE --> OBJ
    QUEUE -->|"Tenant-Scoped Read Snapshot"| PY
```

---

## 3. Backend Domain Module Boundaries

All Laravel application code is organized under `backend/app/Modules/<Domain>/`:

| Module | Responsibilities | Primary Data Ownership |
|---|---|---|
| `Iam` | Authentication, MFA, sessions/devices, RBAC/ABAC, login throttling, OIDC hooks | `users`, `roles`, `permissions`, `memberships`, `user_sessions`, `mfa_credentials` |
| `Tenancy` | Countries, tenants, configurable org hierarchy (organisations, agencies, departments, units), themes, locales, residency settings | `countries`, `tenants`, `org_nodes`, `tenant_configs` |
| `Incidents` | Officer incident reporting, drafts, immutable revisions, categories, incident links | `incident_categories`, `incidents`, `incident_revisions`, `incident_relationships` |
| `Community` | Community reporter accounts/anonymous sessions, submissions, `UNVERIFIED` review queue, spam/abuse controls, safe status tracking | `community_reporters`, `community_submissions`, `community_submission_messages` |
| `Evidence` | Private upload intake, MIME/magic validation, original preservation, SHA-256 hashing, derivative generation, append-only custody events, signed short-lived downloads | `evidence_items`, `evidence_derivatives`, `evidence_hashes`, `evidence_custody_events` |
| `Sync` | Outbox/inbox ingestion, idempotency key deduplication, conflict detection, sync state tracking | `sync_idempotency_keys`, `sync_batches`, `sync_conflicts` |
| `Workflow` | Tenant-configurable stages & transitions, supervisory reviews, assignments, referrals, separation of duties | `workflow_definitions`, `workflow_stages`, `workflow_transitions`, `review_actions` |
| `Geospatial` | Administrative regions, border areas, GeoJSON imports, spatial queries, coordinate redaction | `locations`, `geo_boundaries` |
| `Analytics` | Tenant-scoped aggregation jobs, bridge to Python analytics service, explainable analytical reports | `analytical_runs`, `analytical_findings` |
| `Notifications` | Localised notifications, acknowledgements, clarification requests | `notifications` |
| `Audit` | Tamper-evident/append-only audit log for security, access, evidence, and admin actions | `audit_events` |
| `Lifecycle` | Data classification, retention policies, legal holds, approved archiving/deletion/exports | `retention_policies`, `legal_holds`, `lifecycle_jobs` |

### Module Interaction Rules
1. Cross-module calls occur through explicit module service interfaces or domain events—never by reaching into another module's internal Eloquent models directly for mutations.
2. Every query and mutation on tenant-owned data must pass through the central `TenantContext` and tenant-scoped repository/query guard.
3. Analytical jobs never mutate transactional incident or evidence records.

---

## 4. Supported Deployment Models

| Model | Description | Isolation Level | Recommended Use |
|---|---|---|---|
| **Model A: Shared Platform** | Single application cluster with strict logical tenant isolation (`tenant_id` scoping, composite foreign keys, per-tenant storage prefixes, automated isolation tests) | Logical + storage-prefix + optional per-tenant KMS keys | Pilots, training, lower-sensitivity community programmes |
| **Model B: Dedicated Country Deployment** | Dedicated application instance, dedicated MySQL 8.4 database, dedicated evidence bucket/volume, dedicated encryption keys | Physical/database + key isolation | Sovereign national border agencies |
| **Model C: Private / Government-Hosted** | Self-hosted containerised deployment inside an approved government data centre or private cloud with no external telemetry or third-party map leakage | Full sovereign infrastructure control | High-sensitivity national security / immigration agencies |

---

## 5. Offline-First & Low-Bandwidth Architecture

1. **Client-Generated UUIDv7/UUIDv4 IDs:** Mobile creates stable client IDs for drafts and evidence before network access exists.
2. **Encrypted Local Store:** Flutter uses SQLCipher with encryption keys stored exclusively in Android Keystore / iOS Keychain (`flutter_secure_storage`).
3. **Explicit Sync State Machine:** `draft` -> `queued` -> `uploading` -> `synchronised` (with `failed`, `conflict`, and `requires_user_action` branches).
4. **Idempotent Submission:** Every mutating sync request carries an `Idempotency-Key` header enforced by a `(tenant_id, idempotency_key)` unique constraint in MySQL.
5. **Non-Destructive Conflict Handling:** Server compares `client_base_version` against current record version; stale offline edits never silently overwrite newer server state.
6. **OS Background Limits:** Documented explicitly—background sync is best-effort via OS schedulers; foreground retry and resumable chunked uploads are primary guarantees.
