import 'dart:convert';
import 'dart:io';

final class IntegrationCenterApi {
  const IntegrationCenterApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> catalog([Map<String, String> filters = const {}]) =>
      _request('/api/v1/platform/integrations/catalog', null, filters);

  Future<Map<String, Object?>> stageProfile(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/profiles', input);

  Future<Map<String, Object?>> approveProfile(String profileId, Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/profiles/$profileId/approval', input);

  Future<Map<String, Object?>> rotateSecretReference(String profileId, Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/profiles/$profileId/secret-rotations', input);

  Future<Map<String, Object?>> issueServiceAccount(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/service-accounts', input);

  Future<Map<String, Object?>> ingestWebhook(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/webhook-events', input);

  Future<Map<String, Object?>> releaseWebhook(String eventId, Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/webhook-events/$eventId/release', input);

  Future<Map<String, Object?>> recordDeliveryAttempt(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/delivery-attempts', input);

  Future<Map<String, Object?>> recordHealthCheck(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/health-checks', input);

  Future<Map<String, Object?>> reconcile(Map<String, Object?> input) =>
      _request('/api/v1/platform/integrations/reconciliations', input);

  Future<Map<String, Object?>> _request(
    String path,
    Map<String, Object?>? body, [
    Map<String, String> query = const {},
  ]) async {
    final uri = baseUri.resolve(path).replace(queryParameters: query.isEmpty ? null : query);
    final request = body == null ? await client.getUrl(uri) : await client.postUrl(uri);
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', tenantId);
    if (body != null) request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Integration Center request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
