typedef CurriculumQualityRequest = Map<String, dynamic>;
typedef CurriculumQualityTransport = Future<dynamic> Function(
  String method,
  String path, {
  CurriculumQualityRequest? body,
  Map<String, dynamic>? query,
  Map<String, String>? headers,
});

final class CurriculumQualityApi {
  CurriculumQualityApi({required this.tenantId, required CurriculumQualityTransport request}) : _request = request;

  final String tenantId;
  final CurriculumQualityTransport _request;
  Map<String, String> get _headers => {'X-Tenant-ID': tenantId};

  Future<dynamic> catalog([Map<String, dynamic>? filters]) =>
      _request('GET', '/api/v1/curriculum-quality/catalog', query: filters, headers: _headers);
  Future<dynamic> stagePolicy(CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/policies', body);
  Future<dynamic> approvePolicy(String policyId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/policies/$policyId/approval', body);
  Future<dynamic> createFramework(CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/frameworks', body);
  Future<dynamic> createOutcome(String frameworkId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/frameworks/$frameworkId/outcomes', body);
  Future<dynamic> createMap(CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/maps', body);
  Future<dynamic> approveMap(String mapId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/maps/$mapId/approval', body);
  Future<dynamic> createUnit(String mapId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/maps/$mapId/units', body);
  Future<dynamic> createLessonPlan(String unitId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/units/$unitId/lesson-plans', body);
  Future<dynamic> approveLessonPlan(String lessonId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/lesson-plans/$lessonId/approval', body);
  Future<dynamic> recordTeachingEvidence(String lessonId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/lesson-plans/$lessonId/teaching-evidence', body);
  Future<dynamic> linkHomework(String lessonId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/lesson-plans/$lessonId/homework-links', body);
  Future<dynamic> observeLesson(String lessonId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/lesson-plans/$lessonId/observations', body);
  Future<dynamic> createRecoveryPlan(String mapId, CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/maps/$mapId/recovery-plans', body);
  Future<dynamic> createCalendarEvent(CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/calendar-events', body);
  Future<dynamic> reconcile(CurriculumQualityRequest body) => _post('/api/v1/curriculum-quality/reconciliations', body);

  Future<dynamic> _post(String path, CurriculumQualityRequest body) =>
      _request('POST', path, body: body, headers: _headers);
}
