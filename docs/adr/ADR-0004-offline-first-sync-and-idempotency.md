# ADR-0004: Offline-First Mobile Storage, Outbox Sync, and Idempotency

- **Status:** Accepted
- **Date:** 2026-12-28

## Context
Field officers and community reporters operate in remote border regions with intermittent or absent cellular connectivity and low-cost Android hardware. Data loss, duplicate submissions, or silent overwrites are unacceptable.

## Decision
1. Use **SQLCipher** (encrypted SQLite) in Flutter for all local drafts, queued reports, and metadata, with the database encryption key generated cryptographically and stored in platform-backed secure storage (`Android Keystore` / `iOS Keychain`).
2. Generate stable client UUIDs offline (`client_record_id`) for every draft incident and evidence attachment.
3. Implement an explicit local outbox state machine: `draft` -> `queued` -> `uploading` -> `synchronised`, plus `failed`, `conflict`, and `requires_user_action`.
4. Require an `Idempotency-Key` header on all sync submission endpoints, backed by a MySQL unique constraint on `(tenant_id, idempotency_key)` storing the canonical response so retries never create duplicate reports or evidence records.
5. Enforce optimistic concurrency (`version` / `client_base_version`) so stale offline updates return `409 Conflict` instead of silently overwriting newer server data.
6. Retain local records until explicit server acknowledgement is persisted and local retention rules allow cleanup.

## Consequences
- **Positive:** Zero silent data loss, deterministic retry safety on flaky networks, and protection of sensitive drafts on lost/stolen devices.
- **Negative / Mitigation:** Background execution on Android/iOS can be throttled by the OS; documentation and UI will clearly show sync status and provide foreground manual/automatic retry.
