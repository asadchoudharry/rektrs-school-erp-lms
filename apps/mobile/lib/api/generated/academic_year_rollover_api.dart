import 'dart:convert';
import 'dart:io';

final class AcademicYearRolloverApi {
  const AcademicYearRolloverApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> createPlan(Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans', input);

  Future<Map<String, Object?>> recordReadiness(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/readiness', input);

  Future<Map<String, Object?>> recordDecision(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/decisions', input);

  Future<Map<String, Object?>> approve(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/approval', input);

  Future<Map<String, Object?>> recordChunk(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/chunks', input);

  Future<Map<String, Object?>> reconcile(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/reconciliations', input);

  Future<Map<String, Object?>> complete(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/completion', input);

  Future<Map<String, Object?>> rollback(String planId, Map<String, Object?> input) =>
      _request('/api/v1/platform/academic-year-rollovers/plans/$planId/rollback', input);

  Future<Map<String, Object?>> _request(String path, Map<String, Object?> body) async {
    final request = await client.postUrl(baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', tenantId);
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Academic year rollover request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
