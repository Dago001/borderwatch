# BORDERWATCH — Offline-First Mobile & Synchronisation Design

**Document Version:** 0.1.0 (Stage 6)

---

## 1. Local Encrypted Storage & Key Management

- **Database Engine:** SQLite with **SQLCipher** (`sqflite_sqlcipher`) for full at-rest encryption of offline incident drafts, outbox queues, and metadata.
- **Key Storage:** A cryptographically random 256-bit key is generated via `Random.secure()` and stored exclusively inside platform-backed secure storage (`flutter_secure_storage` backed by **Android Keystore / EncryptedSharedPreferences** and **iOS Keychain**).
- **Zero Plaintext Credentials:** Sanctum bearer tokens and encryption passphrases are never persisted in plain SQLite or source code.

---

## 2. Explicit 7-State Outbox State Machine

Every offline incident record tracks its exact lifecycle state:

| State | Code | Meaning |
|---|---|---|
| Draft | `draft` | Saved locally by officer; not yet eligible for upload |
| Queued | `queued` | Ready in local outbox for next sync cycle |
| Uploading | `uploading` | Active HTTP transmission in progress |
| Synchronised | `synchronised` | Explicitly acknowledged by server (`200`/`201` with server UUID & reference) |
| Failed | `failed` | Transient network or `5xx` error; retained locally and eligible for retry |
| Conflict | `conflict` | Server returned `409 Conflict` (stale version); requires human review, never silently overwrites |
| Requires User Action | `requires_user_action` | Auth expired (`401`), forbidden (`403`), or validation error (`422`) |

---

## 3. Idempotency & Conflict Resolution

1. **Client-Generated Identifiers:** Each draft receives a stable UUIDv4 `client_record_id` and a dedicated UUIDv4 `idempotency_key` before any network request is made.
2. **Server Deduplication:** `POST /api/v1/incidents` sends `Idempotency-Key`. MySQL 8.4 enforces `UNIQUE (tenant_id, idempotency_key)` and returns the original response (`X-Idempotent-Replay: true`) on retries, preventing duplicate records.
3. **No Silent Overwrites:** Amendments send `expected_version`. If the server version has advanced, the backend returns `409 Conflict` and the mobile client marks the item `conflict`.
4. **Local Retention Guarantee:** Local records are never deleted until explicit server acknowledgement (`synchronised`) is persisted and the applicable retention policy permits cleanup.

---

## 4. Mobile Operating System Background Execution Limitations

BORDERWATCH does **not** claim guaranteed background synchronisation:
- **Android (Doze Mode, App Standby, OEM battery savers):** Background `WorkManager` tasks may be deferred or throttled on low-cost Android devices in remote areas.
- **iOS (`BGAppRefreshTask` / `BGProcessingTask`):** iOS schedules background execution opportunistically based on battery, charging, and usage patterns.
- **Mitigation:** Foreground automatic retry on connectivity restoration, manual "Sync Now" controls, and a persistent visible outbox counter ensure officers always know what is queued versus synchronised.
