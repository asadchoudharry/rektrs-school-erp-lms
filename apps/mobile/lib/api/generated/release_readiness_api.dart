import 'dart:convert';
import 'dart:io';

final class ReleaseApiContext {
  const ReleaseApiContext({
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

final class ReleaseReadinessApi {
  const ReleaseReadinessApi({
    required this.baseUri,
    required this.context,
    required this.client,
  });

  final Uri baseUri;
  final ReleaseApiContext context;
  final HttpClient client;

  Future<Map<String, Object?>> getOverview() =>
      _get('/api/v1/release/overview');

  Future<Map<String, Object?>> listMigrationRehearsals() =>
      _get('/api/v1/release/migration-rehearsals');

  Future<Map<String, Object?>> listEvidenceRuns() =>
      _get('/api/v1/release/evidence-runs');

  Future<Map<String, Object?>> listRestoreDrills() =>
      _get('/api/v1/release/restore-drills');

  Future<Map<String, Object?>> listUatSignoffs() =>
      _get('/api/v1/release/uat-signoffs');

  Future<Map<String, Object?>> listCandidates() =>
      _get('/api/v1/release/candidates');

  Future<Map<String, Object?>> listCutoverPlans() =>
      _get('/api/v1/release/cutover-plans');

  Future<Map<String, Object?>> recordMigrationRehearsal(Map<String, Object?> input) =>
      _post('/api/v1/release/migration-rehearsals', input);

  Future<Map<String, Object?>> recordEvidenceRun(Map<String, Object?> input) =>
      _post('/api/v1/release/evidence-runs', input);

  Future<Map<String, Object?>> recordRestoreDrill(Map<String, Object?> input) =>
      _post('/api/v1/release/restore-drills', input);

  Future<Map<String, Object?>> signOffUat(Map<String, Object?> input) =>
      _post('/api/v1/release/uat-signoffs', input);

  Future<Map<String, Object?>> prepareCandidate(
    String rehearsalId,
    Map<String, Object?> input,
  ) => _post('/api/v1/release/migration-rehearsals/$rehearsalId/candidates', input);

  Future<Map<String, Object?>> createCutoverPlan(
    String candidateId,
    Map<String, Object?> input,
  ) => _post('/api/v1/release/candidates/$candidateId/cutover-plans', input);

  Future<Map<String, Object?>> decideProductionRelease(
    String candidateId,
    String planId,
    Map<String, Object?> input,
  ) => _post(
    '/api/v1/release/candidates/$candidateId/cutover-plans/$planId/decision',
    input,
  );

  Future<Map<String, Object?>> _get(String path) async {
    final request = await client.getUrl(baseUri.resolve(path));
    _setHeaders(request);
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Release readiness read failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }

  Future<Map<String, Object?>> _post(String path, Map<String, Object?> body) async {
    final request = await client.postUrl(baseUri.resolve(path));
    _setHeaders(request, withContentType: true);
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Release readiness request failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }

  void _setHeaders(HttpClientRequest request, {bool withContentType = false}) {
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer ${context.accessToken}')
      ..set(HttpHeaders.acceptHeader, 'application/vnd.api+json')
      ..set('X-Tenant-ID', context.tenantId)
      ..set('X-Institution-ID', context.institutionId);
    if (withContentType) {
      request.headers.set(HttpHeaders.contentTypeHeader, 'application/json');
    }
    if (context.campusId case final campusId?) {
      request.headers.set('X-Campus-ID', campusId);
    }
  }
}
