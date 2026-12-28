import 'sync_state.dart';

class OfflineIncidentRecord {
  const OfflineIncidentRecord({
    required this.clientRecordId,
    required this.idempotencyKey,
    required this.tenantCode,
    required this.categoryCode,
    required this.title,
    required this.description,
    required this.occurredAtUtc,
    required this.reportedAtUtc,
    required this.syncState,
    this.borderArea,
    this.locationDescription,
    this.latitude,
    this.longitude,
    this.localVersion = 1,
    this.serverUuid,
    this.serverReference,
    this.lastError,
    this.retryCount = 0,
    this.syncedAtUtc,
  });

  final String clientRecordId;
  final String idempotencyKey;
  final String tenantCode;
  final String categoryCode;
  final String title;
  final String description;
  final String? borderArea;
  final String? locationDescription;
  final double? latitude;
  final double? longitude;
  final DateTime occurredAtUtc;
  final DateTime reportedAtUtc;
  final SyncState syncState;
  final int localVersion;
  final String? serverUuid;
  final String? serverReference;
  final String? lastError;
  final int retryCount;
  final DateTime? syncedAtUtc;

  OfflineIncidentRecord copyWith({
    SyncState? syncState,
    String? title,
    String? description,
    String? borderArea,
    String? locationDescription,
    double? latitude,
    double? longitude,
    int? localVersion,
    String? serverUuid,
    String? serverReference,
    String? lastError,
    bool clearError = false,
    int? retryCount,
    DateTime? syncedAtUtc,
  }) {
    return OfflineIncidentRecord(
      clientRecordId: clientRecordId,
      idempotencyKey: idempotencyKey,
      tenantCode: tenantCode,
      categoryCode: categoryCode,
      title: title ?? this.title,
      description: description ?? this.description,
      borderArea: borderArea ?? this.borderArea,
      locationDescription: locationDescription ?? this.locationDescription,
      latitude: latitude ?? this.latitude,
      longitude: longitude ?? this.longitude,
      occurredAtUtc: occurredAtUtc,
      reportedAtUtc: reportedAtUtc,
      syncState: syncState ?? this.syncState,
      localVersion: localVersion ?? this.localVersion,
      serverUuid: serverUuid ?? this.serverUuid,
      serverReference: serverReference ?? this.serverReference,
      lastError: clearError ? null : (lastError ?? this.lastError),
      retryCount: retryCount ?? this.retryCount,
      syncedAtUtc: syncedAtUtc ?? this.syncedAtUtc,
    );
  }

  Map<String, Object?> toApiPayload() {
    return {
      'client_record_id': clientRecordId,
      'category_code': categoryCode,
      'title': title,
      'description': description,
      if (borderArea != null && borderArea!.isNotEmpty) 'border_area': borderArea,
      if (locationDescription != null && locationDescription!.isNotEmpty)
        'location_description': locationDescription,
      if (latitude != null && longitude != null) ...{
        'latitude': latitude,
        'longitude': longitude,
      },
      'occurred_at': occurredAtUtc.toUtc().toIso8601String(),
      'reported_at': reportedAtUtc.toUtc().toIso8601String(),
      'is_draft': false,
    };
  }

  Map<String, Object?> toSqlMap() {
    return {
      'client_record_id': clientRecordId,
      'idempotency_key': idempotencyKey,
      'tenant_code': tenantCode,
      'category_code': categoryCode,
      'title': title,
      'description': description,
      'border_area': borderArea,
      'location_description': locationDescription,
      'latitude': latitude,
      'longitude': longitude,
      'occurred_at_utc': occurredAtUtc.toUtc().toIso8601String(),
      'reported_at_utc': reportedAtUtc.toUtc().toIso8601String(),
      'sync_state': syncState.code,
      'local_version': localVersion,
      'server_uuid': serverUuid,
      'server_reference': serverReference,
      'last_error': lastError,
      'retry_count': retryCount,
      'synced_at_utc': syncedAtUtc?.toUtc().toIso8601String(),
    };
  }

  factory OfflineIncidentRecord.fromSqlMap(Map<String, Object?> row) {
    return OfflineIncidentRecord(
      clientRecordId: row['client_record_id']! as String,
      idempotencyKey: row['idempotency_key']! as String,
      tenantCode: row['tenant_code']! as String,
      categoryCode: row['category_code']! as String,
      title: row['title']! as String,
      description: row['description']! as String,
      borderArea: row['border_area'] as String?,
      locationDescription: row['location_description'] as String?,
      latitude: (row['latitude'] as num?)?.toDouble(),
      longitude: (row['longitude'] as num?)?.toDouble(),
      occurredAtUtc: DateTime.parse(row['occurred_at_utc']! as String).toUtc(),
      reportedAtUtc: DateTime.parse(row['reported_at_utc']! as String).toUtc(),
      syncState: SyncState.fromCode(row['sync_state']! as String),
      localVersion: (row['local_version'] as int?) ?? 1,
      serverUuid: row['server_uuid'] as String?,
      serverReference: row['server_reference'] as String?,
      lastError: row['last_error'] as String?,
      retryCount: (row['retry_count'] as int?) ?? 0,
      syncedAtUtc: row['synced_at_utc'] != null
          ? DateTime.parse(row['synced_at_utc']! as String).toUtc()
          : null,
    );
  }
}
