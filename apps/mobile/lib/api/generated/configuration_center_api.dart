import 'dart:convert';
import 'package:http/http.dart' as http;

class ConfigurationCenterApi {
  ConfigurationCenterApi({
    required this.baseUrl,
    required this.tenantId,
    required this.accessToken,
    http.Client? client,
  }) : _client = client ?? http.Client();

  final String baseUrl;
  final String tenantId;
  final String accessToken;
  final http.Client _client;

  Future<Map<String, dynamic>> catalog([Map<String, String> filters = const {}]) =>
      _request('/api/v1/platform/configuration/catalog${filters.isEmpty ? '' : '?${Uri(queryParameters: filters).query}'}');

  Future<Map<String, dynamic>> createSet(Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/sets', method: 'POST', body: input);

  Future<Map<String, dynamic>> stageVersion(String setId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/sets/$setId/versions', method: 'POST', body: input);

  Future<Map<String, dynamic>> previewImpact(String versionId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/versions/$versionId/impact-previews', method: 'POST', body: input);

  Future<Map<String, dynamic>> approveVersion(String versionId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/versions/$versionId/approval', method: 'POST', body: input);

  Future<Map<String, dynamic>> publishVersion(String versionId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/versions/$versionId/publication', method: 'POST', body: input);

  Future<Map<String, dynamic>> createReferenceValue(String catalogId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/reference-catalogs/$catalogId/values', method: 'POST', body: input);

  Future<Map<String, dynamic>> allocateNumber(String sequenceId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/number-sequences/$sequenceId/allocations', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordDrift(Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/drift-receipts', method: 'POST', body: input);

  Future<Map<String, dynamic>> reconcile(Map<String, dynamic> input) =>
      _request('/api/v1/platform/configuration/reconciliations', method: 'POST', body: input);

  Future<Map<String, dynamic>> _request(
    String path, {
    String method = 'GET',
    Map<String, dynamic>? body,
  }) async {
    final request = http.Request(method, Uri.parse('$baseUrl$path'))
      ..headers.addAll({
        'Accept': 'application/vnd.api+json',
        'Authorization': 'Bearer $accessToken',
        'Content-Type': 'application/json',
        'X-Tenant-ID': tenantId,
      });
    if (body != null) request.body = jsonEncode(body);
    final response = await http.Response.fromStream(await _client.send(request));
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw StateError('Configuration Center request failed (${response.statusCode})');
    }
    return jsonDecode(response.body) as Map<String, dynamic>;
  }
}
