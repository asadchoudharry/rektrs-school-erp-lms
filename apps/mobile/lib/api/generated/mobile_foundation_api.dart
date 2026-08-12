import 'dart:convert';
import 'dart:io';

typedef JsonMap = Map<String, Object?>;

final class MobileApiContext {
  const MobileApiContext({
    required this.accessToken,
    required this.tenantId,
    required this.institutionId,
    required this.campusId,
  });

  final String accessToken;
  final String tenantId;
  final String institutionId;
  final String campusId;
}

final class MobileFoundationApi {
  MobileFoundationApi({
    required this.baseUri,
    required this.context,
    HttpClient? httpClient,
  }) : _http = httpClient ?? HttpClient();

  final Uri baseUri;
  final MobileApiContext context;
  final HttpClient _http;

  Future<JsonMap> getOverview() => _request('GET', '/api/v1/mobile/overview', null);

  Future<JsonMap> listInstallations() => _request('GET', '/api/v1/mobile/installations', null);

  Future<JsonMap> getSyncState(String installationId) =>
      _request('GET', '/api/v1/mobile/installations/$installationId/sync-state', null);

  Future<JsonMap> getPushState(String installationId) =>
      _request('GET', '/api/v1/mobile/installations/$installationId/push-state', null);

  Future<JsonMap> getHandoffsMedia(String installationId) =>
      _request('GET', '/api/v1/mobile/installations/$installationId/handoffs-media', null);

  Future<JsonMap> listJourneys() => _request('GET', '/api/v1/mobile/journeys', null);

  Future<JsonMap> getReleaseReadiness() => _request('GET', '/api/v1/mobile/release-readiness', null);

  Future<JsonMap> registerInstallation(JsonMap body) {
    _assertKey(body['installation_key'], 'Installation');
    _assertHash(body['device_reference_hash'], 'Device reference');
    _assertHash(body['device_public_key_hash'], 'Device public key');
    _assertHash(body['attestation_evidence_checksum'], 'Attestation evidence');
    return _request('POST', '/api/v1/mobile/installations', body);
  }

  Future<JsonMap> bootstrap(String installationId, String role) {
    if (!const {'student', 'guardian', 'teacher'}.contains(role)) {
      throw ArgumentError.value(role, 'role', 'Unsupported mobile role.');
    }
    return _request('POST', '/api/v1/mobile/installations/$installationId/bootstrap', {'role': role});
  }

  Future<JsonMap> pullSync(String installationId, JsonMap body) {
    _assertKey(body['checkpoint_key'], 'Checkpoint');
    _assertHash(body['response_checksum'], 'Sync response');
    final from = body['from_server_sequence'];
    final to = body['to_server_sequence'];
    if (from is! int || to is! int || from < 0 || to < from) {
      throw ArgumentError('Mobile sync sequence cannot move backwards.');
    }
    return _request('POST', '/api/v1/mobile/installations/$installationId/sync/pull', body);
  }

  Future<JsonMap> queueCommands(String installationId, List<JsonMap> commands) {
    if (commands.isEmpty || commands.length > 100) {
      throw ArgumentError.value(commands.length, 'commands', 'Mobile command batches require 1–100 commands.');
    }
    for (final command in commands) {
      _assertKey(command['command_key'], 'Command');
      _assertKey(command['idempotency_key'], 'Command idempotency');
      _assertHash(command['aggregate_reference_hash'], 'Aggregate reference');
      _assertHash(command['payload_checksum'], 'Command payload');
    }
    return _request('POST', '/api/v1/mobile/installations/$installationId/sync/commands', {'commands': commands});
  }

  Future<JsonMap> registerPushSubscription(String installationId, JsonMap body) {
    _assertKey(body['subscription_key'], 'Push subscription');
    _assertHash(body['token_reference_hash'], 'Push token reference');
    final secretReference = body['token_secret_reference'];
    if (secretReference is! String || secretReference.length < 12) {
      throw ArgumentError('Push token must be stored behind a secret reference.');
    }
    return _request('POST', '/api/v1/mobile/installations/$installationId/push-subscriptions', body);
  }

  Future<JsonMap> createDeepLinkHandoff(String installationId, JsonMap body) {
    _assertKey(body['handoff_key'], 'Deep-link handoff');
    _assertHash(body['subject_reference_hash'], 'Deep-link subject');
    _assertHash(body['request_checksum'], 'Deep-link request');
    _assertFutureDate(body['expires_at'], 'Deep-link expiry');
    return _request('POST', '/api/v1/mobile/installations/$installationId/deep-link-handoffs', body);
  }

  Future<JsonMap> registerMediaUpload(String installationId, JsonMap body) {
    _assertKey(body['upload_key'], 'Media upload');
    _assertHash(body['owner_reference_hash'], 'Media owner');
    _assertHash(body['content_checksum'], 'Media content');
    final byteSize = body['byte_size'];
    if (byteSize is! int || byteSize < 1 || byteSize > 26214400) {
      throw ArgumentError('Mobile media is limited to 25 MiB.');
    }
    final storageReference = body['storage_reference'];
    if (storageReference is! String || !RegExp(r'^(r2|s3)://[a-z0-9._/-]+$').hasMatch(storageReference)) {
      throw ArgumentError('Mobile media requires a tenant-isolated object-storage reference.');
    }
    _assertFutureDate(body['expires_at'], 'Media quarantine expiry');
    return _request('POST', '/api/v1/mobile/installations/$installationId/media-uploads', body);
  }

  Future<JsonMap> queueBackgroundJob(String installationId, JsonMap body) {
    _assertKey(body['job_key'], 'Background job');
    _assertKey(body['idempotency_key'], 'Background job idempotency');
    _assertHash(body['payload_checksum'], 'Background job payload');
    _assertFutureDate(body['expires_at'], 'Background job expiry');
    return _request('POST', '/api/v1/mobile/installations/$installationId/background-jobs', body);
  }

  Future<JsonMap> recordReleaseArtifact(JsonMap body) {
    _assertKey(body['artifact_key'], 'Release artifact');
    _assertHash(body['source_checksum'], 'Release source');
    if (body['signing_identity_hash'] != null) _assertHash(body['signing_identity_hash'], 'Signing identity');
    _assertHash(body['privacy_manifest_checksum'], 'Privacy manifest');
    _assertHash(body['sbom_checksum'], 'SBOM');
    _assertHash(body['accessibility_report_checksum'], 'Accessibility report');
    return _request('POST', '/api/v1/mobile/release-artifacts', body);
  }

  Future<JsonMap> revokeInstallation(String installationId) {
    return _request('DELETE', '/api/v1/mobile/installations/$installationId', null);
  }

  Future<JsonMap> _request(String method, String path, JsonMap? body) async {
    final request = await _http.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.acceptHeader, 'application/vnd.api+json')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set(HttpHeaders.authorizationHeader, 'Bearer ${context.accessToken}')
      ..set('X-Tenant-ID', context.tenantId)
      ..set('X-Institution-ID', context.institutionId)
      ..set('X-Campus-ID', context.campusId);
    if (body != null) request.write(jsonEncode(body));
    final response = await request.close();
    final text = await utf8.decoder.bind(response).join();
    final payload = text.isEmpty ? <String, Object?>{} : jsonDecode(text);
    if (response.statusCode < 200 || response.statusCode > 299 || payload is! Map<String, Object?>) {
      throw HttpException('Mobile API request failed (${response.statusCode}).');
    }
    return payload;
  }

  void _assertKey(Object? value, String label) {
    if (value is! String || value.length < 16 || value.length > 180) {
      throw ArgumentError('$label identity is invalid.');
    }
  }

  void _assertHash(Object? value, String label) {
    if (value is! String || !RegExp(r'^[a-f0-9]{64}$').hasMatch(value)) {
      throw ArgumentError('$label checksum is invalid.');
    }
  }

  void _assertFutureDate(Object? value, String label) {
    if (value is! String || DateTime.tryParse(value) == null) {
      throw ArgumentError('$label is invalid.');
    }
  }
}
