import 'dart:convert';
import 'package:http/http.dart' as http;

typedef JsonMap = Map<String, dynamic>;

final class FamilyEngagementApi {
  FamilyEngagementApi({
    required this.baseUri,
    required this.tenantId,
    required this.bearerToken,
    http.Client? client,
  }) : _client = client ?? http.Client();

  final Uri baseUri;
  final String tenantId;
  final String bearerToken;
  final http.Client _client;

  Future<JsonMap> catalog([Map<String, String>? filters]) =>
      _request('GET', '/api/v1/family-engagement/catalog', query: filters);
  Future<JsonMap> stagePolicy(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/policies', body: body);
  Future<JsonMap> approvePolicy(String policyId, JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/policies/$policyId/approval', body: body);
  Future<JsonMap> recordGuardianAuthority(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/guardian-authorities', body: body);
  Future<JsonMap> submitRequest(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/requests', body: body);
  Future<JsonMap> transitionRequest(String requestId, JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/requests/$requestId/transitions', body: body);
  Future<JsonMap> scheduleAppointment(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/appointments', body: body);
  Future<JsonMap> confirmAppointment(String appointmentId, JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/appointments/$appointmentId/confirmation', body: body);
  Future<JsonMap> createConsentCampaign(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/consent-campaigns', body: body);
  Future<JsonMap> recordConsent(String campaignId, JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/consent-campaigns/$campaignId/receipts', body: body);
  Future<JsonMap> submitComplaint(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/complaints', body: body);
  Future<JsonMap> decideAppeal(String complaintId, JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/complaints/$complaintId/appeals', body: body);
  Future<JsonMap> recordResolution(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/resolutions', body: body);
  Future<JsonMap> reconcile(JsonMap body) =>
      _request('POST', '/api/v1/family-engagement/reconciliations', body: body);

  Future<JsonMap> _request(
    String method,
    String path, {
    JsonMap? body,
    Map<String, String>? query,
  }) async {
    final uri = baseUri.resolve(path).replace(queryParameters: query?.isEmpty == true ? null : query);
    final headers = <String, String>{
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer $bearerToken',
      'X-Tenant-ID': tenantId,
    };
    final response = method == 'GET'
        ? await _client.get(uri, headers: headers)
        : await _client.post(uri, headers: headers, body: jsonEncode(body ?? const <String, dynamic>{}));
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw StateError('Family Engagement request failed (${response.statusCode})');
    }
    return jsonDecode(response.body) as JsonMap;
  }
}
