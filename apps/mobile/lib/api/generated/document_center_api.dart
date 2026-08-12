import 'dart:convert';
import 'dart:io';

final class DocumentCenterApi {
  const DocumentCenterApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stageDocumentTemplate(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/documents/templates', input);

  Future<Map<String, Object?>> approveDocumentTemplate(
    String templateId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/documents/templates/$templateId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> captureDocumentSnapshot(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/documents/snapshots', input);

  Future<Map<String, Object?>> queueDocumentRender(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/documents/renders', input);

  Future<Map<String, Object?>> recordDocumentArtifact(
    String renderId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/documents/renders/$renderId/artifacts', input);

  Future<Map<String, Object?>> approveDocumentRelease(
    String artifactId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/documents/artifacts/$artifactId/release',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordDocumentDelivery(
    String artifactId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/documents/artifacts/$artifactId/deliveries', input);

  Future<Map<String, Object?>> revokeDocumentArtifact(
    String artifactId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/documents/artifacts/$artifactId/revocations', input);

  Future<Map<String, Object?>> recordDocumentReconciliation(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/documents/reconciliations', input);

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
      throw HttpException('Document Center request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
