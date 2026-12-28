# BORDERWATCH `v0.2.0-pilot-rc` — Staging Deployment Guide & Release Checklist

> **Important Status Notice:** `v0.2.0-pilot-rc` is a **staging and formal pilot-preparation release candidate**. It is **not** production-ready and has **not** received independent security certification, physical mobile device QA, or formal government/legal authorisation. Do **not** ingest real operational, personal, or classified government data into staging.

---

## 1. Pre-Deployment Release Checklist

- [ ] **Codebase & Tests Verified:**
  - [ ] Backend PHPUnit suite passes (`php artisan test --compact`) against MySQL 8.4 LTS.
  - [ ] Web TypeScript check, Vitest unit tests, and production build pass (`npm test && npm run lint && npm run build`).
  - [ ] Mobile static analysis and unit tests pass (`flutter analyze && flutter test`).
  - [ ] Isolated Python analytics tests pass (`python3 -m unittest`).
- [ ] **Dependency Security Audits Clean:**
  - [ ] `composer audit` reports `0` advisories.
  - [ ] `npm audit --omit=dev` reports `0` production vulnerabilities.
- [ ] **Secrets & Environment Hygiene:**
  - [ ] Staging secrets injected via host secret manager (never committed to Git).
  - [ ] `APP_ENV=staging` and `APP_DEBUG=false` confirmed in `backend/.env`.
  - [ ] `APP_KEY` freshly generated (`php artisan key:generate --force`) on the staging host.
  - [ ] `CORS_ALLOWED_ORIGINS` explicitly lists only the staging HTTPS origin(s).
  - [ ] `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true`, `SESSION_SAME_SITE=strict`, `SESSION_ENCRYPT=true`.
  - [ ] `LOG_LEVEL=warning` and daily log rotation enabled.
  - [ ] `EVIDENCE_STORAGE_DISK=evidence_private` points to non-web-accessible encrypted storage.
- [ ] **TLS / HTTPS & Reverse Proxy:**
  - [ ] Valid TLS 1.2+ / 1.3 certificate terminated at reverse proxy (Nginx / Caddy / government ingress) with HSTS enabled.
  - [ ] HTTP (`:80`) permanently redirects to HTTPS (`:443`).
  - [ ] `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin` enforced at ingress.
- [ ] **Database & Backup Verification:**
  - [ ] MySQL 8.4 LTS provisioned with dedicated least-privilege app user and TLS connections.
  - [ ] Backup and restoration verified on staging via `infra/scripts/backup-restore-verify.sh`.
- [ ] **Synthetic Data Only:**
  - [ ] Only synthetic test tenants (`ng-pilot`, `gh-pilot`) and synthetic accounts are seeded in staging.

---

## 2. Step-by-Step Staging Deployment Instructions

### Step 1: Provision Infrastructure & Environment Files
1. Provision MySQL 8.4 LTS and Redis 7 on the staging host or approved private cloud/government data centre.
2. Copy [`infra/env/backend.staging.env.example`](../infra/env/backend.staging.env.example) to `backend/.env` and populate `DB_USERNAME`, `DB_PASSWORD`, `REDIS_PASSWORD`, `APP_URL`, and `CORS_ALLOWED_ORIGINS` from your secrets store.
3. Copy [`infra/env/web.staging.env.example`](../infra/env/web.staging.env.example) to `web/.env.local` and set `INTERNAL_API_ORIGIN` to the internal HTTPS backend URL.

### Step 2: Build & Migrate Backend (`backend/`)
```bash
cd backend
composer install --no-dev --optimize-autoloader
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --class=RbacSeeder --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```
*(For synthetic staging QA only, optionally run `php artisan db:seed --class=PilotAcceptanceSeeder --force`. Never run synthetic seeders in a live agency environment.)*

### Step 3: Start Queue Worker (Required for Async Python Analytics)
Configure `systemd` or Supervisor to run the Laravel queue worker continuously:
```bash
php artisan queue:work --sleep=3 --tries=3 --max-time=3600
```

### Step 4: Build & Start Web Application (`web/`)
```bash
cd web
npm ci --omit=dev
npm run build
npm run start -- --hostname 127.0.0.1 --port 3000
```
Place Nginx or Caddy in front of `127.0.0.1:3000` (web) and PHP-FPM / `127.0.0.1:8000` (API) with HTTPS termination.

### Step 5: Post-Deploy Smoke & Backup Verification
1. Verify `GET https://api.staging.borderwatch.example/api/v1/health` returns `200 OK` with `"database": "ok"`.
2. Confirm privileged roles (`tenant_admin`, `supervisory_officer`) require TOTP MFA enrollment before operational access.
3. Confirm anonymous public reporting (`/community`) creates `UNVERIFIED` submissions only when enabled by tenant policy.
4. Run `infra/scripts/backup-restore-verify.sh` against the staging database and archive the verification output.

---

## 3. External Gates Required Before Any Controlled Government Pilot

Before progressing beyond staging to an institutional pilot, all six external dependencies must be closed:
1. **EXT-01:** Physical Android & iOS device QA (Keystore/Keychain, native SQLCipher, camera/picker, Doze/background sync).
2. **EXT-02:** External evidence malware scanning daemon (e.g., ClamAV / sovereign AV).
3. **EXT-03:** Licensed or self-hosted map tile server and approved national border GeoJSON datasets.
4. **EXT-04:** Institutional OIDC Identity Provider configuration.
5. **EXT-05:** Target-hardware multi-tenant load and stress benchmarking.
6. **EXT-06:** Independent penetration testing, national privacy/legal review, forensic admissibility review, and written institutional authorisation.
