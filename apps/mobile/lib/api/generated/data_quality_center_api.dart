import 'dart:convert';
import 'package:http/http.dart' as http;

class DataQualityCenterApi {
  DataQualityCenterApi({
    required this.baseUrl,
    required this.tenantId,
    required this.accessToken,
    http.Client? client,
  }) : client = client ?? http.Client();

  final String baseUrl;
  final String tenantId;
  final String accessToken;
  final http.Client client;

  Future<Map<String, dynamic>> catalog([Map<String, String> filters = const {}]) {
    final query = Uri(queryParameters: filters).query;
    return _request('/api/v1/platform/data-quality/catalog${query.isEmpty ? '' : '?$query'}');
  }

  Future<Map<String, dynamic>> createContract(Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/contracts', method: 'POST', body: input);

  Future<Map<String, dynamic>> approveContract(String contractId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/contracts/$contractId/approval', method: 'POST', body: input);

  Future<Map<String, dynamic>> createRule(String contractId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/contracts/$contractId/rules', method: 'POST', body: input);

  Future<Map<String, dynamic>> startRun(Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/runs', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordResult(String runId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/runs/$runId/results', method: 'POST', body: input);

  Future<Map<String, dynamic>> triageException(String exceptionId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/exceptions/$exceptionId/triage', method: 'POST', body: input);

  Future<Map<String, dynamic>> decideDuplicate(String clusterId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/duplicate-clusters/$clusterId/decision', method: 'POST', body: input);

  Future<Map<String, dynamic>> createRemediation(Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/remediation-plans', method: 'POST', body: input);

  Future<Map<String, dynamic>> approveRemediation(String planId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/remediation-plans/$planId/approval', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordRemediationAction(String planId, Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/remediation-plans/$planId/actions', method: 'POST', body: input);

  Future<Map<String, dynamic>> reconcile(Map<String, dynamic> input) =>
      _request('/api/v1/platform/data-quality/reconciliations', method: 'POST', body: input);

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
    final response = await http.Response.fromStream(await client.send(request));
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw StateError('Data Quality Center request failed (${response.statusCode})');
    }
    return jsonDecode(response.body) as Map<String, dynamic>;
  }
}
