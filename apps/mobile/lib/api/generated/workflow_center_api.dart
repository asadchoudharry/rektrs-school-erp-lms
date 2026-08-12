import 'dart:convert';
import 'dart:io';

final class WorkflowCenterApi {
  const WorkflowCenterApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> inbox([Map<String, String> filters = const {}]) =>
      _request('/api/v1/platform/workflows/inbox', null, filters);

  Future<Map<String, Object?>> stageDefinition(Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/definitions', input);

  Future<Map<String, Object?>> approveDefinition(String definitionId, Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/definitions/$definitionId/approval', input);

  Future<Map<String, Object?>> openTask(Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/tasks', input);

  Future<Map<String, Object?>> delegateTask(String taskId, Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/tasks/$taskId/delegations', input);

  Future<Map<String, Object?>> decideTask(String taskId, Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/tasks/$taskId/decisions', input);

  Future<Map<String, Object?>> escalateTask(String taskId, Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/tasks/$taskId/escalations', input);

  Future<Map<String, Object?>> completeTask(String taskId, Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/tasks/$taskId/completion', input);

  Future<Map<String, Object?>> reconcile(Map<String, Object?> input) =>
      _request('/api/v1/platform/workflows/reconciliations', input);

  Future<Map<String, Object?>> _request(
    String path,
    Map<String, Object?>? body, [
    Map<String, String> query = const {},
  ]) async {
    final uri = baseUri.resolve(path).replace(queryParameters: query.isEmpty ? null : query);
    final request = body == null ? await client.getUrl(uri) : await client.postUrl(uri);
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', tenantId);
    if (body != null) request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Workflow Center request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
