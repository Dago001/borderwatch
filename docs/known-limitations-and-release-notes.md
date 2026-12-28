# BORDERWATCH — Known Limitations Register & Release Notes (`v0.2.0-pilot-rc`)

**Release Version:** `v0.2.0-pilot-rc` (Controlled Pilot Readiness Candidate)  
**Date:** 2026-12-28

> **IMPORTANT DISCLAIMER:** All application-level High, Medium, and Low findings from the Pre-Commit Engineering Review have been resolved and verified by automated tests. However, BORDERWATCH `v0.2.0-pilot-rc` is **NOT** certified or production-ready for live government enforcement deployment until the external dependencies and institutional approvals below are completed.

---

## 1. Unresolved External Dependencies & Institutional Prerequisites

| ID | Area | Unresolved External Dependency / Risk | Required Action Before Live Pilot / Production |
|---|---|---|---|
| **EXT-01** | Mobile Hardware QA | `SqlCipherIncidentRepository`, `SecureKeyManager`, `MobileAuthService`, and `SyncEngine` are verified via headless Flutter tests; physical Android/iOS Keystore/Keychain, native SQLCipher binaries, camera/file picker, and OEM Doze battery behaviour have not been tested on physical handsets | Execute physical device QA matrix on target low-cost Android & iOS handsets |
| **EXT-02** | Evidence Malware Scanning | Upload pipeline enforces extension denylisting, `finfo` magic-byte inspection, and leading-byte script/executable signature rejection; no external antivirus daemon (e.g., ClamAV) is connected | Integrate ClamAV or approved sovereign malware scanner in staging/production |
| **EXT-03** | Map Tile Licensing & Borders | External map tiles are disabled by default (`NEXT_PUBLIC_MAP_TILE_URL=""`) to prevent unauthorised third-party coordinate egress | Provision a licensed or self-hosted tile server and approved national border GeoJSON datasets |
| **EXT-04** | Institutional OIDC SSO | Auth architecture is OIDC-ready, but no external national Identity Provider is bound yet | Configure tenant OIDC IdP during agency onboarding |
| **EXT-05** | Production Load Benchmarking | Functional, security, and MySQL 8.4 backup-restoration tests are verified on Docker; sustained multi-tenant load testing has not been run on target agency hardware | Execute load/stress benchmarking on target hardware and publish p95/p99 targets |
| **EXT-06** | Independent Security & Legal Sign-Off | No external penetration test, data-protection legal review, forensic admissibility review, or formal government authorisation has occurred | Obtain independent penetration testing, national privacy/legal review, and written institutional approval |

---

## 2. Release Notes (`v0.2.0-pilot-rc` — Option B Controlled Pilot Hardening)
- **Mandatory MFA Gate:** Privileged roles (`requires_mfa = true`) receive restricted `mfa:setup` tokens on login until TOTP enrollment and verification succeed; `EnsureMfaVerified` blocks bypass attempts (`403` + audit log) and upgrades the session token upon confirmation.
- **Public Community Reporting:** Added unauthenticated policy-gated `POST /api/v1/public/{tenantCode}/community/submissions` and safe `GET /api/v1/public/{tenantCode}/community/status/{ref}` with honeypot detection (`422`), duplicate-burst suppression (`429`), rate limiting, and strict `UNVERIFIED` intake.
- **Complete Operational Web Suite (`Next.js 16.5.3`):** Resolved all production npm advisories (`0 vulnerabilities`), added shared `AuthSessionProvider` with inline MFA enrollment, and built `/`, `/evidence`, `/community-queue`, `/map`, `/admin`, and `/community` (all 6 routes live-wired to `/api/v1`).
- **Async Queued Python Analytics:** Moved isolated Python execution to tenant-scoped `RunTenantAnalyticsJob` (`POST /api/v1/analytics/runs` -> `GET /api/v1/analytics/runs/{uuid}`).
- **Community Evidence Linkage & Streaming:** Added composite FK `(tenant_id, community_submission_id)`, `POST /api/v1/community/submissions/{uuid}/evidence`, and full stream-based upload/verify/download in `EvidenceController`.
- **Admin User Management, CORS & Org-Node ABAC:** Added `UserAdminController` (`/api/v1/admin/users` provisioning, suspension with immediate token revocation, password reset), explicit environment-based `config/cors.php`, and configurable `OrgNodeScopeService` subtree ABAC for field officers.
- **Flutter Mobile Workflows:** Added `MobileAuthService`, `OfflineEvidenceAttachment` (SHA-256), manual **Sync Now** action, configurable `BORDERWATCH_API_URL`, server reference acknowledgement, and explicit conflict resolution (`resolveConflictRequeue`).
- **OpenAPI 3.1 Spec:** Expanded `docs/api/openapi.yaml` to cover all 46 live `/api/v1` routes.

---

## 3. Final Staging-Hardening Additions (`v0.2.0-pilot-rc`)
- **Composite Account + IP Login Throttling (`LoginThrottleService`):** Replaced IP-only `5/min` login throttling with a NAT-safe composite strategy enforcing per-account+IP (5 failures with progressive backoff up to 900s), per-account (10 failures), and per-IP failure abuse (25 failures) limits alongside a 60/min volumetric IP ceiling. Throttling executes before user lookup (zero account enumeration) and records `auth.login_throttled` audit events with hashed email identifiers.
- **Tenant Theme Persistence (`TenantThemeProvider`):** Persists only allowlisted non-sensitive UI preferences (`bw_ui_theme_key`, `bw_ui_locale`) in `sessionStorage` so selected tenant themes remain consistent across full-page navigation while keeping authentication tokens strictly in memory.
- **Optional Incident Coordinates (`web/src/app/page.tsx`):** Added optional client- and server-validated `latitude` (`-90` to `90`) and `longitude` (`-180` to `180`) inputs to the officer incident reporting form and added a `Location` column displaying border area and coordinates in the Incident Queue.
- **Org-Node ABAC Dashboard Consistency (`DashboardController`):** Scoped `/api/v1/dashboard/summary` metrics (`incidents`, `evidence_items`, `active_legal_holds`, stage/category breakdowns) to the authenticated officer's authorised org-node subtree when `enforce_org_node_scoping` is enabled, and explicitly distinguished **Authorised Unit Totals** (`unit_totals`) from **Tenant-Wide Totals** (`totals`) for supervisory/review roles.
- **Staging Security Configuration & Release Checklist:** Added `infra/env/backend.staging.env.example`, `infra/env/web.staging.env.example`, and `docs/staging-release-checklist.md` enforcing `APP_DEBUG=false`, explicit `CORS_ALLOWED_ORIGINS`, HTTPS/secure cookies, `LOG_LEVEL=warning`, and zero default credentials or committed secrets.

