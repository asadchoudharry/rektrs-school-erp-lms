import 'dart:convert';
import 'dart:io';

final class PlatformBillingApi {
  const PlatformBillingApi({
    required this.baseUri,
    required this.accessToken,
    required this.client,
    this.tenantId,
  });

  final Uri baseUri;
  final String accessToken;
  final String? tenantId;
  final HttpClient client;

  Future<Map<String, Object?>> stagePlanVersion(
    String planId,
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/billing/plans/$planId/versions', input);

  Future<Map<String, Object?>> approvePlanVersion(
    String versionId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/billing/plan-versions/$versionId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> requestSubscriptionChange(
    String subscriptionId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/billing/subscriptions/$subscriptionId/change-requests',
    input,
  );

  Future<Map<String, Object?>> approveSubscriptionChange(
    String changeId,
    String evidenceChecksum,
  ) => _request(
    'POST',
    '/api/v1/platform/billing/subscription-change-requests/$changeId/approval',
    {'approval_evidence_checksum': evidenceChecksum},
  );

  Future<Map<String, Object?>> issuePlatformInvoice(
    String subscriptionId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/platform/billing/subscriptions/$subscriptionId/invoices',
    input,
  );

  Future<Map<String, Object?>> processGatewayEvent(
    Map<String, Object?> input,
    String providerSignature,
  ) => _request(
    'POST',
    '/api/v1/platform/billing/gateway-events',
    input,
    additionalHeaders: {'X-Provider-Signature': providerSignature},
  );

  Future<Map<String, Object?>> recordBillingReconciliation(
    Map<String, Object?> input,
  ) => _request('POST', '/api/v1/platform/billing/reconciliations', input);

  Future<Map<String, Object?>> _request(
    String method,
    String path,
    Map<String, Object?> body, {
    Map<String, String> additionalHeaders = const {},
  }) async {
    final request = await client.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer $accessToken')
      ..set(HttpHeaders.contentTypeHeader, 'application/json');
    if (tenantId case final value?) {
      request.headers.set('X-Tenant-ID', value);
    }
    additionalHeaders.forEach(request.headers.set);
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Platform billing request failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
