import 'dart:convert';
import 'package:http/http.dart' as http;

class WellbeingCenterApi {
  WellbeingCenterApi({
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
    return _request('/api/v1/wellbeing/catalog${query.isEmpty ? '' : '?$query'}');
  }

  Future<Map<String, dynamic>> stagePolicy(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/policies', method: 'POST', body: input);

  Future<Map<String, dynamic>> approvePolicy(String policyId, Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/policies/$policyId/approval', method: 'POST', body: input);

  Future<Map<String, dynamic>> upsertMedicalProfile(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/medical-profiles', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordConsent(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/consent-receipts', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordClinicEncounter(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/clinic-encounters', method: 'POST', body: input);

  Future<Map<String, dynamic>> openSafeguardingCase(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/safeguarding-cases', method: 'POST', body: input);

  Future<Map<String, dynamic>> transitionSafeguardingCase(String caseId, Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/safeguarding-cases/$caseId/transitions', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordBehaviourIncident(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/behaviour-incidents', method: 'POST', body: input);

  Future<Map<String, dynamic>> createInterventionPlan(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/intervention-plans', method: 'POST', body: input);

  Future<Map<String, dynamic>> approveInterventionPlan(String planId, Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/intervention-plans/$planId/approval', method: 'POST', body: input);

  Future<Map<String, dynamic>> reviewInterventionPlan(String planId, Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/intervention-plans/$planId/reviews', method: 'POST', body: input);

  Future<Map<String, dynamic>> recordDisclosure(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/disclosure-receipts', method: 'POST', body: input);

  Future<Map<String, dynamic>> reconcile(Map<String, dynamic> input) =>
      _request('/api/v1/wellbeing/reconciliations', method: 'POST', body: input);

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
      throw StateError('Wellbeing Center request failed (${response.statusCode})');
    }
    return jsonDecode(response.body) as Map<String, dynamic>;
  }
}
