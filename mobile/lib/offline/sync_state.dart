enum SyncState {
  draft,
  queued,
  uploading,
  synchronised,
  failed,
  conflict,
  requiresUserAction;

  String get code => switch (this) {
        SyncState.draft => 'draft',
        SyncState.queued => 'queued',
        SyncState.uploading => 'uploading',
        SyncState.synchronised => 'synchronised',
        SyncState.failed => 'failed',
        SyncState.conflict => 'conflict',
        SyncState.requiresUserAction => 'requires_user_action',
      };

  String get label => switch (this) {
        SyncState.draft => 'Draft',
        SyncState.queued => 'Queued',
        SyncState.uploading => 'Uploading',
        SyncState.synchronised => 'Synchronised',
        SyncState.failed => 'Failed',
        SyncState.conflict => 'Conflict',
        SyncState.requiresUserAction => 'Requires Action',
      };

  static SyncState fromCode(String value) {
    return SyncState.values.firstWhere(
      (s) => s.code == value,
      orElse: () => SyncState.draft,
    );
  }
}
