import 'dart:convert';
import 'dart:io';

final class DataLifecycleApi {
  const DataLifecycleApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stageRetentionPolicy(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/retention-policies', input);

  Future<Map<String, Object?>> approveRetentionPolicy(
    String policyId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/data-lifecycle/retention-policies/$policyId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> placeLegalHold(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/legal-holds', input);

  Future<Map<String, Object?>> releaseLegalHold(
    String holdId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/data-lifecycle/legal-holds/$holdId/release',
    {'release_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> submitDataSubjectRequest(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/subject-requests', input);

  Future<Map<String, Object?>> requestDataExport(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/exports', input);

  Future<Map<String, Object?>> approveDataExport(
    String exportId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/data-lifecycle/exports/$exportId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> requestTenantOffboarding(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/offboarding-requests', input);

  Future<Map<String, Object?>> approveTenantOffboarding(
    String requestId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/data-lifecycle/offboarding-requests/$requestId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> recordDestructionReceipt(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/data-lifecycle/destruction-receipts', input);

  Future<Map<String, Object?>> recordDataLifecycleReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/data-lifecycle/reconciliations', input);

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
      throw HttpException('Data lifecycle request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
