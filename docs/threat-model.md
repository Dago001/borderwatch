# BORDERWATCH — Threat Model (STRIDE)

**Document Version:** 0.1.0 (Stage 2 Foundation)  
**Methodology:** STRIDE per trust boundary, aligned with OWASP ASVS 5.0.0, OWASP MASVS, and OWASP API Security Top 10.

---

## 1. Trust Boundaries

1. **TB-1:** Untrusted public/community client -> API Gateway / Community endpoints.
2. **TB-2:** Officer mobile device (potentially offline, lost, or stolen) -> Mobile local SQLCipher store & API sync endpoints.
3. **TB-3:** Authenticated Tenant A user -> Core Laravel API -> Shared/Dedicated MySQL 8.4 & Private Evidence Storage (Tenant B boundary).
4. **TB-4:** Platform Operator -> Tenant data & infrastructure.
5. **TB-5:** Core Laravel Queue Worker -> Isolated Python Analytical Service.

---

## 2. STRIDE Threat Register

| ID | Category | Threat Scenario | Primary Mitigation | Verification Method |
|---|---|---|---|---|
| **T-01** | Elevation of Privilege / Info Disclosure | **Cross-tenant data access** via manipulated IDs or `tenant_id` in API requests (BOLA/IDOR) | Backend-derived `TenantContext`, fail-closed global scope, composite FKs, policy checks on every action | Automated cross-tenant API & DB isolation test suite |
| **T-02** | Elevation of Privilege | **Privileged insider / Platform Operator abuse** reading tenant intelligence or evidence | Separation of duties; Platform Operators denied tenant data by default; time-limited, reason-logged break-glass workflow | RBAC/ABAC policy tests + audit log assertions |
| **T-03** | Information Disclosure | **Lost or stolen field mobile device** exposing offline drafts, photos, or credentials | SQLCipher full-DB encryption; keys in Android Keystore / iOS Keychain; short-lived revocable tokens; remote session revocation | Mobile storage inspection test + revoked-session API test |
| **T-04** | Spoofing | **Compromised officer account** or credential stuffing | Argon2id password hashing, TOTP MFA, login rate-limiting/lockout, session/device inventory, instant revocation on suspension | Auth throttling, MFA, and suspended-user session tests |
| **T-05** | Tampering / DoS | **Malicious file uploads** (polyglots, executables, zip bombs, oversized media) | Strict MIME + magic-byte validation, file size/type allowlists per tenant, non-executable private storage, quarantine/scan hook, no public URL serving | Malicious upload rejection tests |
| **T-06** | Tampering / Repudiation | **Digital evidence tampering** or silent modification of review decisions | Original file preserved untouched; SHA-256 computed on receipt & re-verified; append-only `evidence_custody_events` and `review_actions` (no silent updates/deletes) | Altered-file hash mismatch test + immutable review history test |
| **T-07** | Repudiation / Tampering | **Synchronisation replay or stale-overwrite attacks** creating duplicate incidents or overwriting verified reports | Mandatory `Idempotency-Key` with unique `(tenant_id, idempotency_key)` constraint; optimistic concurrency (`version`) returning `409 Conflict` | Repeated sync idempotency test + stale version conflict test |
| **T-08** | Information Disclosure | **Exposure of community reporter identity** to unauthorised officers, other tenants, or public | Isolated `community_reporters` table; confidential/anonymous modes; restricted contact-field visibility; zero public access/comments | Community reporter privacy & officer-only separation tests |
| **T-09** | Denial of Service / Abuse | **Community portal spam, flooding, or false-report abuse** | Per-IP/route rate limits, duplicate detection, attachment limits, mandatory `UNVERIFIED` queue (never auto-verified or auto-enforced) | Rate-limit & unverified-workflow state tests |
| **T-10** | Information Disclosure | **Data exfiltration via exports, search, logs, or analytics** | Tenant-scoped queries, sensitive field stripping in logs/telemetry, permission-checked audited exports, single-tenant analytics snapshots | Export/search/job tenant leakage tests + log redaction checks |
| **T-11** | Tampering / Info Disclosure | **Supply-chain compromise** (vulnerable Composer/npm/pub/pip dependencies) | Lockfiles committed, automated dependency vulnerability scanning in CI, minimal vetted dependencies | CI vulnerability audit (`composer audit`, `npm audit`, `pip-audit`) |
| **T-12** | Denial of Service / Tampering | **Ransomware or catastrophic storage/DB loss** | Encrypted off-host backups, immutable/object-lock evidence options, documented and tested restoration drills | Scheduled backup + restoration verification test (Stage 11) |
