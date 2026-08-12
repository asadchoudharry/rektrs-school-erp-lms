typedef CampusSafetyRequest = Map<String, dynamic>;
typedef CampusSafetyTransport = Future<dynamic> Function(
  String method,
  String path, {
  CampusSafetyRequest? body,
  Map<String, dynamic>? query,
  Map<String, String>? headers,
});

final class CampusSafetyApi {
  CampusSafetyApi({required this.tenantId, required CampusSafetyTransport request}) : _request = request;

  final String tenantId;
  final CampusSafetyTransport _request;
  Map<String, String> get _headers => {'X-Tenant-ID': tenantId};

  Future<dynamic> catalog([Map<String, dynamic>? filters]) => _request('GET', '/api/v1/campus-safety/catalog', query: filters, headers: _headers);
  Future<dynamic> stagePolicy(CampusSafetyRequest body) => _post('/api/v1/campus-safety/policies', body);
  Future<dynamic> approvePolicy(String policyId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/policies/$policyId/approval', body);
  Future<dynamic> registerRiskPlan(CampusSafetyRequest body) => _post('/api/v1/campus-safety/risk-plans', body);
  Future<dynamic> scheduleDrill(CampusSafetyRequest body) => _post('/api/v1/campus-safety/drills', body);
  Future<dynamic> completeDrill(String drillId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/drills/$drillId/completion', body);
  Future<dynamic> openIncident(CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents', body);
  Future<dynamic> transitionIncident(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/transitions', body);
  Future<dynamic> captureAccountability(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/accountability-snapshots', body);
  Future<dynamic> recordMissingPerson(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/missing-persons', body);
  Future<dynamic> openReunification(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/reunification-sessions', body);
  Future<dynamic> recordRelease(String sessionId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/reunification-sessions/$sessionId/receipts', body);
  Future<dynamic> issuePublicUpdate(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/public-updates', body);
  Future<dynamic> closeAfterAction(String incidentId, CampusSafetyRequest body) => _post('/api/v1/campus-safety/incidents/$incidentId/after-action', body);
  Future<dynamic> reconcile(CampusSafetyRequest body) => _post('/api/v1/campus-safety/reconciliations', body);

  Future<dynamic> _post(String path, CampusSafetyRequest body) =>
      _request('POST', path, body: body, headers: _headers);
}
