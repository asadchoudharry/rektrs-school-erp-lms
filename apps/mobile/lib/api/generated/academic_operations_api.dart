// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// The Flutter app injects its authenticated transport and offline mutation queue.

typedef JsonMap = Map<String, Object?>;

class AcademicOperationsContext {
  const AcademicOperationsContext({
    required this.accessToken,
    required this.tenantId,
    required this.institutionId,
    required this.campusId,
    required this.academicSessionId,
  });

  final String accessToken;
  final String tenantId;
  final String institutionId;
  final String campusId;
  final String academicSessionId;
}

abstract interface class AcademicOperationsTransport {
  Future<JsonMap> request(
    String method,
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class AcademicOperationsApi {
  const AcademicOperationsApi({
    required this.transport,
    required this.context,
  });

  final AcademicOperationsTransport transport;
  final AcademicOperationsContext context;

  Future<JsonMap> getOverview() => _request(
        'GET',
        '/api/v1/academic-operations/overview',
        const {},
      );

  Future<JsonMap> getAttendance({
    String? date,
    String? academicSectionId,
    String? scope,
    int page = 1,
    int perPage = 50,
  }) =>
      _request(
        'GET',
        _withQuery('/api/v1/academic-operations/attendance', {
          if (date != null) 'date': date,
          if (academicSectionId != null) 'academic_section_id': academicSectionId,
          if (scope != null) 'scope': scope,
          'page': '$page',
          'per_page': '$perPage',
        }),
        const {},
      );

  Future<JsonMap> getTimetable({
    int? weekday,
    String? academicSectionId,
    int page = 1,
    int perPage = 100,
  }) => _request(
        'GET',
        _withQuery('/api/v1/academic-operations/timetable', {
          if (weekday != null) 'weekday': '$weekday',
          if (academicSectionId != null) 'academic_section_id': academicSectionId,
          'page': '$page',
          'per_page': '$perPage',
        }),
        const {},
      );

  Future<JsonMap> getExamWorkspace({
    String? status,
    String? assessmentId,
    int page = 1,
    int perPage = 25,
  }) => _request(
        'GET',
        _withQuery('/api/v1/academic-operations/exam-workspace', {
          if (status != null) 'status': status,
          if (assessmentId != null) 'assessment_id': assessmentId,
          'page': '$page',
          'per_page': '$perPage',
        }),
        const {},
      );

  Future<JsonMap> getReportJobs({String? status, int page = 1, int perPage = 25}) => _request(
        'GET',
        _withQuery('/api/v1/academic-operations/report-jobs', {
          if (status != null) 'status': status,
          'page': '$page',
          'per_page': '$perPage',
        }),
        const {},
      );

  Future<JsonMap> createTimetableEntry(
    JsonMap body, {
    required String idempotencyKey,
  }) =>
      _request(
        'POST',
        '/api/v1/academic-operations/timetable-entries',
        body,
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> submitAttendanceRegister(
    JsonMap body, {
    required String idempotencyKey,
  }) =>
      _request(
        'POST',
        '/api/v1/academic-operations/attendance-registers',
        body,
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> submitStaffAttendanceRegister(
    JsonMap body, {
    required String idempotencyKey,
  }) =>
      _request(
        'POST',
        '/api/v1/academic-operations/staff-attendance-registers',
        body,
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> requestAttendanceCorrection(
    String entryId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/attendance-entries/$entryId/corrections',
        body,
      );

  Future<JsonMap> decideAttendanceCorrection(
    String correctionId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/attendance-corrections/$correctionId/decision',
        body,
      );

  Future<JsonMap> requestTimetableSubstitution(
    String entryId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/timetable-entries/$entryId/substitutions',
        body,
      );

  Future<JsonMap> decideTimetableSubstitution(
    String substitutionId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/timetable-substitutions/$substitutionId/decision',
        body,
      );

  Future<JsonMap> getSubjects({int page = 1, int perPage = 100}) =>
      _request('GET', _withQuery('/api/v1/academics/subjects', {
        'page': '$page',
        'per_page': '$perPage',
      }), const {});

  Future<JsonMap> createSubject(JsonMap body) =>
      _request('POST', '/api/v1/academics/subjects', body);

  Future<JsonMap> getSubjectOfferings({
    required String academicSessionId,
    String? academicSectionId,
    String? subjectId,
    int page = 1,
    int perPage = 100,
  }) =>
      _request('GET', _withQuery('/api/v1/academics/subject-offerings', {
        'academic_session_id': academicSessionId,
        if (academicSectionId != null) 'academic_section_id': academicSectionId,
        if (subjectId != null) 'subject_id': subjectId,
        'page': '$page',
        'per_page': '$perPage',
      }), const {});

  Future<JsonMap> createSubjectOffering(JsonMap body) =>
      _request('POST', '/api/v1/academics/subject-offerings', body);

  Future<JsonMap> updateSubjectOffering(String id, JsonMap body) => _request('PATCH', '/api/v1/academics/subject-offerings/$id', body);
  Future<JsonMap> deleteSubjectOffering(String id) => _request('DELETE', '/api/v1/academics/subject-offerings/$id', const {});
  Future<JsonMap> createExamSetupWithAssessments(JsonMap body) {
    final assessments = body['assessments'];
    if (assessments is! List || assessments.isEmpty) throw ArgumentError.value(assessments, 'assessments', 'At least one assessment is required.');
    return createExamSetup(body);
  }

  Future<JsonMap> createExamSetup(JsonMap body) => _request(
        'POST',
        '/api/v1/academic-operations/exams',
        body,
      );

  Future<JsonMap> recordAssessmentExtensionEvidence(
    String extensionId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/assessment-extensions/$extensionId/evidence',
        body,
      );

  Future<JsonMap> recordAssessmentMarks(
    String assessmentId,
    JsonMap body,
  ) =>
      _request(
        'PUT',
        '/api/v1/academic-operations/assessments/$assessmentId/marks',
        body,
      );

  Future<JsonMap> lockExamResults(String examId) => _request(
        'POST',
        '/api/v1/academic-operations/exams/$examId/result-lock',
        const {},
      );

  Future<JsonMap> approveExamResults(String examId) => _request(
        'POST',
        '/api/v1/academic-operations/exams/$examId/result-approval',
        const {},
      );

  Future<JsonMap> publishExamResults(String examId, JsonMap body) => _request(
        'POST',
        '/api/v1/academic-operations/exams/$examId/result-publication',
        body,
      );

  Future<JsonMap> queueAcademicReport(JsonMap body) {
    final purpose = body['purpose'];
    if (purpose is! String || purpose.trim().isEmpty) {
      throw ArgumentError.value(
        purpose,
        'purpose',
        'A report export purpose is required.',
      );
    }
    return _request(
      'POST',
      '/api/v1/academic-operations/report-jobs',
      body,
    );
  }

  Future<JsonMap> acknowledgeResultPublication(
    String publicationId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/academic-operations/result-publications/$publicationId/acknowledgements',
        body,
      );

  Future<JsonMap> _request(
    String method,
    String path,
    JsonMap body, {
    String? idempotencyKey,
  }) {
    if (idempotencyKey != null && idempotencyKey.length < 16) {
      throw ArgumentError.value(
        idempotencyKey,
        'idempotencyKey',
        'Must contain at least 16 characters.',
      );
    }

    return transport.request(
      method,
      path,
      body: body,
      headers: {
        'Accept': 'application/vnd.api+json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ${context.accessToken}',
        'X-Tenant-ID': context.tenantId,
        'X-Institution-ID': context.institutionId,
        'X-Campus-ID': context.campusId,
        'X-Academic-Session-ID': context.academicSessionId,
        if (idempotencyKey != null) 'Idempotency-Key': idempotencyKey,
      },
    );
  }

  String _withQuery(String path, Map<String, String> query) {
    if (query.isEmpty) return path;
    return Uri(path: path, queryParameters: query).toString();
  }
}
