enum MobileHandoffRoute { paymentIntent, liveSession, documentView }
enum MobileHandoffState { pending, consumed, rejected, expired }

final class MobileDeepLinkHandoff {
  const MobileDeepLinkHandoff({
    required this.handoffKey,
    required this.route,
    required this.subjectReferenceHash,
    required this.requestChecksum,
    required this.expiresAt,
    required this.state,
    required this.truthSource,
    this.serverEventHash,
  });

  final String handoffKey;
  final MobileHandoffRoute route;
  final String subjectReferenceHash;
  final String requestChecksum;
  final DateTime expiresAt;
  final MobileHandoffState state;
  final String truthSource;
  final String? serverEventHash;

  bool get expired => !expiresAt.isAfter(DateTime.now().toUtc());
  bool get serverVerified =>
      state == MobileHandoffState.consumed &&
      truthSource == 'server_webhook' &&
      serverEventHash != null;
}

final class MobileDeepLinkGuard {
  const MobileDeepLinkGuard();

  MobileDeepLinkHandoff acceptServerProjection(MobileDeepLinkHandoff handoff) {
    if (handoff.expired) throw StateError('Mobile handoff has expired.');
    if (!RegExp(r'^[a-f0-9]{64}$').hasMatch(handoff.requestChecksum)) {
      throw StateError('Mobile handoff request is not checksum bound.');
    }
    if (handoff.route == MobileHandoffRoute.paymentIntent &&
        handoff.state == MobileHandoffState.consumed &&
        !handoff.serverVerified) {
      throw StateError('A client callback cannot settle a mobile payment.');
    }
    return handoff;
  }
}
