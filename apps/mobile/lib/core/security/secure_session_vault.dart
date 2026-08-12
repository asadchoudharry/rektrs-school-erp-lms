abstract interface class SecureSessionVault {
  Future<void> persist({
    required String accessToken,
    required String refreshToken,
    required String installationId,
    required DateTime expiresAt,
  });

  Future<SecureSession?> read();

  Future<void> clear();
}

final class SecureSession {
  const SecureSession({
    required this.accessToken,
    required this.refreshToken,
    required this.installationId,
    required this.expiresAt,
  });

  final String accessToken;
  final String refreshToken;
  final String installationId;
  final DateTime expiresAt;

  bool get expired => !expiresAt.isAfter(DateTime.now().toUtc());
}
