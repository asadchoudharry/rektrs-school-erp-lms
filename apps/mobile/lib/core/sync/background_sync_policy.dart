enum MobileNetworkConstraint { connected, unmetered }
enum MobileBackgroundTask { mobileSync, mediaFinalize, pushReceiptsPull }

final class MobileBackgroundJob {
  const MobileBackgroundJob({
    required this.jobKey,
    required this.idempotencyKey,
    required this.task,
    required this.payloadChecksum,
    required this.networkConstraint,
    required this.scheduledAt,
    required this.expiresAt,
    this.attemptCount = 0,
  });

  final String jobKey;
  final String idempotencyKey;
  final MobileBackgroundTask task;
  final String payloadChecksum;
  final MobileNetworkConstraint networkConstraint;
  final DateTime scheduledAt;
  final DateTime expiresAt;
  final int attemptCount;
}

final class BackgroundSyncPolicy {
  const BackgroundSyncPolicy({this.maxAttempts = 5, this.maxLifetime = const Duration(hours: 24)});

  final int maxAttempts;
  final Duration maxLifetime;

  bool mayRun(
    MobileBackgroundJob job, {
    required DateTime now,
    required bool connected,
    required bool unmetered,
  }) {
    if (job.attemptCount >= maxAttempts || !job.expiresAt.isAfter(now)) return false;
    if (job.expiresAt.difference(job.scheduledAt) > maxLifetime) return false;
    if (!connected) return false;
    if (job.networkConstraint == MobileNetworkConstraint.unmetered && !unmetered) return false;
    return RegExp(r'^[a-f0-9]{64}$').hasMatch(job.payloadChecksum);
  }
}
