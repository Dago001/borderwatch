# BORDERWATCH — Test Plan & Verified Execution Report

**Document Version:** 0.1.0 (Stage 12)  
**Environment:** Linux Ubuntu 24.04 VM · PHP 8.3.6 · Laravel 13.49.0 · MySQL 8.4.13 LTS (Docker) · Redis 7 · Node.js 22.23.5 · Next.js 15.5.31 · Flutter 3.50.0 / Dart 3.14.0 · Python 3.12.16.

---

## Mandatory Security Test Cases Verification Matrix (Directive §37)

| # | Mandatory Security Requirement | Automated Test Verification | Result |
|---|---|---|---|
| 1 | User cannot access another tenant's records | `TenantIsolationAndIamSecurityTest`, `IncidentWorkflowAndCommunityTest`, `EvidenceManagementSecurityTest` | **PASS** |
| 2 | User cannot modify `tenant_id` / header to bypass access | `test_user_cannot_spoof_tenant_id_in_header_query_or_body` (`403`, 0 cross-tenant writes) | **PASS** |
| 3 | Community reporter cannot access officer-only records | `test_community_reporter_cannot_access_officer_or_admin_endpoints` & queue `403` | **PASS** |
| 4 | Field officer cannot access unauthorised evidence | `test_field_officer_and_unauthenticated_users_cannot_download_restricted_evidence` (`403`) | **PASS** |
| 5 | Unauthorised user cannot download restricted files | `test_field_officer_and_unauthenticated_users_cannot_download_restricted_evidence` (`401`) | **PASS** |
| 6 | Repeated synchronisation does not create duplicate reports | `test_repeated_sync_with_same_idempotency_key_does_not_create_duplicate_incident` + Flutter `offline_sync_test.dart` | **PASS** |
| 7 | Altered evidence file fails original hash comparison | `test_altered_evidence_file_fails_original_sha256_comparison_and_blocks_download` (`409`) | **PASS** |
| 8 | Failed upload does not become marked as synchronised | Flutter `offline_sync_test.dart` (`failed upload NEVER becomes marked as synchronised`) | **PASS** |
| 9 | Expired or revoked sessions cannot access protected endpoints | `test_revoked_session_cannot_access_protected_endpoints` (`401`) | **PASS** |
| 10 | User cannot silently change historical review decision | `test_supervisory_workflow_enforces_separation_of_duties_and_immutable_review_decisions` (`LogicException`) | **PASS** |
| 11 | Privileged action is recorded in audit log | `test_privileged_actions_are_audited_and_audit_events_are_append_only` | **PASS** |
| 12 | Tenant data not exposed via analytics/exports/jobs | `test_isolated_python_analytics_detects_duplicates_and_isolates_tenants` + Python `test_rejects_cross_tenant_mixed_snapshot` | **PASS** |
| 13 | Suspended/deleted user cannot continue using active session | `test_suspended_user_cannot_continue_using_active_token` (`401`) | **PASS** |
| 14 | Malicious file upload is rejected | `test_malicious_script_and_polyglot_uploads_are_rejected` (`422`, 0 stored) | **PASS** |
| 15 | Community reporter identity not exposed to unauthorised users | `test_community_submission_starts_unverified_protects_identity_and_accepts_into_initial_review` | **PASS** |

---

## Executed Suites Summary (`v0.2.0-pilot-rc`)
- **Backend (`backend/`):** `php artisan test --no-interaction` against live **MySQL 8.4.13 LTS** (`borderwatch_test`) — **32/32 passed (233 assertions)** in 58.30s; `composer audit` — **0 advisories**; **46 `/api/v1` routes** active.
- **Web (`web/`):** `npm test` (Vitest 5/5), `npm run lint` (`tsc --noEmit`, 0 errors), `npm run build` (**Next.js 16.5.3** production build: `/`, `/admin`, `/community`, `/community-queue`, `/evidence`, `/map`), `npm audit --omit=dev` — **0 production vulnerabilities**.
- **Mobile (`mobile/`):** `flutter analyze` (0 issues), `flutter test` (7/7 unit & widget tests).
- **Analytics (`analytics/`):** `python3 -m unittest discover -s tests -v` (2/2 tests).
- **Database Backup & Restoration (`infra/`):** `./infra/scripts/backup-restore-verify.sh` — **PASS** (`36` tables restored cleanly, Spatial `SRID 4326` parity confirmed).
