import 'dart:convert';
import 'dart:io';

final class PlatformOnboardingApi {
  const PlatformOnboardingApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> recordOnboardingStep(
    String targetTenantId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/onboarding/tenants/$targetTenantId/steps',
    input,
  );

  Future<Map<String, Object?>> createImportPlan(
    String targetTenantId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/onboarding/tenants/$targetTenantId/import-plans',
    input,
  );

  Future<Map<String, Object?>> reviewImportPlan(
    String importPlanId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/onboarding/import-plans/$importPlanId/review',
    {'review_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> requestTenantActivation(
    String targetTenantId,
    String requestKey,
    String readinessChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/onboarding/tenants/$targetTenantId/activation-requests',
    {
      'request_key': requestKey,
      'readiness_checksum': readinessChecksum,
    },
  );

  Future<Map<String, Object?>> approveTenantActivation(
    String activationRequestId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/onboarding/activation-requests/$activationRequestId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordOnboardingReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/onboarding/reconciliations', input);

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
      throw HttpException('Platform onboarding request failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
