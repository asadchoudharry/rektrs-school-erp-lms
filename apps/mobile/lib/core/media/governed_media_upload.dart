enum MobileMediaState { quarantined, ready, rejected, expired }
enum MalwareScanState { pending, passed, rejected }

final class GovernedMediaUpload {
  const GovernedMediaUpload({
    required this.uploadKey,
    required this.purpose,
    required this.mimeType,
    required this.byteSize,
    required this.contentChecksum,
    required this.storageReference,
    required this.expiresAt,
    this.scanState = MalwareScanState.pending,
    this.state = MobileMediaState.quarantined,
  });

  static const allowedPurposes = {
    'assignment',
    'profile_document',
    'medical_note',
    'service_desk',
  };
  static const allowedMimeTypes = {
    'application/pdf',
    'image/jpeg',
    'image/png',
    'image/webp',
  };
  static const maxBytes = 26214400;

  final String uploadKey;
  final String purpose;
  final String mimeType;
  final int byteSize;
  final String contentChecksum;
  final String storageReference;
  final DateTime expiresAt;
  final MalwareScanState scanState;
  final MobileMediaState state;

  void validateForRegistration() {
    if (!allowedPurposes.contains(purpose)) throw ArgumentError('Mobile upload purpose is not allowlisted.');
    if (!allowedMimeTypes.contains(mimeType)) throw ArgumentError('Mobile media type is not allowlisted.');
    if (byteSize < 1 || byteSize > maxBytes) throw ArgumentError('Mobile media is limited to 25 MiB.');
    if (!RegExp(r'^[a-f0-9]{64}$').hasMatch(contentChecksum)) {
      throw ArgumentError('Mobile media requires a SHA-256 checksum.');
    }
    if (!RegExp(r'^(r2|s3)://[a-z0-9._/-]+$').hasMatch(storageReference)) {
      throw ArgumentError('Mobile media requires a tenant-isolated object-storage reference.');
    }
    if (!expiresAt.isAfter(DateTime.now().toUtc())) throw StateError('Mobile upload quarantine has expired.');
    if (state == MobileMediaState.ready && scanState != MalwareScanState.passed) {
      throw StateError('Unscanned mobile media cannot leave quarantine.');
    }
  }
}
