enum DeviceTrustState { trusted, limited, revoked }

enum SensitiveCapability { fees, results, payments, profileDocuments }

abstract interface class PlatformSecretStore {
  Future<void> writeSecret(String key, String value, {required bool userPresenceRequired});
  Future<String?> readSecret(String key, {required bool userPresenceRequired});
  Future<void> deleteSecret(String key);
  Future<void> deleteAllForInstallation(String installationId);
}

abstract interface class BiometricUnlockGate {
  Future<bool> unlock({required String reason, required bool allowDeviceCredential});
}

abstract interface class DeviceAttestationAdapter {
  Future<DeviceAttestationEvidence> attest({
    required String installationKey,
    required String challenge,
  });
}

final class DeviceAttestationEvidence {
  const DeviceAttestationEvidence({
    required this.provider,
    required this.evidenceChecksum,
    required this.trustState,
    required this.observedAt,
  });

  final String provider;
  final String evidenceChecksum;
  final DeviceTrustState trustState;
  final DateTime observedAt;
}

final class MobileTrustRuntime {
  const MobileTrustRuntime({
    required PlatformSecretStore secretStore,
    required BiometricUnlockGate biometricGate,
    required DeviceAttestationAdapter attestation,
  })  : _secretStore = secretStore,
        _biometricGate = biometricGate,
        _attestation = attestation;

  final PlatformSecretStore _secretStore;
  final BiometricUnlockGate _biometricGate;
  final DeviceAttestationAdapter _attestation;

  Future<DeviceAttestationEvidence> establishTrust({
    required String installationKey,
    required String serverChallenge,
  }) async {
    if (serverChallenge.length < 32) throw ArgumentError('Server attestation challenge is too short.');
    final evidence = await _attestation.attest(
      installationKey: installationKey,
      challenge: serverChallenge,
    );
    if (!RegExp(r'^[a-f0-9]{64}$').hasMatch(evidence.evidenceChecksum)) {
      throw StateError('Device attestation evidence must be checksum bound.');
    }
    return evidence;
  }

  Future<bool> authorizeSensitiveRead(SensitiveCapability capability) {
    return _biometricGate.unlock(
      reason: 'Unlock ${capability.name} for this school account',
      allowDeviceCredential: true,
    );
  }

  Future<void> revokeInstallation(String installationId) {
    return _secretStore.deleteAllForInstallation(installationId);
  }
}
