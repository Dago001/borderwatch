import 'dart:convert';
import 'package:http/http.dart' as http;
import 'package:uuid/uuid.dart';
import 'offline_incident.dart';
import 'offline_repository.dart';
import 'sync_state.dart';

class SyncRunSummary {
  const SyncRunSummary({
    required this.attempted,
    required this.synchronised,
    required this.failed,
    required this.conflicts,
    required this.requiresUserAction,
  });

  final int attempted;
  final int synchronised;
  final int failed;
  final int conflicts;
  final int requiresUserAction;
}

abstract class IncidentSyncTransport {
  Future<http.Response> submitIncident({
    required Uri endpoint,
    required String bearerToken,
    required String idempotencyKey,
    required String tenantCode,
    required Map<String, Object?> payload,
  });
}

class HttpIncidentSyncTransport implements IncidentSyncTransport {
  HttpIncidentSyncTransport({http.Client? client})
      : _client = client ?? http.Client();

  final http.Client _client;

  @override
  Future<http.Response> submitIncident({
    required Uri endpoint,
    required String bearerToken,
    required String idempotencyKey,
    required String tenantCode,
    required Map<String, Object?> payload,
  }) {
    return _client.post(
      endpoint,
      headers: {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
        'Authorization': 'Bearer $bearerToken',
        'Idempotency-Key': idempotencyKey,
        'X-Tenant-Code': tenantCode,
      },
      body: jsonEncode(payload),
    );
  }
}

class SyncEngine {
  SyncEngine({
    required this.repository,
    required this.transport,
    required this.apiBaseUri,
    Uuid? uuid,
  }) : _uuid = uuid ?? const Uuid();

  final OfflineIncidentRepository repository;
  final IncidentSyncTransport transport;
  final Uri apiBaseUri;
  final Uuid _uuid;

  Future<OfflineIncidentRecord> createDraft({
    required String tenantCode,
    required String categoryCode,
    required String title,
    required String description,
    String? borderArea,
    String? locationDescription,
    double? latitude,
    double? longitude,
    DateTime? occurredAtUtc,
  }) async {
    final now = DateTime.now().toUtc();
    final record = OfflineIncidentRecord(
      clientRecordId: _uuid.v4(),
      idempotencyKey: _uuid.v4(),
      tenantCode: tenantCode,
      categoryCode: categoryCode,
      title: title,
      description: description,
      borderArea: borderArea,
      locationDescription: locationDescription,
      latitude: latitude,
      longitude: longitude,
      occurredAtUtc: (occurredAtUtc ?? now).toUtc(),
      reportedAtUtc: now,
      syncState: SyncState.draft,
    );

    await repository.upsert(record);
    return record;
  }

  Future<OfflineIncidentRecord> queueForSync(String clientRecordId) async {
    final existing = await repository.findByClientId(clientRecordId);
    if (existing == null) {
      throw StateError('Offline incident $clientRecordId not found.');
    }
    if (existing.syncState == SyncState.synchronised) {
      return existing;
    }

    final queued = existing.copyWith(
      syncState: SyncState.queued,
      clearError: true,
    );
    await repository.upsert(queued);
    return queued;
  }

  Future<SyncRunSummary> syncPending({
    required String bearerToken,
    String? tenantCode,
  }) async {
    final pending = await repository.listPendingOutbox(tenantCode: tenantCode);
    var synchronised = 0;
    var failed = 0;
    var conflicts = 0;
    var requiresUserAction = 0;

    final endpoint = apiBaseUri.resolve('/api/v1/incidents');

    for (final record in pending) {
      // Persist uploading state before attempting network I/O
      final uploading = record.copyWith(
        syncState: SyncState.uploading,
        clearError: true,
      );
      await repository.upsert(uploading);

      try {
        final response = await transport.submitIncident(
          endpoint: endpoint,
          bearerToken: bearerToken,
          idempotencyKey: uploading.idempotencyKey,
          tenantCode: uploading.tenantCode,
          payload: uploading.toApiPayload(),
        );

        if (response.statusCode == 200 || response.statusCode == 201) {
          final decoded = jsonDecode(response.body) as Map<String, dynamic>;
          final data = decoded['data'] as Map<String, dynamic>?;
          final serverUuid = data?['uuid'] as String?;
          final serverRef = data?['reference_number'] as String?;

          if (serverUuid == null || serverUuid.isEmpty) {
            // Never mark synchronised without explicit server acknowledgement
            await repository.upsert(
              uploading.copyWith(
                syncState: SyncState.failed,
                retryCount: uploading.retryCount + 1,
                lastError: 'Server response missing incident UUID acknowledgement.',
              ),
            );
            failed++;
            continue;
          }

          await repository.upsert(
            uploading.copyWith(
              syncState: SyncState.synchronised,
              serverUuid: serverUuid,
              serverReference: serverRef,
              syncedAtUtc: DateTime.now().toUtc(),
              clearError: true,
            ),
          );
          synchronised++;
        } else if (response.statusCode == 409) {
          await repository.upsert(
            uploading.copyWith(
              syncState: SyncState.conflict,
              lastError: _extractProblemDetail(response.body) ??
                  'Version conflict detected on server. Review before retrying.',
            ),
          );
          conflicts++;
        } else if (response.statusCode == 401 ||
            response.statusCode == 403 ||
            response.statusCode == 422) {
          await repository.upsert(
            uploading.copyWith(
              syncState: SyncState.requiresUserAction,
              lastError: _extractProblemDetail(response.body) ??
                  'Action required (HTTP ${response.statusCode}).',
            ),
          );
          requiresUserAction++;
        } else {
          await repository.upsert(
            uploading.copyWith(
              syncState: SyncState.failed,
              retryCount: uploading.retryCount + 1,
              lastError: 'Server error (HTTP ${response.statusCode}). Will retry.',
            ),
          );
          failed++;
        }
      } catch (e) {
        // Network failure: NEVER mark as synchronised; preserve locally in failed state
        await repository.upsert(
          uploading.copyWith(
            syncState: SyncState.failed,
            retryCount: uploading.retryCount + 1,
            lastError: 'Network unavailable: $e',
          ),
        );
        failed++;
      }
    }

    return SyncRunSummary(
      attempted: pending.length,
      synchronised: synchronised,
      failed: failed,
      conflicts: conflicts,
      requiresUserAction: requiresUserAction,
    );
  }

  /// Explicit officer-driven conflict resolution: increments localVersion and
  /// re-queues the record after human inspection (never silently overwrites).
  Future<OfflineIncidentRecord> resolveConflictRequeue(
    String clientRecordId, {
    required String updatedDescription,
  }) async {
    final existing = await repository.findByClientId(clientRecordId);
    if (existing == null) {
      throw StateError('Offline incident $clientRecordId not found.');
    }

    final resolved = existing.copyWith(
      description: updatedDescription,
      localVersion: existing.localVersion + 1,
      syncState: SyncState.queued,
      clearError: true,
    );
    await repository.upsert(resolved);
    return resolved;
  }

  String? _extractProblemDetail(String body) {
    try {
      final map = jsonDecode(body) as Map<String, dynamic>;
      final detail = map['detail'];
      return detail is String && detail.isNotEmpty ? detail : null;
    } catch (_) {
      return null;
    }
  }
}
