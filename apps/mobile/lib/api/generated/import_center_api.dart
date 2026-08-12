import 'dart:convert';
import 'dart:io';

final class ImportCenterApi {
  const ImportCenterApi({
    required this.baseUri,
    required this.accessToken,
    required this.tenantId,
    required this.client,
  });

  final Uri baseUri;
  final String accessToken;
  final String tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stageImportTemplate(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/imports/templates', input);

  Future<Map<String, Object?>> approveImportTemplate(
    String templateId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/imports/templates/$templateId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> createImportBatch(Map<String, Object?> input) =>
      _request('POST', '/api/v1/platform/imports/batches', input);

  Future<Map<String, Object?>> recordImportValidation(
    String batchId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/imports/batches/$batchId/validations', input);

  Future<Map<String, Object?>> approveImportBatch(
    String batchId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/imports/batches/$batchId/approval', input);

  Future<Map<String, Object?>> recordImportChunk(
    String batchId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/imports/batches/$batchId/chunks', input);

  Future<Map<String, Object?>> recordImportRollback(
    String batchId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/imports/batches/$batchId/rollback', input);

  Future<Map<String, Object?>> recordImportReconciliation(
    String batchId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/imports/batches/$batchId/reconciliations', input);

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
      throw HttpException('Import Center request failed with ${response.statusCode}');
    }

    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
