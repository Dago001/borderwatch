# BORDERWATCH — Digital Evidence Handling Design

**Document Version:** 0.1.0 (Stage 7)  
**Engineering Reference:** ISO/IEC 27037 (guidance only; does not confer legal certification or automatic admissibility).

---

## 1. Original Evidence Preservation

- Every uploaded file is stored **untouched** in non-web-accessible private storage (`evidence_private` disk or tenant-isolated S3/MinIO bucket with object-lock where supported) under `tenants/{tenant_uuid}/evidence/{evidence_uuid}/original`.
- Original filenames are stored as metadata only and never used as filesystem paths.
- Any thumbnails or viewing copies are generated separately in `evidence_derivatives` with their own SHA-256 hashes; the original file is never compressed, re-encoded, or mutated.
- Zero public URLs are issued for evidence objects.

---

## 2. Upload Validation & Quarantine Controls

Before persisting any file:
1. File extension is checked against a strict denylist of executable/script types (`.php`, `.sh`, `.exe`, `.html`, `.svg`, `.js`, etc.).
2. Leading bytes are inspected for script/executable signatures (`<?php`, `<script`, `#!/`, `ELF`, `MZ`).
3. True media type is verified via `finfo` magic-byte inspection against a strict allowlist (`image/jpeg`, `image/png`, `image/webp`, `application/pdf`, `video/mp4`, `text/plain`).
4. Rejected uploads return `422 Unprocessable Entity` (RFC 9457) and emit an `evidence.malicious_upload_rejected` audit event.

---

## 3. Integrity, Provenance & Legal Limitations

- **Authoritative Receipt Hash:** Server computes `SHA-256` immediately upon receipt and records it in `evidence_items.server_sha256` and the append-only `evidence_hashes` table.
- **Unverified Client Metadata:** Any client-supplied hash (`client_sha256`) or device EXIF/GPS metadata (`capture_metadata`) is preserved separately and **not** treated as independently verified fact.
- **Append-Only Chain of Custody:** Every receipt, verification, integrity mismatch, and authorised download appends an immutable record to `evidence_custody_events` (updates and deletes throw `LogicException`).
- **Legal Admissibility Boundary:** A matching `SHA-256` hash proves byte-level consistency with the file received by the server. It does **not** by itself prove who captured the file, where it was created, or whether the reported incident occurred. Admissibility depends on national law and forensic/legal review.
