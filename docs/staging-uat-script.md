# BORDERWATCH Staging & Academic Demonstration — Multi-Role UAT Script

> **Data Safety Notice:** Use **synthetic data only** (`PilotAcceptanceSeeder` or newly created synthetic accounts). Do not enter real personal data, real citizen reports, or classified operational information during staging UAT or academic demonstrations.

---

## Pre-UAT Environment Checks
1. Verify `GET /api/v1/health` returns `200 OK` with `"database": "ok"`.
2. Confirm `APP_DEBUG=false` in staging (`backend/.env`).
3. Confirm queue worker is active (`systemctl status borderwatch-queue`).
4. Confirm ClamAV daemon is running if `EVIDENCE_MALWARE_SCANNER=clamav` (`docker compose --profile security ps` or `systemctl status clamav-daemon`).

---

## UAT Scenario Matrix

### UAT-01: International Brand Neutrality & Nigeria Pilot NDS `#007345` Theme
- **Role:** Unauthenticated Visitor
- **Steps:**
  1. Open `/`. Confirm neutral global branding (`BORDERWATCH`, `#1B365D`) loads by default.
  2. Switch **Tenant Theme** to `Nigeria Pilot (NDS #007345)`. Confirm `#007345` green accent and non-official pilot disclaimer banner render.
  3. Navigate to `/community` and `/map`. Confirm the selected tenant theme persists across navigation without storing any auth tokens in `sessionStorage`/`localStorage`.
  4. Switch **Language** to Arabic (`ar`). Confirm `dir="rtl"` layout switches cleanly.
- **Pass Criteria:** Theme persists cleanly; zero hardcoded national branding in global default; RTL renders without layout overflow.

### UAT-02: SuperAdmin / Tenant Admin Mandatory MFA & User Provisioning
- **Role:** SuperAdmin / Tenant Administrator (`requires_mfa = true`)
- **Steps:**
  1. Sign in on `/` with email and password.
  2. Confirm **Mandatory MFA Enrollment** gate appears and operational endpoints remain blocked (`403`) until TOTP verification completes.
  3. Generate TOTP secret, add to an authenticator app (or RFC 6238 TOTP generator), enter 6-digit code, and confirm session upgrades.
  4. Navigate to `/admin`, provision a synthetic Field Reporting Officer, suspend the officer (confirming immediate session revocation), reactivate, and reset password.
- **Pass Criteria:** Pre-MFA bypass fails (`403`); post-MFA admin session succeeds; suspension immediately revokes active officer tokens (`401`); all actions appear in `/admin` Audit Log without passwords or secrets.

### UAT-03: Field Officer Incident Reporting with Optional Coordinates & Org-Node ABAC
- **Role:** Field Reporting Officers (`officer.north@pilot.test` and `officer.south@pilot.test`)
- **Steps:**
  1. Sign in as `officer.south@pilot.test` on `/`.
  2. Submit an incident with optional `Latitude` (`6.4549`) and `Longitude` (`3.3947`). Confirm `BW-...` reference and coordinates appear in the Incident Queue.
  3. Sign out and sign in as `officer.north@pilot.test`.
  4. Confirm dashboard displays `Authorised Unit Scope` with `0` South-sector incidents and the Incident Queue hides South-sector records.
- **Pass Criteria:** Coordinates validate and persist; org-node ABAC isolates both incident lists and dashboard summary counts.

### UAT-04: Digital Evidence Upload, Malware Rejection & SHA-256 Custody
- **Role:** Field Officer + Evidence Custodian (`custodian.ng@pilot.test`)
- **Steps:**
  1. Upload a valid PNG image on `/evidence` attached to the synthetic incident. Confirm server SHA-256 hash is returned.
  2. Attempt to upload a disallowed `.php`/`.exe` file (and EICAR test string if ClamAV is active). Confirm HTTP `422` rejection and audit event logged.
  3. Confirm Field Officer cannot download restricted evidence (`403`).
  4. Sign in as Evidence Custodian (with MFA), click **Verify SHA-256 Integrity** (`match: true`), download the original file, and inspect the append-only custody history.
- **Pass Criteria:** Original bytes preserved untouched; unauthorized downloads blocked; custody events append-only.

### UAT-05: Supervisory Review Workflow & Explainable Geospatial Analytics
- **Role:** Supervisory Officer (`supervisor.ng@pilot.test`)
- **Steps:**
  1. Sign in (with MFA) and confirm dashboard distinguishes `Tenant-Wide Scope` totals from `Authorised Unit` totals.
  2. Transition the synthetic incident from `submitted` → `initial_review` → `verified` with review notes.
  3. Navigate to `/map`, confirm the geolocated incident appears in the Leaflet map and accessible table, and click **Run Explainable Analytics**.
- **Pass Criteria:** Review history is immutable; analytics output displays data source, time window, method, and limitations with the Human-Led Intelligence Boundary notice.

### UAT-06: Anonymous Community Reporting & Review Queue Separation
- **Role:** Anonymous Resident + Supervisory Reviewer
- **Steps:**
  1. While signed out, open `/community` under `Nigeria Pilot (NDS #007345)`.
  2. Confirm **Resident Safety Notice** is prominently displayed.
  3. Submit an anonymous report and record the `BWC-...` reference number (status `UNVERIFIED`).
  4. Track the reference number on `/community` and confirm only safe public status is shown.
  5. Sign in as Supervisor on `/community-queue`, review the `UNVERIFIED` submission, and either acknowledge or promote to an official incident.
- **Pass Criteria:** Public submissions remain `UNVERIFIED` until human review; internal notes are never exposed publicly.

### UAT-07: Strict Multi-Tenant Isolation (`ng-pilot` vs. `gh-pilot`)
- **Role:** Second Tenant Officer (`officer.gh@pilot.test`)
- **Steps:**
  1. Sign in as `officer.gh@pilot.test`.
  2. Confirm `0` `ng-pilot` incidents, evidence items, community submissions, or analytics runs are visible.
- **Pass Criteria:** Complete cross-tenant isolation across API, database, storage, and background jobs.
