import 'dart:convert';
import 'dart:io';

final class PlatformEntitlementsApi {
  const PlatformEntitlementsApi({
    required this.baseUri,
    required this.accessToken,
    required this.client,
    this.tenantId,
  });

  final Uri baseUri;
  final String accessToken;
  final String? tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stageEntitlementPolicy(
    String planId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/entitlements/plans/$planId/policies', input);

  Future<Map<String, Object?>> approveEntitlementPolicy(
    String versionId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/entitlements/policy-versions/$versionId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> requestTenantOverride(
    String scopedTenantId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/entitlements/tenants/$scopedTenantId/overrides',
    input,
  );

  Future<Map<String, Object?>> approveTenantOverride(
    String overrideId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/entitlements/overrides/$overrideId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordUsageEvent(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/entitlements/usage-events', input);

  Future<Map<String, Object?>> requestFeatureControl(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/entitlements/controls', input);

  Future<Map<String, Object?>> approveFeatureControl(
    String controlId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/entitlements/controls/$controlId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordEntitlementReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/entitlements/reconciliations', input);

  Future<Map<String, Object?>> _request(
    String method,
    String path,
    Map<String, Object?> body,
  ) async {
    final request = await client.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json');
    if (tenantId case final value?) {
      request.headers.set('X-Tenant-ID', value);
    }
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Platform entitlement request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
