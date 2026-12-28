import 'dart:math';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

abstract class KeyValueSecretStore {
  Future<String?> read(String key);
  Future<void> write(String key, String value);
  Future<void> delete(String key);
}

class PlatformSecureSecretStore implements KeyValueSecretStore {
  PlatformSecureSecretStore()
      : _storage = const FlutterSecureStorage(
          aOptions: AndroidOptions(encryptedSharedPreferences: true),
          iOptions: IOSOptions(
            accessibility: KeychainAccessibility.first_unlock_this_device,
          ),
        );

  final FlutterSecureStorage _storage;

  @override
  Future<String?> read(String key) => _storage.read(key: key);

  @override
  Future<void> write(String key, String value) =>
      _storage.write(key: key, value: value);

  @override
  Future<void> delete(String key) => _storage.delete(key: key);
}

/// Manages the 256-bit SQLCipher encryption key and auth token strictly inside
/// platform-backed secure storage (Android Keystore / iOS Keychain).
/// Keys are never stored in plain SQLite or hardcoded in source.
class SecureKeyManager {
  SecureKeyManager({KeyValueSecretStore? store})
      : _store = store ?? PlatformSecureSecretStore();

  static const String _dbKeyName = 'borderwatch_sqlcipher_db_key_v1';
  static const String _authTokenName = 'borderwatch_auth_token_v1';

  final KeyValueSecretStore _store;

  Future<String> getOrCreateDatabaseKey() async {
    final existing = await _store.read(_dbKeyName);
    if (existing != null && existing.length == 64) {
      return existing;
    }

    final random = Random.secure();
    final bytes = List<int>.generate(32, (_) => random.nextInt(256));
    final hexKey = bytes
        .map((b) => b.toRadixString(16).padLeft(2, '0'))
        .join();

    await _store.write(_dbKeyName, hexKey);
    return hexKey;
  }

  Future<void> saveAuthToken(String token) =>
      _store.write(_authTokenName, token);

  Future<String?> readAuthToken() => _store.read(_authTokenName);

  Future<void> clearAuthToken() => _store.delete(_authTokenName);
}
