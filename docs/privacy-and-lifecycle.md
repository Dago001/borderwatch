# BORDERWATCH — Privacy & Data Lifecycle Design

**Document Version:** 0.1.0 (Stage 12)  
**Engineering Reference:** ISO/IEC 27701:2025 (reference guidance only; each deploying tenant must obtain national legal and privacy review prior to operational use).

---

## 1. Privacy by Design & Data Minimisation
- Community reporters may submit in `identified`, `confidential`, or `anonymous` mode according to tenant policy.
- Optional contact details (`contact_name`, `contact_phone`, `contact_email`) are encrypted at rest via Laravel `Crypt::encryptString` inside `community_reporters` and are excluded from general review queue responses.
- Community submissions are never publicly accessible and support no public comments, naming, or accusations.
- Coordinate redaction automatically rounds coordinates to ~1.1 km (`precision_level: approximate`) for roles lacking `incidents.review` permission.

## 2. Configurable Retention Policies & Legal Holds
- Each tenant configures `retention_policies` per `record_type` (`incident`, `evidence_item`, `community_submission`, `audit_event`) specifying `data_classification`, `lawful_purpose`, `retention_days`, and `archive_before_delete`.
- Consent is **not** assumed as the sole lawful basis for government processing; `lawful_purpose` is explicitly recorded per tenant policy.
- **Legal Hold Protection:** `legal_holds` protects designated incidents or evidence items. `POST /api/v1/lifecycle/check-deletion` returns `409 Conflict` (`legal-hold-active`) and logs an audit event whenever a record has an active legal hold.

## 3. International Transfers & Data Sovereignty
- `tenants.allow_cross_border_sharing` defaults to `false`.
- No automatic replication, shared international intelligence database, or cross-tenant analytical model training exists anywhere in the platform.
