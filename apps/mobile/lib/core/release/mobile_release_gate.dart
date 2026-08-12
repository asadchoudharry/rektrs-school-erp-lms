enum MobilePlatform { android, ios }
enum MobileReleaseState { quarantined, sourceReady, approved }

final class MobileReleaseEvidence {
  const MobileReleaseEvidence({
    required this.artifactKey,
    required this.platform,
    required this.sourceChecksum,
    required this.privacyManifestChecksum,
    required this.sbomChecksum,
    required this.accessibilityReportChecksum,
    required this.preparedByHash,
    required this.state,
    this.signingIdentityHash,
    this.approvedByHash,
  });

  final String artifactKey;
  final MobilePlatform platform;
  final String sourceChecksum;
  final String privacyManifestChecksum;
  final String sbomChecksum;
  final String accessibilityReportChecksum;
  final String preparedByHash;
  final String? signingIdentityHash;
  final String? approvedByHash;
  final MobileReleaseState state;
}

final class MobileReleaseGate {
  const MobileReleaseGate();

  bool canApprove(MobileReleaseEvidence evidence) {
    final hashes = [
      evidence.sourceChecksum,
      evidence.privacyManifestChecksum,
      evidence.sbomChecksum,
      evidence.accessibilityReportChecksum,
      evidence.preparedByHash,
      if (evidence.signingIdentityHash != null) evidence.signingIdentityHash!,
      if (evidence.approvedByHash != null) evidence.approvedByHash!,
    ];
    final validHashes = hashes.every((value) => RegExp(r'^[a-f0-9]{64}$').hasMatch(value));
    return evidence.state == MobileReleaseState.sourceReady &&
        validHashes &&
        evidence.signingIdentityHash != null &&
        evidence.approvedByHash != null &&
        evidence.preparedByHash != evidence.approvedByHash;
  }
}
