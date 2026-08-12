// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// The Flutter app injects authentication and its offline mutation queue.

typedef JsonMap = Map<String, Object?>;

class LearningApiContext {
  const LearningApiContext({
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

abstract interface class LearningApiTransport {
  Future<JsonMap> request(
    String method,
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class LmsCommunicationsApi {
  const LmsCommunicationsApi({
    required this.transport,
    required this.context,
  });

  final LearningApiTransport transport;
  final LearningApiContext context;

  Future<JsonMap> getLearningOverview() =>
      _request('GET', '/api/v1/lms/overview', const {});

  Future<JsonMap> getLearningCourses() =>
      _request('GET', '/api/v1/lms/courses?per_page=100', const {});

  Future<JsonMap> getLearningAssessments() =>
      _request('GET', '/api/v1/lms/assessments', const {});

  Future<JsonMap> getLearningGradebook() =>
      _request('GET', '/api/v1/lms/gradebook', const {});

  Future<JsonMap> getLiveClasses() =>
      _request('GET', '/api/v1/live-classes/sessions', const {});

  Future<JsonMap> getCommunicationCampaigns() =>
      _request('GET', '/api/v1/communications/campaigns', const {});

  Future<JsonMap> createLmsCourse(JsonMap body) =>
      _request('POST', '/api/v1/lms/courses', body);

  Future<JsonMap> publishLmsCourse(String courseId) =>
      _request('POST', '/api/v1/lms/courses/$courseId/publication', const {});

  Future<JsonMap> enrollLmsStudent(String courseId, JsonMap body) =>
      _request('POST', '/api/v1/lms/courses/$courseId/enrollments', body);

  Future<JsonMap> submitLmsAssignment(String assignmentId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/lms/assignments/$assignmentId/submissions',
        body,
      );

  Future<JsonMap> gradeLmsSubmission(String submissionId, JsonMap body) =>
      _request('PUT', '/api/v1/lms/submissions/$submissionId/grade', body);

  Future<JsonMap> submitLmsQuizAttempt(String quizId, JsonMap body) =>
      _request('POST', '/api/v1/lms/quizzes/$quizId/attempts', body);

  Future<JsonMap> scheduleLiveClass(JsonMap body) =>
      _request('POST', '/api/v1/live-classes/sessions', body);

  Future<JsonMap> recordLiveAttendanceEvent(String sessionId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/live-classes/sessions/$sessionId/attendance-events',
        body,
      );

  Future<JsonMap> createCommunicationCampaign(JsonMap body) =>
      _request('POST', '/api/v1/communications/campaigns', body);

  Future<JsonMap> decideCommunicationCampaign(
    String campaignId,
    String decision,
  ) =>
      _request(
        'POST',
        '/api/v1/communications/campaigns/$campaignId/decision',
        {'decision': decision},
      );

  Future<JsonMap> importLmsInteroperabilityPackage(
    String courseId,
    JsonMap body,
  ) {
    final expectedPrefix = 'tenants/${context.tenantId}/learning/';
    final storagePath = body['storage_path'];
    if (storagePath is! String || !storagePath.startsWith(expectedPrefix)) {
      throw ArgumentError(
        'Learning packages require a tenant-isolated storage path.',
      );
    }
    return _request(
      'POST',
      '/api/v1/lms/courses/$courseId/interoperability-packages',
      body,
    );
  }

  Future<JsonMap> decideLmsInteroperabilityPackage(
    String packageId,
    String decision,
  ) =>
      _request(
        'POST',
        '/api/v1/lms/interoperability-packages/$packageId/decision',
        {'decision': decision},
      );

  Future<JsonMap> ingestLmsXapiStatement(JsonMap body) =>
      _request('POST', '/api/v1/lms/xapi/statements', body);

  Future<JsonMap> recordLmsLtiLaunch(
    String toolId,
    String courseId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/lms/lti/tools/$toolId/courses/$courseId/launches',
        body,
      );

  Future<JsonMap> moderateLearningDiscussionPost(
    String postId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/lms/discussion-posts/$postId/moderation',
        body,
      );

  Future<JsonMap> issueLearningCertificate(
    String templateId,
    String courseId,
    JsonMap body,
  ) =>
      _request(
        'POST',
        '/api/v1/lms/certificate-templates/$templateId/courses/$courseId/issuances',
        body,
      );

  Future<JsonMap> queueLearningRealtimeEvent(JsonMap body) =>
      _request('POST', '/api/v1/lms/realtime-events', body);

  Future<JsonMap> _request(String method, String path, JsonMap body) {
    _assertBasisPoints(body);
    _assertIdentityKeys(body);
    _assertSha256Evidence(body);
    _assertHashes(body);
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
      },
    );
  }

  void _assertBasisPoints(Object? value) {
    if (value is Map) {
      for (final entry in value.entries) {
        if (entry.key.toString().endsWith('_basis_points') &&
            (entry.value is! int ||
                (entry.value as int) < 0 ||
                (entry.value as int) > 10000)) {
          throw ArgumentError(
            'Scores must be integer basis points from 0 through 10000.',
          );
        }
        _assertBasisPoints(entry.value);
      }
    } else if (value is Iterable) {
      for (final item in value) {
        _assertBasisPoints(item);
      }
    }
  }

  void _assertIdentityKeys(JsonMap body) {
    for (final key in const [
      'idempotency_key',
      'enrollment_key',
      'external_event_key',
      'event_key',
      'package_key',
      'statement_key',
      'launch_key',
      'issuance_key',
    ]) {
      final value = body[key];
      if (value is String && value.length < 16) {
        throw ArgumentError('$key must contain at least 16 characters.');
      }
    }
  }

  void _assertHashes(Object? value) {
    final sha256 = RegExp(r'^[a-f0-9]{64}$');
    if (value is Map) {
      for (final entry in value.entries) {
        final key = entry.key.toString();
        if ((key.endsWith('_hash') || key.endsWith('_checksum')) &&
            entry.value is String &&
            !sha256.hasMatch(entry.value as String)) {
          throw ArgumentError('$key must be a lowercase SHA-256 hash.');
        }
        _assertHashes(entry.value);
      }
    } else if (value is Iterable) {
      for (final item in value) {
        _assertHashes(item);
      }
    }
  }

  void _assertSha256Evidence(Object? value) {
    if (value is Map) {
      for (final entry in value.entries) {
        final key = entry.key.toString();
        final evidence = entry.value;
        if ((key.endsWith('_hash') || key.endsWith('_checksum')) &&
            evidence != null &&
            (evidence is! String ||
                !RegExp(r'^[a-f0-9]{64}$').hasMatch(evidence))) {
          throw ArgumentError('$key must be a lowercase SHA-256 hash.');
        }
        _assertSha256Evidence(evidence);
      }
    } else if (value is Iterable) {
      for (final item in value) {
        _assertSha256Evidence(item);
      }
    }
  }
}
