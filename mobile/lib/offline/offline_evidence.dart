import 'dart:convert';
import 'package:crypto/crypto.dart';
import 'sync_state.dart';

/// Represents an offline evidence file attached to an [OfflineIncidentRecord].
/// Stores local path + pre-computed client SHA-256 hash in the encrypted SQLCipher DB
/// and tracks its upload state independently until acknowledged by the server.
class OfflineEvidenceAttachment {
  const OfflineEvidenceAttachment({
    required this.attachmentId,
    required this.clientRecordId,
    required this.filename,
    required this.localFilePath,
    required this.clientSha256,
    required this.fileSizeBytes,
    required this.syncState,
    this.serverEvidenceUuid,
    this.lastError,
  });

  final String attachmentId;
  final String clientRecordId;
  final String filename;
  final String localFilePath;
  final String clientSha256;
  final int fileSizeBytes;
  final SyncState syncState;
  final String? serverEvidenceUuid;
  final String? lastError;

  static String computeSha256(List<int> bytes) => sha256.convert(bytes).toString();

  static String computeSha256FromUtf8(String text) =>
      sha256.convert(utf8.encode(text)).toString();

  OfflineEvidenceAttachment copyWith({
    SyncState? syncState,
    String? serverEvidenceUuid,
    String? lastError,
    bool clearError = false,
  }) {
    return OfflineEvidenceAttachment(
      attachmentId: attachmentId,
      clientRecordId: clientRecordId,
      filename: filename,
      localFilePath: localFilePath,
      clientSha256: clientSha256,
      fileSizeBytes: fileSizeBytes,
      syncState: syncState ?? this.syncState,
      serverEvidenceUuid: serverEvidenceUuid ?? this.serverEvidenceUuid,
      lastError: clearError ? null : (lastError ?? this.lastError),
    );
  }
}
