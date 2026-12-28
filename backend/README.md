# BORDERWATCH Backend (Laravel 13 Modular Monolith)

Implemented REST API (`/api/v1`) backed by MySQL 8.4 LTS (Spatial `SRID 4326`), Sanctum 4.5, Argon2id, RFC 6238 TOTP MFA, fail-closed `TenantScope`, append-only audit/review/custody ledgers, and isolated Python analytics integration.

Run tests against live MySQL 8.4 (`borderwatch_test`):
```bash
php artisan test --no-interaction
```
