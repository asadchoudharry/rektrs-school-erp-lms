import 'dart:convert';
import 'dart:io';

final class AddonApiContext {
  const AddonApiContext({
    required this.accessToken,
    required this.tenantId,
    required this.institutionId,
    this.campusId,
  });

  final String accessToken;
  final String tenantId;
  final String institutionId;
  final String? campusId;
}

final class AddonCompatibilityApi {
  const AddonCompatibilityApi({
    required this.baseUri,
    required this.context,
    required this.client,
  });

  final Uri baseUri;
  final AddonApiContext context;
  final HttpClient client;

  Future<Map<String, Object?>> catalog() =>
      _request('/api/v1/platform/addons/catalog', 'GET');

  Future<Map<String, Object?>> recordSource(Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/sources', input);

  Future<Map<String, Object?>> recordVersion(String sourceId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/sources/$sourceId/versions', input);

  Future<Map<String, Object?>> stageCompatibility(String versionId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/versions/$versionId/compatibility-profiles', input);

  Future<Map<String, Object?>> mapCapability(String versionId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/versions/$versionId/capability-mappings', input);

  Future<Map<String, Object?>> recordFinding(String versionId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/versions/$versionId/conflict-findings', input);

  Future<Map<String, Object?>> requestActivation(String profileId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/compatibility-profiles/$profileId/activation-requests', input);

  Future<Map<String, Object?>> approveActivation(String activationId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/activation-requests/$activationId/approval', input);

  Future<Map<String, Object?>> rehearseUpgrade(String activationId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/activation-requests/$activationId/upgrade-rehearsals', input);

  Future<Map<String, Object?>> recordInstallation(String activationId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/activation-requests/$activationId/installations', input);

  Future<Map<String, Object?>> recordRuntimeEvidence(String installationId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/installations/$installationId/runtime-evidence', input);

  Future<Map<String, Object?>> recordRollback(String installationId, Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/installations/$installationId/rollback', input);

  Future<Map<String, Object?>> reconcile(Map<String, Object?> input) =>
      _post('/api/v1/platform/addons/reconciliations', input);

  Future<Map<String, Object?>> _post(String path, Map<String, Object?> body) =>
      _request(path, 'POST', body);

  Future<Map<String, Object?>> _request(
    String path,
    String method, [
    Map<String, Object?>? body,
  ]) async {
    final request = method == 'GET'
        ? await client.getUrl(baseUri.resolve(path))
        : await client.postUrl(baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer ${context.accessToken}')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', context.tenantId)
      ..set('X-Institution-ID', context.institutionId);
    if (context.campusId case final campusId?) {
      request.headers.set('X-Campus-ID', campusId);
    }
    if (body != null) request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Add-on compatibility request failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
