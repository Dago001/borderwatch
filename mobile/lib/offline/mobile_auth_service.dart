import 'dart:convert';
import 'package:http/http.dart' as http;
import 'secure_key_manager.dart';

class MobileAuthResult {
  const MobileAuthResult({
    required this.accessToken,
    required this.email,
    required this.mfaEnrollmentRequired,
    this.tenantCode,
  });

  final String accessToken;
  final String email;
  final bool mfaEnrollmentRequired;
  final String? tenantCode;
}

abstract class MobileAuthClient {
  Future<MobileAuthResult> signIn({
    required Uri apiBaseUri,
    required String email,
    required String password,
    String? mfaCode,
  });
}

class HttpMobileAuthClient implements MobileAuthClient {
  HttpMobileAuthClient({http.Client? client})
      : _client = client ?? http.Client();

  final http.Client _client;

  @override
  Future<MobileAuthResult> signIn({
    required Uri apiBaseUri,
    required String email,
    required String password,
    String? mfaCode,
  }) async {
    final response = await _client.post(
      apiBaseUri.resolve('/api/v1/auth/login'),
      headers: const {
        'Content-Type': 'application/json',
        'Accept': 'application/json',
      },
      body: jsonEncode({
        'email': email.trim(),
        'password': password,
        'device_name': 'borderwatch-flutter-mobile',
        if (mfaCode != null && mfaCode.trim().isNotEmpty)
          'mfa_code': mfaCode.trim(),
      }),
    );

    final body = jsonDecode(response.body) as Map<String, dynamic>;
    if (response.statusCode != 200) {
      throw StateError(
        (body['detail'] as String?) ??
            (body['title'] as String?) ??
            'Sign-in failed (HTTP ${response.statusCode}).',
      );
    }

    final user = body['user'] as Map<String, dynamic>? ?? const {};
    final memberships = user['memberships'] as List<dynamic>? ?? const [];
    final firstTenant = memberships.isNotEmpty
        ? (memberships.first as Map<String, dynamic>)['tenant_code'] as String?
        : null;

    return MobileAuthResult(
      accessToken: body['access_token'] as String,
      email: (user['email'] as String?) ?? email,
      mfaEnrollmentRequired: (body['mfa_enrollment_required'] as bool?) ?? false,
      tenantCode: firstTenant,
    );
  }
}

/// Coordinates officer sign-in and stores the Sanctum bearer token exclusively
/// in platform-backed [SecureKeyManager] (Android Keystore / iOS Keychain).
class MobileAuthService {
  MobileAuthService({
    required this.keyManager,
    required this.authClient,
    required this.apiBaseUri,
  });

  final SecureKeyManager keyManager;
  final MobileAuthClient authClient;
  final Uri apiBaseUri;

  Future<MobileAuthResult> signIn({
    required String email,
    required String password,
    String? mfaCode,
  }) async {
    final result = await authClient.signIn(
      apiBaseUri: apiBaseUri,
      email: email,
      password: password,
      mfaCode: mfaCode,
    );
    await keyManager.saveAuthToken(result.accessToken);
    return result;
  }

  Future<String?> currentToken() => keyManager.readAuthToken();

  Future<void> signOut() => keyManager.clearAuthToken();
}
