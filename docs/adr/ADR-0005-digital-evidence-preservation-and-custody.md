# ADR-0005: Digital Evidence Preservation, SHA-256 Hashing, and Append-Only Custody

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
Border incident reports include photos, videos, and documents that may undergo supervisory, administrative, or legal review. Original files must never be mutated, exposed publicly, or lost without an auditable custody trail.

## Decision
1. Store all evidence in **private storage** (S3-compatible private bucket with object-lock support where available, or private non-web-accessible filesystem) under tenant-isolated prefixes (`tenants/{tenant_uuid}/evidence/{evidence_uuid}/original`).
2. **Never modify original files.** Any thumbnails, previews, or compressed viewing copies are stored separately in `evidence_derivatives` with their own hashes and a foreign key to the original `evidence_items` record.
3. Compute **SHA-256** hashes immediately upon server receipt (and record client-submitted hash separately as an unverified claim), storing hash records in `evidence_hashes` with algorithm, timestamp, actor, and verification result.
4. Record every lifecycle event (`received`, `verified`, `accessed`, `downloaded`, `transferred`, `exported`, `legal_hold_applied`) in an append-only `evidence_custody_events` table.
5. Serve downloads only through short-lived, permission-checked, audit-logged endpoints or signed URLs—never public web URLs.

## Consequences
- **Positive:** Strong integrity verification aligned with ISO/IEC 27037 guidance and clear separation between technical hash consistency and legal admissibility.
- **Negative / Mitigation:** Higher storage footprint due to retaining originals alongside derivatives; mitigated by configurable tenant retention policies (respecting legal holds).
