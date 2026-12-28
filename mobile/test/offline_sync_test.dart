import 'dart:convert';
import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:borderwatch_mobile/offline/offline_repository.dart';
import 'package:borderwatch_mobile/offline/secure_key_manager.dart';
import 'package:borderwatch_mobile/offline/sync_engine.dart';
import 'package:borderwatch_mobile/offline/sync_state.dart';

class _FakeSecretStore implements KeyValueSecretStore {
  final Map<String, String> _data = {};

  @override
  Future<String?> read(String key) async => _data[key];

  @override
  Future<void> write(String key, String value) async {
    _data[key] = value;
  }

  @override
  Future<void> delete(String key) async {
    _data.remove(key);
  }
}

class _StubTransport implements IncidentSyncTransport {
  _StubTransport(this.handler);

  final Future<http.Response> Function({
    required Uri endpoint,
    required String bearerToken,
    required String idempotencyKey,
    required String tenantCode,
    required Map<String, Object?> payload,
  }) handler;

  final List<String> sentIdempotencyKeys = [];

  @override
  Future<http.Response> submitIncident({
    required Uri endpoint,
    required String bearerToken,
    required String idempotencyKey,
    required String tenantCode,
    required Map<String, Object?> payload,
  }) {
    sentIdempotencyKeys.add(idempotencyKey);
    return handler(
      endpoint: endpoint,
      bearerToken: bearerToken,
      idempotencyKey: idempotencyKey,
      tenantCode: tenantCode,
      payload: payload,
    );
  }
}

void main() {
  test('SecureKeyManager generates 256-bit hex key and persists it in secure store',
      () async {
    final store = _FakeSecretStore();
    final manager = SecureKeyManager(store: store);

    final key1 = await manager.getOrCreateDatabaseKey();
    final key2 = await manager.getOrCreateDatabaseKey();

    expect(key1.length, 64);
    expect(RegExp(r'^[0-9a-f]{64}$').hasMatch(key1), isTrue);
    expect(key2, key1);
  });

  test('offline draft -> queued -> synchronised with idempotency key and local retention guard',
      () async {
    final repo = InMemoryIncidentRepository();
    final transport = _StubTransport(({
      required endpoint,
      required bearerToken,
      required idempotencyKey,
      required tenantCode,
      required payload,
    }) async {
      return http.Response(
        jsonEncode({
          'data': {
            'uuid': '01940f2e-3b5c-7a8e-b1c2-9d0e1f2a3b4c',
            'reference_number': 'BW-20261228-ABC123',
          },
        }),
        201,
      );
    });

    final engine = SyncEngine(
      repository: repo,
      transport: transport,
      apiBaseUri: Uri.parse('https://api.borderwatch.test'),
    );

    final draft = await engine.createDraft(
      tenantCode: 'ng-pilot',
      categoryCode: 'suspicious_activity',
      title: 'Offline Sector Observation',
      description: 'Captured without network connectivity.',
    );
    expect(draft.syncState, SyncState.draft);

    // Retention guard: unsynchronised draft cannot be deleted by cleanup
    await repo.deleteIfSynchronised(draft.clientRecordId);
    expect(await repo.findByClientId(draft.clientRecordId), isNotNull);

    await engine.queueForSync(draft.clientRecordId);
    final summary = await engine.syncPending(
      bearerToken: 'test-token',
      tenantCode: 'ng-pilot',
    );

    expect(summary.attempted, 1);
    expect(summary.synchronised, 1);
    expect(transport.sentIdempotencyKeys, [draft.idempotencyKey]);

    final synced = await repo.findByClientId(draft.clientRecordId);
    expect(synced?.syncState, SyncState.synchronised);
    expect(synced?.serverReference, 'BW-20261228-ABC123');

    // Now cleanup is permitted once explicitly synchronised
    await repo.deleteIfSynchronised(draft.clientRecordId);
    expect(await repo.findByClientId(draft.clientRecordId), isNull);
  });

  test('failed upload NEVER becomes marked as synchronised and preserves idempotency key on retry',
      () async {
    final repo = InMemoryIncidentRepository();
    var attempts = 0;
    final transport = _StubTransport(({
      required endpoint,
      required bearerToken,
      required idempotencyKey,
      required tenantCode,
      required payload,
    }) async {
      attempts++;
      if (attempts == 1) {
        throw Exception('No cellular signal');
      }
      return http.Response('{"detail":"Temporary outage"}', 503);
    });

    final engine = SyncEngine(
      repository: repo,
      transport: transport,
      apiBaseUri: Uri.parse('https://api.borderwatch.test'),
    );

    final draft = await engine.createDraft(
      tenantCode: 'ng-pilot',
      categoryCode: 'infrastructure_damage',
      title: 'Damaged Marker',
      description: 'Network dropped mid-upload.',
    );
    await engine.queueForSync(draft.clientRecordId);

    // First attempt: network exception -> failed
    final run1 = await engine.syncPending(bearerToken: 'token');
    expect(run1.failed, 1);
    expect(run1.synchronised, 0);

    var current = await repo.findByClientId(draft.clientRecordId);
    expect(current?.syncState, SyncState.failed);
    expect(current?.retryCount, 1);

    // Second attempt: 503 error -> still failed, same idempotency key reused
    final run2 = await engine.syncPending(bearerToken: 'token');
    expect(run2.failed, 1);
    expect(run2.synchronised, 0);

    current = await repo.findByClientId(draft.clientRecordId);
    expect(current?.syncState, SyncState.failed);
    expect(current?.retryCount, 2);
    expect(transport.sentIdempotencyKeys, [
      draft.idempotencyKey,
      draft.idempotencyKey,
    ]);
  });

  test('409 Conflict transitions record to conflict and 401 transitions to requiresUserAction',
      () async {
    final repo = InMemoryIncidentRepository();
    var call = 0;
    final transport = _StubTransport(({
      required endpoint,
      required bearerToken,
      required idempotencyKey,
      required tenantCode,
      required payload,
    }) async {
      call++;
      if (call == 1) {
        return http.Response(
          jsonEncode({'detail': 'Server record version is newer.'}),
          409,
        );
      }
      return http.Response(
        jsonEncode({'detail': 'Session expired.'}),
        401,
      );
    });

    final engine = SyncEngine(
      repository: repo,
      transport: transport,
      apiBaseUri: Uri.parse('https://api.borderwatch.test'),
    );

    final d1 = await engine.createDraft(
      tenantCode: 'ng-pilot',
      categoryCode: 'suspicious_activity',
      title: 'Conflicting Report',
      description: 'Edited offline after server change.',
    );
    final d2 = await engine.createDraft(
      tenantCode: 'ng-pilot',
      categoryCode: 'suspicious_activity',
      title: 'Expired Session Report',
      description: 'Submitted with revoked token.',
    );

    await engine.queueForSync(d1.clientRecordId);
    await engine.queueForSync(d2.clientRecordId);

    final summary = await engine.syncPending(bearerToken: 'expired-token');
    expect(summary.conflicts, 1);
    expect(summary.requiresUserAction, 1);

    expect((await repo.findByClientId(d1.clientRecordId))?.syncState,
        SyncState.conflict);
    expect((await repo.findByClientId(d2.clientRecordId))?.syncState,
        SyncState.requiresUserAction);

    // Explicit officer conflict resolution increments version and re-queues
    final resolved = await engine.resolveConflictRequeue(
      d1.clientRecordId,
      updatedDescription: 'Merged description after supervisor comparison.',
    );
    expect(resolved.syncState, SyncState.queued);
    expect(resolved.localVersion, 2);
  });
}
