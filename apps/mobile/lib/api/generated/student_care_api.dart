import 'dart:convert';
import 'package:http/http.dart' as http;

typedef StudentCareJson = Map<String, dynamic>;

final class StudentCareApi {
  StudentCareApi({
    required this.baseUri,
    required this.tenantId,
    required this.institutionId,
    required this.campusId,
    required this.bearerToken,
    http.Client? client,
  }) : _client = client ?? http.Client();

  final Uri baseUri;
  final String tenantId;
  final String institutionId;
  final String campusId;
  final String bearerToken;
  final http.Client _client;

  Future<StudentCareJson> overview() => _request('GET', '/api/v1/wellbeing/overview');
  Future<StudentCareJson> familyServices({int page = 1, int perPage = 25}) =>
      _request('GET', '/api/v1/family-engagement/services', query: {'page': '$page', 'per_page': '$perPage'});
  Future<StudentCareJson> familyConsents() => _request('GET', '/api/v1/family-engagement/consents');
  Future<StudentCareJson> safetyReadiness() => _request('GET', '/api/v1/campus-safety/readiness');
  Future<StudentCareJson> safetyCommand() => _request('GET', '/api/v1/campus-safety/command-view');
  Future<StudentCareJson> wellbeingSupport() => _request('GET', '/api/v1/wellbeing/support');
  Future<StudentCareJson> wellbeingRestricted() => _request('GET', '/api/v1/wellbeing/restricted-casework');

  Future<StudentCareJson> transitionFamilyRequest(String requestId, StudentCareJson body) =>
      _request('POST', '/api/v1/family-engagement/requests/$requestId/transitions', body: body);
  Future<StudentCareJson> confirmFamilyAppointment(String appointmentId, StudentCareJson body) =>
      _request('POST', '/api/v1/family-engagement/appointments/$appointmentId/confirmation', body: body);
  Future<StudentCareJson> transitionSafetyIncident(String incidentId, StudentCareJson body) =>
      _request('POST', '/api/v1/campus-safety/incidents/$incidentId/transitions', body: body);
  Future<StudentCareJson> transitionSafeguardingCase(String caseId, StudentCareJson body) =>
      _request('POST', '/api/v1/wellbeing/safeguarding-cases/$caseId/transitions', body: body);

  Future<StudentCareJson> _request(String method, String path, {StudentCareJson? body, Map<String, String>? query}) async {
    final uri = baseUri.resolve(path).replace(queryParameters: query?.isEmpty == true ? null : query);
    final request = http.Request(method, uri)
      ..headers.addAll({
        'Accept': 'application/vnd.api+json',
        'Authorization': 'Bearer $bearerToken',
        'Content-Type': 'application/json',
        'X-Tenant-ID': tenantId,
        'X-Institution-ID': institutionId,
        'X-Campus-ID': campusId,
      });
    if (body != null) request.body = jsonEncode(body);
    final response = await http.Response.fromStream(await _client.send(request));
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw StateError('Student care request failed (${response.statusCode})');
    }
    return jsonDecode(response.body) as StudentCareJson;
  }
}
