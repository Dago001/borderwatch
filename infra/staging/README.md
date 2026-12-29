# BORDERWATCH Staging Deployment Bundle (`infra/staging/`)

> **Scope Reminder:** This deployment bundle targets a **dedicated staging / pilot-preparation Linux host** (Ubuntu 24.04 LTS or equivalent) using **synthetic test data only**. BORDERWATCH is **not** production-ready or independently security-certified until external gates `EXT-01`–`EXT-06` in [`docs/known-limitations-and-release-notes.md`](../../docs/known-limitations-and-release-notes.md) are closed.

---

## Bundle Contents

| File | Purpose |
|---|---|
| `nginx/borderwatch-staging.conf` | Hardened Nginx HTTPS reverse proxy (TLS 1.2/1.3, HSTS, CSP, `X-Frame-Options: DENY`, direct `/storage/` and dotfile blocks, `/api/` → `:8000`, `/` → `:3000`) |
| `systemd/borderwatch-api.service` | Hardened `systemd` service for the Laravel API (swap for PHP-FPM in high-concurrency environments) |
| `systemd/borderwatch-queue.service` | Hardened `systemd` service for the Laravel queue worker (required for async tenant-scoped Python analytics) |
| `systemd/borderwatch-web.service` | Hardened `systemd` service for the Next.js 16.5.3 production web server |
| `scripts/encrypted-backup.sh` | Automated AES-256-CBC (PBKDF2, 200k iterations) encrypted MySQL 8.4 + private evidence backup script with SHA-256 manifest and retention pruning |
| `cron/borderwatch-staging.cron` | Cron template for Laravel scheduler, nightly encrypted backup (`02:00 UTC`), and weekly restore drill (`04:00 UTC` Sundays) |

---

## Quick Staging Provisioning Steps

1. **Create least-privilege service account and directories:**
   ```bash
   sudo useradd --system --home-dir /opt/borderwatch --shell /usr/sbin/nologin borderwatch
   sudo mkdir -p /opt/borderwatch /etc/borderwatch /var/backups/borderwatch /var/log/borderwatch
   sudo chown -R borderwatch:borderwatch /opt/borderwatch /var/backups/borderwatch /var/log/borderwatch
   sudo chmod 0750 /etc/borderwatch /var/backups/borderwatch
   ```

2. **Generate a host-only backup encryption keyfile (never commit to Git):**
   ```bash
   sudo sh -c 'openssl rand -base64 48 > /etc/borderwatch/backup.key'
   sudo chown borderwatch:borderwatch /etc/borderwatch/backup.key
   sudo chmod 0600 /etc/borderwatch/backup.key
   ```

3. **Configure staging environment files:**
   - Copy [`infra/env/backend.staging.env.example`](../env/backend.staging.env.example) → `/opt/borderwatch/backend/.env` (`chmod 0600`, `APP_DEBUG=false`, explicit `CORS_ALLOWED_ORIGINS`).
   - Copy [`infra/env/web.staging.env.example`](../env/web.staging.env.example) → `/opt/borderwatch/web/.env.local` (`chmod 0600`).
   - Create `/etc/borderwatch/backup.env` (`chmod 0600`) with `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `MYSQL_PWD`.

4. **Install `systemd` units, Nginx site, and cron jobs:**
   ```bash
   sudo cp infra/staging/systemd/*.service /etc/systemd/system/
   sudo systemctl daemon-reload
   sudo systemctl enable --now borderwatch-api borderwatch-queue borderwatch-web

   sudo cp infra/staging/nginx/borderwatch-staging.conf /etc/nginx/sites-available/borderwatch-staging.conf
   # Edit server_name and TLS certificate paths, then validate and reload:
   sudo ln -sf /etc/nginx/sites-available/borderwatch-staging.conf /etc/nginx/sites-enabled/borderwatch-staging.conf
   sudo nginx -t && sudo systemctl reload nginx

   sudo chmod +x /opt/borderwatch/infra/staging/scripts/encrypted-backup.sh
   sudo cp infra/staging/cron/borderwatch-staging.cron /etc/cron.d/borderwatch-staging
   sudo chmod 0644 /etc/cron.d/borderwatch-staging
   ```

5. **Verify Decryption & Recovery Drill:**
   Always test actual decryption and restoration in an isolated database before relying on backups:
   ```bash
   openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -pass file:/etc/borderwatch/backup.key \
     -in /var/backups/borderwatch/<TIMESTAMP>/mysql_borderwatch_staging_<TIMESTAMP>.sql.gz.enc \
     | gunzip | head -n 20
   ```
