# BORDERWATCH — Product Requirements Document (PRD)

**Product Name:** BORDERWATCH  
**Category:** International Border Incident Reporting and Intelligence Support Platform  
**Tagline:** Connecting Communities. Supporting Safer Borders.  
**Document Version:** 0.1.0 (Stage 2 Foundation)

---

## 1. Product Vision & Scope

BORDERWATCH is an independent, multi-tenant, offline-first software platform designed for authorised government agencies (immigration authorities, border management agencies, security coordination agencies, and approved community reporting programmes) across different countries.

### Product vs. Academic Pilot Scope
- **Global Product Core:** Strictly country-agnostic and agency-agnostic. No national institution, administrative division, terminology, or branding is hardcoded into the core application.
- **Nigeria Pilot Configuration:** Treated as an opt-in, isolated tenant configuration (applying the Nigerian Design System `#007345` theme and synthetic demo data) supporting the academic project *"Design and Implementation of an Offline-First, Evidence-Traceable Border Incident Reporting and Intelligence Support System for Nigeria's Land Borders."*

### Non-Goals & Ethical Boundaries
- BORDERWATCH **supports human decision-making**; it must never automate arrest, detention, enforcement, or coercive actions.
- BORDERWATCH is **not** a shared international intelligence database; no cross-border replication occurs automatically.
- BORDERWATCH does **not** profile individuals or communities by nationality, ethnicity, religion, migration status, or location.
- BORDERWATCH is **not** an emergency response dispatch service unless explicitly configured, staffed, and tested by the deploying authority.

---

## 2. Core Functional Modules

| # | Module | Primary Users | Core Capabilities |
|---|---|---|---|
| 1 | **Identity, Auth & Access Management** | All users, Admins | Registration (configurable), MFA (TOTP), session/device management, RBAC + ABAC, throttling, OIDC readiness, audit logs |
| 2 | **Officer Incident Reporting** | Field Officers, Supervisors | Structured incident forms, configurable categories, drafts, immutable submission history, controlled amendments, related incidents |
| 3 | **Offline-First Mobile App** | Field Officers, Community Reporters | Flutter app, SQLCipher encrypted SQLite, offline media capture, outbox/inbox sync, idempotency keys, conflict detection, resumable uploads |
| 4 | **Digital Evidence Management** | Officers, Evidence Custodians | Private storage, original file preservation, separate derivatives, SHA-256 server hashing, append-only custody log, short-lived authorized downloads |
| 5 | **Supervisory Review & Workflow** | Supervisors, Reviewers | Tenant-configurable workflow stages & transitions, assignment, clarification requests, referral, escalation, verification, closure, separation of duties |
| 6 | **Geospatial Services** | Officers, Analysts, Supervisors | Leaflet mapping, MySQL Spatial (`SRID 4326`), tenant-imported borders/regions, clustering, permission-aware coordinate redaction |
| 7 | **Intelligence & Analytical Support** | Intelligence/Review Officers | Isolated Python service: incident frequency, temporal/spatial trends, duplicate/related incident detection, explainable indicators (sources, window, method, limitations) |
| 8 | **Admin & Operational Dashboards** | Platform/Tenant/Agency Admins, Supervisors | Role-segmented real-data dashboards, review workloads, evidence/sync status, permission-scoped exports |
| 9 | **Community Reporting** | Border Community Residents | Accessible mobile-first portal, identified/confidential/anonymous modes (per tenant policy), safety warnings, reference tracking, isolated `UNVERIFIED` review queue, abuse/spam controls |

---

## 3. Non-Functional Requirements

- **Security:** Aligned with OWASP ASVS 5.0.0, OWASP MASVS/MASTG, OWASP API Top 10, NIST SSDF/CSF 2.0, ISO/IEC 27001:2022, ISO/IEC 27037 (reference benchmarks, not claimed certifications).
- **Privacy:** Configurable per national law (ISO/IEC 27701:2025 reference), data minimisation, legal hold, retention policies, export/deletion workflows.
- **Accessibility:** WCAG 2.2 AA target across web and mobile.
- **Internationalisation (i18n/l10n):** Unicode, UTC storage with tenant/user time zone display, distinct `occurred_at`, `reported_at`, and `received_at` timestamps, translation resource bundles, RTL support readiness.
- **Resilience:** Designed for low-bandwidth, intermittent connectivity, low-cost Android devices, and sovereign on-premise or dedicated cloud hosting.
