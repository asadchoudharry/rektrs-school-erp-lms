import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import 'secure_session_vault.dart';

final class FlutterSecureSessionVault implements SecureSessionVault {
  FlutterSecureSessionVault({FlutterSecureStorage? storage})
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
              iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock_this_device),
            );

  static const _sessionKey = 'school.mobile.secure-session.v1';
  final FlutterSecureStorage _storage;

  @override
  Future<void> persist({
    required String accessToken,
    required String refreshToken,
    required String installationId,
    required DateTime expiresAt,
  }) async {
    if (accessToken.isEmpty || refreshToken.isEmpty || installationId.isEmpty) {
      throw ArgumentError('A complete secure mobile session is required.');
    }
    await _storage.write(
      key: _sessionKey,
      value: jsonEncode({
        'access_token': accessToken,
        'refresh_token': refreshToken,
        'installation_id': installationId,
        'expires_at': expiresAt.toUtc().toIso8601String(),
      }),
    );
  }

  @override
  Future<SecureSession?> read() async {
    final encoded = await _storage.read(key: _sessionKey);
    if (encoded == null) return null;
    try {
      final value = jsonDecode(encoded);
      if (value is! Map<String, Object?>) throw const FormatException();
      final session = SecureSession(
        accessToken: value['access_token']! as String,
        refreshToken: value['refresh_token']! as String,
        installationId: value['installation_id']! as String,
        expiresAt: DateTime.parse(value['expires_at']! as String).toUtc(),
      );
      if (session.expired) {
        await clear();
        return null;
      }
      return session;
    } on Object {
      await clear();
      return null;
    }
  }

  @override
  Future<void> clear() => _storage.delete(key: _sessionKey);
}
