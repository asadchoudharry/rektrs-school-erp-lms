import 'dart:convert';
import 'dart:io';

final class PlatformSecurityApi {
  const PlatformSecurityApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stageSecurityPolicyVersion(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/policy-versions', input);

  Future<Map<String, Object?>> approveSecurityPolicyVersion(
    String policyVersionId,
    String approvalEvidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/security/policy-versions/$policyVersionId/approval',
    {'approval_evidence_checksum': approvalEvidenceChecksum},
  );

  Future<Map<String, Object?>> registerPrivacyRightsRequest(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/privacy-rights-requests', input);

  Future<Map<String, Object?>> decidePrivacyRightsRequest(
    String requestId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/security/privacy-rights-requests/$requestId/decision',
    input,
  );

  Future<Map<String, Object?>> requestEncryptionKeyRotation(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/key-rotations', input);

  Future<Map<String, Object?>> approveEncryptionKeyRotation(
    String keyRotationId,
    String approvalEvidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/security/key-rotations/$keyRotationId/approval',
    {'approval_evidence_checksum': approvalEvidenceChecksum},
  );

  Future<Map<String, Object?>> recordVendorSecurityAssessment(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/vendor-assessments', input);

  Future<Map<String, Object?>> openSecurityFinding(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/findings', input);

  Future<Map<String, Object?>> transitionSecurityFinding(
    String findingId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/security/findings/$findingId/transitions',
    input,
  );

  Future<Map<String, Object?>> recordComplianceAttestation(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/security/attestations', input);

  Future<Map<String, Object?>> recordPlatformSecurityReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/security/reconciliations', input);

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
      throw HttpException('Platform security request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
