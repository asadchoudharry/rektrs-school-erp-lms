enum JourneyRuntimeState { sourceAccepted, runtimePending, runtimeVerified }

final class MobileJourneyGroup {
  const MobileJourneyGroup({
    required this.key,
    required this.legacyScreenCount,
    required this.roles,
    required this.offlinePolicy,
    required this.state,
  });

  final String key;
  final int legacyScreenCount;
  final Set<String> roles;
  final String offlinePolicy;
  final JourneyRuntimeState state;
}

final class MobileJourneyRegistry {
  static const groups = [
    MobileJourneyGroup(
      key: 'daily_experience',
      legacyScreenCount: 14,
      roles: {'student', 'guardian', 'teacher'},
      offlinePolicy: 'bounded_read',
      state: JourneyRuntimeState.sourceAccepted,
    ),
    MobileJourneyGroup(
      key: 'academic',
      legacyScreenCount: 27,
      roles: {'student', 'guardian', 'teacher'},
      offlinePolicy: 'read_and_allowlisted_write',
      state: JourneyRuntimeState.sourceAccepted,
    ),
    MobileJourneyGroup(
      key: 'learning',
      legacyScreenCount: 23,
      roles: {'student', 'guardian', 'teacher'},
      offlinePolicy: 'read_and_versioned_write',
      state: JourneyRuntimeState.sourceAccepted,
    ),
    MobileJourneyGroup(
      key: 'family_finance',
      legacyScreenCount: 12,
      roles: {'guardian'},
      offlinePolicy: 'read_and_server_handoff',
      state: JourneyRuntimeState.sourceAccepted,
    ),
    MobileJourneyGroup(
      key: 'operations',
      legacyScreenCount: 13,
      roles: {'student', 'guardian', 'teacher'},
      offlinePolicy: 'bounded_read',
      state: JourneyRuntimeState.sourceAccepted,
    ),
  ];

  static int get mappedLegacyScreens => groups.fold(0, (total, group) => total + group.legacyScreenCount);

  static void validate() {
    if (mappedLegacyScreens != 89) throw StateError('The accepted mobile journey register must reconcile all 89 legacy screens.');
    if (groups.any((group) => group.roles.isEmpty)) throw StateError('Every mobile journey group requires a role scope.');
  }
}
