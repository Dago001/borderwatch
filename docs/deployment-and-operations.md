# BORDERWATCH — Deployment, Installation, Backup & Operations Guide

**Document Version:** 0.1.0 (Stage 12)

---

## 1. Deployment Models
- **Model A (Shared Platform):** Single cluster with logical tenant isolation (`TenantContext`, fail-closed `TenantScope`, composite FKs, per-tenant storage prefixes).
- **Model B (Dedicated Country Deployment):** Separate application instance, MySQL 8.4 LTS database, private evidence storage, and encryption keys per country.
- **Model C (Private / Government Data Centre):** Fully self-hosted containerised deployment with `NEXT_PUBLIC_MAP_TILE_URL` pointing only to an approved internal tile server (external tiles disabled by default).

## 2. Local / Staging Installation
1. **Infrastructure (MySQL 8.4 LTS, Redis 7, MinIO):**
   ```bash
   cp infra/.env.example infra/.env
   docker compose -f infra/docker-compose.yml up -d --wait mysql redis
   ```
2. **Backend (Laravel 13 + PHP 8.3+):**
   ```bash
   cd backend
   composer install
   php artisan migrate --seed
   php artisan test
   ```
3. **Web (Next.js 15 + TypeScript):**
   ```bash
   cd web
   npm ci
   npm test && npm run lint && npm run build
   ```
4. **Mobile (Flutter 3.50 / Dart 3.14):**
   ```bash
   cd mobile
   flutter pub get
   flutter analyze && flutter test
   ```
5. **Isolated Python Analytics (`analytics/`):**
   ```bash
   cd analytics
   python3 -m unittest discover -s tests -v
   ```

## 3. Backup & Restoration Verification
- Automated logical backup + live restoration drill script: [infra/scripts/backup-restore-verify.sh](file:///home/antigravity/Dago001/borderwatch/infra/scripts/backup-restore-verify.sh).
- Uses `mysqldump --single-transaction --routines --triggers --hex-blob`, verifies SHA-256 checksum, restores into an isolated `borderwatch_restore_verify` database, checks table count parity and Spatial `SRID 4326` integrity, and cleans up.
- Production deployments must encrypt backup archives with customer-managed KMS/HSM keys, store them within the sovereign jurisdiction, and define RTO/RPO with the deploying authority.

## 4. Production Hardening & Rollback
- Set `APP_DEBUG=false`, `APP_ENV=production`, HTTPS/TLS 1.3 at ingress, and rotate `APP_KEY` / database / MinIO credentials via secrets management.
- Monitor `/api/v1/health` (verifies live MySQL connectivity and echoes `X-Correlation-Id`).
- Rollback procedure: redeploy prior immutable container image and restore verified MySQL snapshot if schema rollback is required.
