# BORDERWATCH — Security Architecture Baseline

**Document Version:** 0.1.0 (Stage 2 Foundation)

> **Compliance Notice:** Standards listed below are engineering and verification benchmarks. BORDERWATCH is not certified or compliant with any standard until an independent formal assessment has been completed for a specific deployment.

---

## 1. Engineering Reference Standards

- **Web & API Security:** OWASP ASVS 5.0.0, OWASP API Security Top 10
- **Mobile Security:** OWASP MASVS & MASTG
- **SDLC & Governance:** NIST SSDF, NIST CSF 2.0, ISO/IEC 27001:2022
- **Privacy:** ISO/IEC 27701:2025
- **Digital Evidence:** ISO/IEC 27037
- **Incident Management:** ISO 22320
- **Accessibility:** WCAG 2.2 AA

---

## 2. Baseline Security Controls

### Authentication & Session Security
- Passwords hashed using **Argon2id** (`PASSWORD_ARGON2ID`).
- **TOTP MFA** required for privileged roles (`Platform Operator`, `Tenant Administrator`, `Agency Administrator`, `Supervisory Officer`, `Evidence Custodian`, `Auditor`) and configurable for all roles.
- **Laravel Sanctum** personal access tokens (mobile/API) and HttpOnly/SameSite/Secure session cookies (web) with explicit token expiration, device metadata, and immediate revocation on logout, password reset, or account suspension.
- **Login throttling** with exponential backoff and suspicious-auth audit events.
- **OIDC abstraction** prepared for institutional identity providers.

### Authorisation & Access Control
- Default-deny on all API routes outside explicit health/public-community endpoints.
- Combined **RBAC** (configurable roles/permissions) and **ABAC** (tenant ID, org unit hierarchy, record ownership, sensitivity classification).
- Strict separation between `Community Reporter` and officer/agency endpoints.
- Mass-assignment protection via explicit `$fillable` allowlists and FormRequest validation DTOs.

### Cryptography & Key Management
- TLS 1.2+ / TLS 1.3 in transit (enforced at reverse proxy / ingress in staging & production).
- Encryption at rest for MySQL volumes, backups, private evidence storage, and mobile SQLCipher databases.
- Secrets injected strictly via environment variables / external KMS—never hardcoded or committed to Git.
- SHA-256 for digital evidence integrity verification.

### Input Validation & Upload Hardening
- Strict schema validation on all API inputs; allowlisted sort/filter fields.
- Evidence uploads validated by MIME type, magic-byte inspection (`fileinfo`), size cap, and randomised storage keys (original filename stored as metadata only, never used as a filesystem path).
- Strict Content-Security-Policy (CSP), `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: no-referrer`, and HSTS headers on web and API responses.

### Audit & Observability
- Append-only `audit_events` recording actor, tenant, agency, action, target type/ID, UTC timestamp, outcome, correlation ID, and device/client metadata.
- **Zero-secret logging policy:** Passwords, tokens, MFA secrets, encryption keys, and sensitive report bodies are scrubbed from general application logs and telemetry.
