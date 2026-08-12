import 'dart:io';

import '../../api/generated/mobile_foundation_api.dart';

final class ConnectedMobileSnapshot {
  const ConnectedMobileSnapshot({
    required this.roleScope,
    required this.overview,
    required this.installations,
    required this.journeys,
    required this.syncState,
    required this.pushState,
    required this.handoffsMedia,
    required this.releaseReadiness,
  });

  final String roleScope;
  final JsonMap overview;
  final List<JsonMap> installations;
  final List<JsonMap> journeys;
  final JsonMap? syncState;
  final JsonMap? pushState;
  final JsonMap? handoffsMedia;
  final JsonMap? releaseReadiness;

  JsonMap get overviewAttributes => _attributes(overview);
  JsonMap? get syncAttributes => syncState == null ? null : _attributes(syncState!);
  JsonMap? get pushAttributes => pushState == null ? null : _attributes(pushState!);
  JsonMap? get handoffAttributes => handoffsMedia == null ? null : _attributes(handoffsMedia!);

  static JsonMap _attributes(JsonMap document) {
    final data = document['data'];
    if (data is! Map<String, Object?>) throw const FormatException('Mobile document data is invalid.');
    final attributes = data['attributes'];
    if (attributes is! Map<String, Object?>) throw const FormatException('Mobile document attributes are invalid.');
    return attributes;
  }
}

abstract interface class MobileJourneyGateway {
  Future<ConnectedMobileSnapshot> load();
}

final class MobileFoundationJourneyGateway implements MobileJourneyGateway {
  const MobileFoundationJourneyGateway(this.api);

  final MobileFoundationApi api;

  @override
  Future<ConnectedMobileSnapshot> load() async {
    final overview = await api.getOverview();
    final installationDocument = await api.listInstallations();
    final journeyDocument = await api.listJourneys();
    final overviewAttributes = ConnectedMobileSnapshot._attributes(overview);
    final installationAttributes = ConnectedMobileSnapshot._attributes(installationDocument);
    final journeyAttributes = ConnectedMobileSnapshot._attributes(journeyDocument);
    final installations = _rows(installationAttributes['installations']);
    final journeys = _rows(journeyAttributes['journeys']);
    final active = installations.where((row) => row['revoked_at'] == null).firstOrNull;
    JsonMap? sync;
    JsonMap? push;
    JsonMap? handoffs;
    if (active != null && active['id'] is String) {
      final installationId = active['id']! as String;
      final states = await Future.wait([
        api.getSyncState(installationId),
        api.getPushState(installationId),
        api.getHandoffsMedia(installationId),
      ]);
      sync = states[0];
      push = states[1];
      handoffs = states[2];
    }
    JsonMap? release;
    try {
      release = await api.getReleaseReadiness();
    } on HttpException {
      release = null;
    }
    return ConnectedMobileSnapshot(
      roleScope: overviewAttributes['role_scope']! as String,
      overview: overview,
      installations: installations,
      journeys: journeys,
      syncState: sync,
      pushState: push,
      handoffsMedia: handoffs,
      releaseReadiness: release,
    );
  }

  static List<JsonMap> _rows(Object? value) {
    if (value is! List<Object?>) return const [];
    return value.whereType<Map<String, Object?>>().toList(growable: false);
  }
}

extension<T> on Iterable<T> {
  T? get firstOrNull {
    final iterator = this.iterator;
    return iterator.moveNext() ? iterator.current : null;
  }
}
