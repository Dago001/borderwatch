import 'package:material_ui/material_ui.dart';
import 'offline/mobile_auth_service.dart';
import 'offline/offline_incident.dart';
import 'offline/offline_repository.dart';
import 'offline/secure_key_manager.dart';
import 'offline/sync_engine.dart';
import 'offline/sync_state.dart';
import 'theme/tenant_theme.dart';

void main() {
  WidgetsFlutterBinding.ensureInitialized();
  const apiUrl = String.fromEnvironment(
    'BORDERWATCH_API_URL',
    defaultValue: 'http://10.0.2.2:8000',
  );
  final baseUri = Uri.parse(apiUrl);
  final keyManager = SecureKeyManager();
  final repository = SqlCipherIncidentRepository(keyManager: keyManager);
  final syncEngine = SyncEngine(
    repository: repository,
    transport: HttpIncidentSyncTransport(),
    apiBaseUri: baseUri,
  );
  final authService = MobileAuthService(
    keyManager: keyManager,
    authClient: HttpMobileAuthClient(),
    apiBaseUri: baseUri,
  );

  runApp(
    BorderWatchApp(
      repository: repository,
      syncEngine: syncEngine,
      authService: authService,
    ),
  );
}

class BorderWatchApp extends StatefulWidget {
  const BorderWatchApp({
    super.key,
    this.initialTheme = BorderWatchTenantTheme.globalDefault,
    this.repository,
    this.syncEngine,
    this.authService,
  });

  final BorderWatchTenantTheme initialTheme;
  final OfflineIncidentRepository? repository;
  final SyncEngine? syncEngine;
  final MobileAuthService? authService;

  @override
  State<BorderWatchApp> createState() => _BorderWatchAppState();
}

class _BorderWatchAppState extends State<BorderWatchApp> {
  late BorderWatchTenantTheme _tenantTheme;
  late OfflineIncidentRepository _repository;
  late SyncEngine _syncEngine;
  MobileAuthService? _authService;

  int _selectedIndex = 0;
  List<OfflineIncidentRecord> _records = [];
  String? _bearerToken;
  String? _signedInEmail;
  String _syncBannerMessage = 'Offline-ready encrypted local queue active';
  bool _syncing = false;

  @override
  void initState() {
    super.initState();
    _tenantTheme = widget.initialTheme;
    _repository = widget.repository ?? InMemoryIncidentRepository();
    _syncEngine = widget.syncEngine ??
        SyncEngine(
          repository: _repository,
          transport: HttpIncidentSyncTransport(),
          apiBaseUri: Uri.parse('http://127.0.0.1:8000'),
        );
    _authService = widget.authService;
    _reloadRecords();
  }

  Future<void> _reloadRecords() async {
    final items = await _repository.listAll(tenantCode: _tenantTheme.tenantCode);
    if (!mounted) return;
    setState(() {
      _records = items;
    });
  }

  void _toggleTheme() {
    setState(() {
      _tenantTheme = _tenantTheme.key == TenantThemeKey.globalDefault
          ? BorderWatchTenantTheme.nigeriaPilotNds
          : BorderWatchTenantTheme.globalDefault;
    });
    _reloadRecords();
  }

  Future<void> _handleSignIn(String email, String password, String mfaCode) async {
    if (_authService == null) {
      setState(() {
        _syncBannerMessage = 'Configure BORDERWATCH_API_URL to authenticate online.';
      });
      return;
    }
    try {
      final result = await _authService!.signIn(
        email: email,
        password: password,
        mfaCode: mfaCode,
      );
      if (!mounted) return;
      setState(() {
        _bearerToken = result.accessToken;
        _signedInEmail = result.email;
        _syncBannerMessage = result.mfaEnrollmentRequired
            ? 'Signed in (MFA enrollment required on web/API before sync)'
            : 'Signed in as ${result.email} · Ready to sync';
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _syncBannerMessage = 'Sign-in error: $e';
      });
    }
  }

  Future<void> _handleSyncNow() async {
    if (_bearerToken == null || _bearerToken!.isEmpty) {
      setState(() {
        _syncBannerMessage = 'Sign in first to synchronise queued reports.';
      });
      return;
    }

    setState(() => _syncing = true);
    try {
      final summary = await _syncEngine.syncPending(
        bearerToken: _bearerToken!,
        tenantCode: _tenantTheme.tenantCode,
      );
      await _reloadRecords();
      if (!mounted) return;
      setState(() {
        _syncBannerMessage =
            'Sync complete: ${summary.synchronised} synced, ${summary.failed} failed, ${summary.conflicts} conflicts';
      });
    } finally {
      if (mounted) {
        setState(() => _syncing = false);
      }
    }
  }

  Future<void> _saveAndQueueReport({
    required String title,
    required String description,
    required String categoryCode,
    required bool queueImmediately,
  }) async {
    final draft = await _syncEngine.createDraft(
      tenantCode: _tenantTheme.tenantCode,
      categoryCode: categoryCode,
      title: title,
      description: description,
    );

    if (queueImmediately) {
      await _syncEngine.queueForSync(draft.clientRecordId);
    }

    await _reloadRecords();
    if (!mounted) return;
    setState(() {
      _syncBannerMessage = queueImmediately
          ? 'Report queued locally for idempotent sync'
          : 'Draft saved locally';
    });
  }

  Future<void> _resolveConflict(OfflineIncidentRecord record) async {
    await _syncEngine.resolveConflictRequeue(
      record.clientRecordId,
      updatedDescription: '${record.description} [Reviewed after conflict]',
    );
    await _reloadRecords();
    if (!mounted) return;
    setState(() {
      _syncBannerMessage = 'Conflict reviewed and re-queued for sync';
    });
  }

  @override
  Widget build(BuildContext context) {
    final queuedCount = _records
        .where((r) =>
            r.syncState == SyncState.queued || r.syncState == SyncState.failed)
        .length;

    return MaterialApp(
      title: 'BORDERWATCH',
      debugShowCheckedModeBanner: false,
      theme: _tenantTheme.toThemeData(),
      home: Scaffold(
        appBar: AppBar(
          title: Text(
            _tenantTheme.institutionName,
            style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 17),
          ),
          actions: [
            TextButton(
              onPressed: _syncing ? null : _handleSyncNow,
              child: Text(_syncing ? 'Syncing...' : 'Sync Now'),
            ),
            TextButton(
              onPressed: _toggleTheme,
              child: Text(
                _tenantTheme.key == TenantThemeKey.globalDefault
                    ? 'NG Pilot'
                    : 'Global',
              ),
            ),
          ],
        ),
        body: Column(
          crossAxisAlignment: CrossAxisAlignment.stretch,
          children: [
            if (_tenantTheme.pilotNotice != null)
              Container(
                color: const Color(0xFFFEF3C7),
                padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
                child: Text(
                  _tenantTheme.pilotNotice!,
                  style: const TextStyle(
                    color: Color(0xFF78350F),
                    fontSize: 12,
                    fontWeight: FontWeight.w600,
                  ),
                ),
              ),
            Container(
              color: const Color(0xFFDBEAFE),
              padding: const EdgeInsets.symmetric(horizontal: 16, vertical: 8),
              child: Row(
                children: [
                  const Icon(Icons.sync, size: 16, color: Color(0xFF1E3A8A)),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      '$_syncBannerMessage · Pending outbox: $queuedCount',
                      style: const TextStyle(
                        color: Color(0xFF1E3A8A),
                        fontSize: 12,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                  ),
                ],
              ),
            ),
            Expanded(
              child: _selectedIndex == 0
                  ? _OperationsOfflineView(
                      tenantTheme: _tenantTheme,
                      signedInEmail: _signedInEmail,
                      records: _records,
                      onSignIn: _handleSignIn,
                      onCreateReport: _saveAndQueueReport,
                      onResolveConflict: _resolveConflict,
                    )
                  : const _CommunityShellView(),
            ),
          ],
        ),
        bottomNavigationBar: NavigationBar(
          selectedIndex: _selectedIndex,
          onDestinationSelected: (index) => setState(() => _selectedIndex = index),
          destinations: const [
            NavigationDestination(
              icon: Icon(Icons.assignment_outlined),
              selectedIcon: Icon(Icons.assignment),
              label: 'Field Reports',
            ),
            NavigationDestination(
              icon: Icon(Icons.people_outline),
              selectedIcon: Icon(Icons.people),
              label: 'Community',
            ),
          ],
        ),
      ),
    );
  }
}

class _OperationsOfflineView extends StatefulWidget {
  const _OperationsOfflineView({
    required this.tenantTheme,
    required this.signedInEmail,
    required this.records,
    required this.onSignIn,
    required this.onCreateReport,
    required this.onResolveConflict,
  });

  final BorderWatchTenantTheme tenantTheme;
  final String? signedInEmail;
  final List<OfflineIncidentRecord> records;
  final Future<void> Function(String email, String password, String mfaCode) onSignIn;
  final Future<void> Function({
    required String title,
    required String description,
    required String categoryCode,
    required bool queueImmediately,
  }) onCreateReport;
  final Future<void> Function(OfflineIncidentRecord record) onResolveConflict;

  @override
  State<_OperationsOfflineView> createState() => _OperationsOfflineViewState();
}

class _OperationsOfflineViewState extends State<_OperationsOfflineView> {
  final _emailController = TextEditingController();
  final _passwordController = TextEditingController();
  final _mfaController = TextEditingController();
  final _titleController = TextEditingController();
  final _descriptionController = TextEditingController();

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    _mfaController.dispose();
    _titleController.dispose();
    _descriptionController.dispose();
    super.dispose();
  }

  Future<void> _submit({required bool queueImmediately}) async {
    final title = _titleController.text.trim();
    final desc = _descriptionController.text.trim();
    if (title.isEmpty || desc.isEmpty) return;

    await widget.onCreateReport(
      title: title,
      description: desc,
      categoryCode: 'suspicious_activity',
      queueImmediately: queueImmediately,
    );
    _titleController.clear();
    _descriptionController.clear();
  }

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(
          'Field Incident Workspace',
          style: Theme.of(context).textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w700,
              ),
        ),
        const SizedBox(height: 4),
        Text(
          'Tenant: ${widget.tenantTheme.tenantCode} · Timezone: ${widget.tenantTheme.timeZone}'
          '${widget.signedInEmail != null ? ' · Officer: ${widget.signedInEmail}' : ''}',
          style: const TextStyle(color: Color(0xFF374151)),
        ),
        const SizedBox(height: 12),
        if (widget.signedInEmail == null)
          ExpansionTile(
            title: const Text('Officer Online Sign-In (for Sync)'),
            children: [
              Padding(
                padding: const EdgeInsets.all(12),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    TextField(
                      controller: _emailController,
                      decoration: const InputDecoration(
                        labelText: 'Official email',
                        border: OutlineInputBorder(),
                      ),
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _passwordController,
                      obscureText: true,
                      decoration: const InputDecoration(
                        labelText: 'Password',
                        border: OutlineInputBorder(),
                      ),
                    ),
                    const SizedBox(height: 8),
                    TextField(
                      controller: _mfaController,
                      decoration: const InputDecoration(
                        labelText: 'TOTP MFA Code (optional)',
                        border: OutlineInputBorder(),
                      ),
                    ),
                    const SizedBox(height: 8),
                    FilledButton(
                      onPressed: () => widget.onSignIn(
                        _emailController.text,
                        _passwordController.text,
                        _mfaController.text,
                      ),
                      child: const Text('Sign In'),
                    ),
                  ],
                ),
              ),
            ],
          ),
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: Colors.white,
            border: Border.all(color: const Color(0xFFC5CED8)),
            borderRadius: BorderRadius.circular(4),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: [
              const Text(
                'New Offline Incident Report',
                style: TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
              ),
              const SizedBox(height: 12),
              TextField(
                key: const Key('offline-title-input'),
                controller: _titleController,
                decoration: const InputDecoration(
                  labelText: 'Incident title',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              TextField(
                key: const Key('offline-description-input'),
                controller: _descriptionController,
                maxLines: 3,
                decoration: const InputDecoration(
                  labelText: 'Observation details',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 12),
              Wrap(
                spacing: 8,
                runSpacing: 8,
                children: [
                  OutlinedButton(
                    onPressed: () => _submit(queueImmediately: false),
                    child: const Text('Save Draft'),
                  ),
                  FilledButton(
                    onPressed: () => _submit(queueImmediately: true),
                    child: const Text('Queue for Sync'),
                  ),
                ],
              ),
            ],
          ),
        ),
        const SizedBox(height: 16),
        Text(
          'Local Outbox & Drafts (${widget.records.length})',
          style: const TextStyle(fontWeight: FontWeight.w700, fontSize: 15),
        ),
        const SizedBox(height: 8),
        if (widget.records.isEmpty)
          const Text(
            'No local reports stored for this tenant yet.',
            style: TextStyle(color: Color(0xFF4B5563)),
          )
        else
          ...widget.records.map(
            (record) => Card(
              margin: const EdgeInsets.only(bottom: 8),
              child: ListTile(
                title: Text(record.title),
                subtitle: Text(
                  'State: ${record.syncState.label}'
                  '${record.serverReference != null ? ' · Ref: ${record.serverReference}' : ''}'
                  '${record.lastError != null ? '\n${record.lastError}' : ''}',
                ),
                trailing: record.syncState == SyncState.conflict
                    ? TextButton(
                        onPressed: () => widget.onResolveConflict(record),
                        child: const Text('Resolve'),
                      )
                    : null,
              ),
            ),
          ),
      ],
    );
  }
}

class _CommunityShellView extends StatelessWidget {
  const _CommunityShellView();

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(
          'Community Reporting',
          style: Theme.of(context).textTheme.titleLarge?.copyWith(
                fontWeight: FontWeight.w700,
              ),
        ),
        const SizedBox(height: 12),
        Container(
          padding: const EdgeInsets.all(16),
          decoration: BoxDecoration(
            color: const Color(0xFFFEF3C7),
            border: Border.all(color: const Color(0xFFD97706)),
            borderRadius: BorderRadius.circular(4),
          ),
          child: const Text(
            'For your safety, do not confront, follow, detain, or investigate suspected persons. BORDERWATCH is not an emergency dispatch service.',
            style: TextStyle(color: Color(0xFF78350F)),
          ),
        ),
      ],
    );
  }
}
