# BORDERWATCH — Administrator, Officer & Community Guides

**Document Version:** 0.1.0 (Stage 12)

---

## 1. Tenant & Agency Administrator Guide
- **Tenant Configuration:** Configure branding (`theme_key`, `primary_color_hex`, `institution_name`), locales (`en`, `fr`, `ar`, `ha`), timezone, and country-specific terminology via `PATCH /api/v1/tenancy/config`.
- **Organisational Hierarchy:** Model national structures (organisation -> agency -> department -> command -> unit -> border_post) via `/api/v1/tenancy/org-nodes`.
- **MFA & Sessions:** Privileged roles (`tenant_admin`, `agency_admin`, `supervisory_officer`, `intelligence_officer`, `evidence_custodian`, `auditor`) require TOTP MFA (`/api/v1/auth/mfa/setup` & `confirm`). Suspended users are immediately blocked on existing tokens.
- **Audit & Lifecycle:** Auditors review tenant-scoped append-only `GET /api/v1/audit/events`. Admins configure retention policies and place legal holds via `/api/v1/lifecycle/*`.

## 2. Field Officer & Supervisory Officer Guide
- **Offline Reporting (Mobile):** Create drafts offline in the SQLCipher-encrypted Flutter app; tap **Queue for Sync** to add to the outbox. The outbox indicator shows exact sync state (`Draft`, `Queued`, `Uploading`, `Synchronised`, `Failed`, `Conflict`, `Requires Action`).
- **Evidence Handling:** Upload photos/documents via `POST /api/v1/incidents/{uuid}/evidence`. Originals are preserved untouched and hashed with SHA-256. Custodians verify integrity (`POST /api/v1/evidence/{uuid}/verify`) before authorised download.
- **Supervisory Review:** Transition incidents through tenant-configured stages (`POST /api/v1/incidents/{uuid}/reviews`). Separation of duties prevents a reporting officer from verifying or rejecting their own report.

## 3. Community Reporting Guide
- **Safety First:** Never confront, follow, detain, or investigate suspected persons. BORDERWATCH is **not** an emergency response service.
- **Privacy Modes:** Choose `confidential`, `identified`, or `anonymous` (as enabled by your country's agency). Do not include unnecessary identity numbers or bank details in free-text descriptions.
- **Tracking:** Save your returned reference number (e.g., `BWC-YYYYMMDD-XXXXXX`). All community reports begin as `UNVERIFIED` in an isolated review queue until reviewed by an authorised officer.
