import 'package:path/path.dart' as p;
import 'package:sqflite_sqlcipher/sqflite.dart';
import 'offline_incident.dart';
import 'secure_key_manager.dart';
import 'sync_state.dart';

abstract class OfflineIncidentRepository {
  Future<void> upsert(OfflineIncidentRecord record);
  Future<OfflineIncidentRecord?> findByClientId(String clientRecordId);
  Future<List<OfflineIncidentRecord>> listAll({String? tenantCode});
  Future<List<OfflineIncidentRecord>> listPendingOutbox({String? tenantCode});
  Future<void> deleteIfSynchronised(String clientRecordId);
}

/// Production encrypted SQLite repository powered by SQLCipher.
/// Encryption passphrase is fetched exclusively from [SecureKeyManager]
/// (Android Keystore / iOS Keychain).
class SqlCipherIncidentRepository implements OfflineIncidentRepository {
  SqlCipherIncidentRepository({required this.keyManager});

  static const String _table = 'offline_incidents';
  final SecureKeyManager keyManager;
  Database? _db;

  Future<Database> _open() async {
    if (_db != null) return _db!;

    final dbDir = await getDatabasesPath();
    final dbPath = p.join(dbDir, 'borderwatch_encrypted.db');
    final passphrase = await keyManager.getOrCreateDatabaseKey();

    _db = await openDatabase(
      dbPath,
      password: passphrase,
      version: 1,
      onCreate: (db, version) async {
        await db.execute('''
          CREATE TABLE $_table (
            client_record_id TEXT PRIMARY KEY,
            idempotency_key TEXT NOT NULL UNIQUE,
            tenant_code TEXT NOT NULL,
            category_code TEXT NOT NULL,
            title TEXT NOT NULL,
            description TEXT NOT NULL,
            border_area TEXT,
            location_description TEXT,
            latitude REAL,
            longitude REAL,
            occurred_at_utc TEXT NOT NULL,
            reported_at_utc TEXT NOT NULL,
            sync_state TEXT NOT NULL,
            local_version INTEGER NOT NULL DEFAULT 1,
            server_uuid TEXT,
            server_reference TEXT,
            last_error TEXT,
            retry_count INTEGER NOT NULL DEFAULT 0,
            synced_at_utc TEXT
          )
        ''');
        await db.execute(
          'CREATE INDEX idx_offline_incidents_tenant_state ON $_table (tenant_code, sync_state)',
        );
      },
    );
    return _db!;
  }

  @override
  Future<void> upsert(OfflineIncidentRecord record) async {
    final db = await _open();
    await db.insert(
      _table,
      record.toSqlMap(),
      conflictAlgorithm: ConflictAlgorithm.replace,
    );
  }

  @override
  Future<OfflineIncidentRecord?> findByClientId(String clientRecordId) async {
    final db = await _open();
    final rows = await db.query(
      _table,
      where: 'client_record_id = ?',
      whereArgs: [clientRecordId],
      limit: 1,
    );
    if (rows.isEmpty) return null;
    return OfflineIncidentRecord.fromSqlMap(rows.first);
  }

  @override
  Future<List<OfflineIncidentRecord>> listAll({String? tenantCode}) async {
    final db = await _open();
    final rows = await db.query(
      _table,
      where: tenantCode != null ? 'tenant_code = ?' : null,
      whereArgs: tenantCode != null ? [tenantCode] : null,
      orderBy: 'reported_at_utc DESC',
    );
    return rows.map(OfflineIncidentRecord.fromSqlMap).toList();
  }

  @override
  Future<List<OfflineIncidentRecord>> listPendingOutbox({
    String? tenantCode,
  }) async {
    final db = await _open();
    final where = tenantCode != null
        ? 'tenant_code = ? AND sync_state IN (?, ?)'
        : 'sync_state IN (?, ?)';
    final args = tenantCode != null
        ? [tenantCode, SyncState.queued.code, SyncState.failed.code]
        : [SyncState.queued.code, SyncState.failed.code];

    final rows = await db.query(
      _table,
      where: where,
      whereArgs: args,
      orderBy: 'reported_at_utc ASC',
    );
    return rows.map(OfflineIncidentRecord.fromSqlMap).toList();
  }

  @override
  Future<void> deleteIfSynchronised(String clientRecordId) async {
    final db = await _open();
    await db.delete(
      _table,
      where: 'client_record_id = ? AND sync_state = ?',
      whereArgs: [clientRecordId, SyncState.synchronised.code],
    );
  }
}

/// Deterministic in-memory repository for unit/widget testing and headless runs.
class InMemoryIncidentRepository implements OfflineIncidentRepository {
  final Map<String, OfflineIncidentRecord> _records = {};

  @override
  Future<void> upsert(OfflineIncidentRecord record) async {
    _records[record.clientRecordId] = record;
  }

  @override
  Future<OfflineIncidentRecord?> findByClientId(String clientRecordId) async {
    return _records[clientRecordId];
  }

  @override
  Future<List<OfflineIncidentRecord>> listAll({String? tenantCode}) async {
    final values = _records.values.where(
      (r) => tenantCode == null || r.tenantCode == tenantCode,
    );
    final list = values.toList()
      ..sort((a, b) => b.reportedAtUtc.compareTo(a.reportedAtUtc));
    return list;
  }

  @override
  Future<List<OfflineIncidentRecord>> listPendingOutbox({
    String? tenantCode,
  }) async {
    final values = _records.values.where(
      (r) =>
          (tenantCode == null || r.tenantCode == tenantCode) &&
          (r.syncState == SyncState.queued || r.syncState == SyncState.failed),
    );
    final list = values.toList()
      ..sort((a, b) => a.reportedAtUtc.compareTo(b.reportedAtUtc));
    return list;
  }

  @override
  Future<void> deleteIfSynchronised(String clientRecordId) async {
    final existing = _records[clientRecordId];
    if (existing != null && existing.syncState == SyncState.synchronised) {
      _records.remove(clientRecordId);
    }
  }
}
