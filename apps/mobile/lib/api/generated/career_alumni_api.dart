typedef CareerAlumniRequest = Map<String, dynamic>;
typedef CareerAlumniTransport = Future<dynamic> Function(
  String method,
  String path, {
  CareerAlumniRequest? body,
  Map<String, dynamic>? query,
  Map<String, String>? headers,
});

final class CareerAlumniApi {
  CareerAlumniApi({required this.tenantId, required CareerAlumniTransport request}) : _request = request;

  final String tenantId;
  final CareerAlumniTransport _request;
  Map<String, String> get _headers => {'X-Tenant-ID': tenantId};

  Future<dynamic> catalog([Map<String, dynamic>? filters]) =>
      _request('GET', '/api/v1/career-alumni/catalog', query: filters, headers: _headers);
  Future<dynamic> stagePolicy(CareerAlumniRequest body) => _post('/api/v1/career-alumni/policies', body);
  Future<dynamic> approvePolicy(String policyId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/policies/$policyId/approval', body);
  Future<dynamic> createPortfolio(CareerAlumniRequest body) => _post('/api/v1/career-alumni/portfolios', body);
  Future<dynamic> addEvidence(String portfolioId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/portfolios/$portfolioId/evidence', body);
  Future<dynamic> publishPortfolio(String portfolioId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/portfolios/$portfolioId/publication', body);
  Future<dynamic> createOpportunity(CareerAlumniRequest body) => _post('/api/v1/career-alumni/opportunities', body);
  Future<dynamic> approveOpportunity(String opportunityId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/opportunities/$opportunityId/approval', body);
  Future<dynamic> submitApplication(String opportunityId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/opportunities/$opportunityId/applications', body);
  Future<dynamic> transitionApplication(String applicationId, CareerAlumniRequest body) => _post('/api/v1/career-alumni/applications/$applicationId/transitions', body);
  Future<dynamic> verifyPlacement(CareerAlumniRequest body) => _post('/api/v1/career-alumni/placements', body);
  Future<dynamic> transitionAlumni(CareerAlumniRequest body) => _post('/api/v1/career-alumni/alumni/transitions', body);
  Future<dynamic> createMentorship(CareerAlumniRequest body) => _post('/api/v1/career-alumni/mentorships', body);
  Future<dynamic> recordEngagement(CareerAlumniRequest body) => _post('/api/v1/career-alumni/engagements', body);
  Future<dynamic> reconcile(CareerAlumniRequest body) => _post('/api/v1/career-alumni/reconciliations', body);

  Future<dynamic> _post(String path, CareerAlumniRequest body) =>
      _request('POST', path, body: body, headers: _headers);
}
