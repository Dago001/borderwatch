# BORDERWATCH — Database ERD & Schema Architecture (MySQL 8.4 LTS)

**Document Version:** 0.1.0 (Stage 2 Foundation)  
**Engine:** MySQL 8.4 LTS (`InnoDB`, `utf8mb4_unicode_ci`, Spatial `SRID 4326`)

---

## 1. Core Entity-Relationship Diagram

```mermaid
erDiagram
    countries ||--o{ tenants : "hosts"
    tenants ||--o{ tenant_configs : "configures"
    tenants ||--o{ org_nodes : "structures"
    org_nodes ||--o{ org_nodes : "parent_of"

    users ||--o{ memberships : "holds"
    tenants ||--o{ memberships : "grants"
    org_nodes ||--o{ memberships : "scopes"
    roles ||--o{ memberships : "assigns"
    roles ||--o{ role_permissions : "includes"
    permissions ||--o{ role_permissions : "mapped_to"

    tenants ||--o{ incident_categories : "defines"
    tenants ||--o{ workflow_definitions : "owns"
    workflow_definitions ||--o{ workflow_stages : "contains"
    workflow_definitions ||--o{ workflow_transitions : "allows"

    tenants ||--o{ incidents : "owns"
    incident_categories ||--o{ incidents : "classifies"
    org_nodes ||--o{ incidents : "reported_by_unit"
    users ||--o{ incidents : "reported_by_user"
    workflow_stages ||--o{ incidents : "current_stage"

    incidents ||--o{ incident_revisions : "preserves_history"
    incidents ||--o| incident_locations : "located_at"
    incidents ||--o{ review_actions : "reviewed_by"
    incidents ||--o{ incident_relationships : "links_from"

    tenants ||--o{ community_reporters : "registers"
    tenants ||--o{ community_submissions : "receives"
    community_reporters ||--o{ community_submissions : "submits"
    incidents ||--o{ community_submissions : "accepted_into"

    tenants ||--o{ evidence_items : "custody_of"
    incidents ||--o{ evidence_items : "attached_to"
    community_submissions ||--o{ evidence_items : "submitted_with"
    evidence_items ||--o{ evidence_derivatives : "derives"
    evidence_items ||--o{ evidence_hashes : "verified_by"
    evidence_items ||--o{ evidence_custody_events : "tracked_by"

    tenants ||--o{ geo_boundaries : "imports"
    tenants ||--o{ sync_idempotency_keys : "deduplicates"
    tenants ||--o{ notifications : "dispatches"
    tenants ||--o{ audit_events : "records"
    tenants ||--o{ retention_policies : "governs"
    tenants ||--o{ legal_holds : "protects"
```

---

## 2. Schema Design Invariants

1. **Explicit Tenant Ownership:** Every tenant-owned table includes `tenant_id BIGINT UNSIGNED NOT NULL`, indexed as the leading column in lookup indexes, and uses composite foreign keys `(tenant_id, ...)` to prevent cross-tenant relational links.
2. **External Public Identifiers:** Every externally exposed entity has a `CHAR(36)` UUID (`uuid`) in addition to internal `BIGINT UNSIGNED` surrogate keys (`id`) to prevent ID enumeration and support offline client-generated IDs (`client_record_id`).
3. **Distinct UTC Timestamps:** Incident and community records store:
   - `occurred_at` (DATETIME(3) UTC — when the event happened)
   - `reported_at` (DATETIME(3) UTC — when the officer/reporter recorded it, including offline)
   - `received_at` (DATETIME(3) UTC — authoritative server receipt time)
4. **Spatial Indexing (`SRID 4326`):**
   - `incident_locations.coordinates` is `POINT SRID 4326 NOT NULL` with a `SPATIAL INDEX` (records without GPS coordinates do not insert a null geometry row).
   - `geo_boundaries.geometry` is `MULTIPOLYGON SRID 4326 NOT NULL` with a `SPATIAL INDEX` for administrative regions and configurable border corridors.
5. **Append-Only Integrity Tables:**
   - `incident_revisions`, `review_actions`, `evidence_hashes`, `evidence_custody_events`, and `audit_events` are append-only by design (application services forbid `UPDATE`/`DELETE` and enforce this in tests).
6. **Legal Hold Protection:**
   - `legal_holds` links to `incidents` or `evidence_items`; retention cleanup jobs must skip any record with an active legal hold.
7. **Idempotency & Optimistic Concurrency:**
   - `sync_idempotency_keys` enforces `UNIQUE (tenant_id, idempotency_key)`.
   - Mutable operational entities (`incidents`, `community_submissions`) include an integer `version` column incremented on every valid transition or amendment.
