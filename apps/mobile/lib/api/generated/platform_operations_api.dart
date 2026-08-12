import 'dart:convert';
import 'dart:io';

final class PlatformOperationsApi {
  const PlatformOperationsApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> recordServiceHealth(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/operations/service-health', input);

  Future<Map<String, Object?>> recordQueueHealth(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/operations/queue-health', input);

  Future<Map<String, Object?>> openPlatformIncident(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/operations/incidents', input);

  Future<Map<String, Object?>> transitionPlatformIncident(
    String incidentId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/operations/incidents/$incidentId/transitions',
    input,
  );

  Future<Map<String, Object?>> requestOperationalRunbook(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/operations/runbook-requests', input);

  Future<Map<String, Object?>> approveOperationalRunbook(
    String requestId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/operations/runbook-requests/$requestId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordRestoreVerification(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/operations/restore-verifications', input);

  Future<Map<String, Object?>> recordOperationsReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/operations/reconciliations', input);

  Future<Map<String, Object?>> _request(
    String method,
    String path,
    Map<String, Object?> body,
  ) async {
    final request = await client.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', tenantId);
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Platform operations request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
