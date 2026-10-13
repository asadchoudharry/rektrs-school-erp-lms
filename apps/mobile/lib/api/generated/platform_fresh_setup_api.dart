// Contract: packages/api-contracts/openapi.yaml — global platform fresh setup.
import 'dart:convert';
import 'dart:io';

final class PlatformFreshSetupApi {
  const PlatformFreshSetupApi({required this.baseUri, required this.accessToken, required this.client});
  final Uri baseUri;
  final String accessToken;
  final HttpClient client;

  String _school(String tenantId) => '/api/v1/platform/tenants/${Uri.encodeComponent(tenantId)}';

  Future<Map<String, Object?>> readSchool(String tenantId) => _request('GET', _school(tenantId));

  Future<Map<String, Object?>> configureAcademics(String tenantId, Map<String, Object?> input) =>
      _request('POST', '${_school(tenantId)}/fresh-setup/academic-configuration', input);

  Future<Map<String, Object?>> verifyLaunch(String tenantId) =>
      _request('POST', '${_school(tenantId)}/fresh-setup/launch-preflight', {});

  Future<Map<String, Object?>> recordStep(String tenantId, Map<String, Object?> input) =>
      _request('POST', '${_school(tenantId)}/fresh-setup/steps', input);

  Future<Map<String, Object?>> requestActivation(String tenantId, String requestKey, String readinessChecksum) =>
      _request('POST', '${_school(tenantId)}/fresh-setup/activation-requests',
          {'request_key': requestKey, 'readiness_checksum': readinessChecksum});

  Future<Map<String, Object?>> approveActivation(String tenantId, String requestId, String evidenceChecksum) =>
      _request('POST', '${_school(tenantId)}/fresh-setup/activation-requests/${Uri.encodeComponent(requestId)}/approval',
          {'approval_evidence_checksum': evidenceChecksum});

  Future<Map<String, Object?>> _request(String method, String path, [Map<String, Object?>? body]) async {
    final request = await client.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.acceptHeader, 'application/json');
    if (body != null) {
      request.headers.set(HttpHeaders.contentTypeHeader, 'application/json');
      request.write(jsonEncode(body));
    }
    final response = await request.close();
    final content = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Fresh school setup request failed with ${response.statusCode}');
    }
    return (jsonDecode(content) as Map).cast<String, Object?>();
  }
}
