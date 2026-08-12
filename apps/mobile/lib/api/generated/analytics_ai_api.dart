// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// The transport injects authentication and offline mutation delivery.

typedef JsonMap = Map<String, Object?>;

class AnalyticsAiApiContext {
  const AnalyticsAiApiContext({
    required this.accessToken,
    required this.tenantId,
    required this.institutionId,
    required this.campusId,
  });

  final String accessToken;
  final String tenantId;
  final String institutionId;
  final String campusId;
}

abstract interface class AnalyticsAiApiTransport {
  Future<JsonMap> request(
    String method,
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class AnalyticsAiApi {
  const AnalyticsAiApi({required this.transport, required this.context});

  final AnalyticsAiApiTransport transport;
  final AnalyticsAiApiContext context;

  Future<JsonMap> getOverview() =>
      _request('GET', '/api/v1/intelligence/overview', const {});

  Future<JsonMap> getAnalytics() =>
      _request('GET', '/api/v1/intelligence/analytics', const {});

  Future<JsonMap> getRiskSignals() =>
      _request('GET', '/api/v1/intelligence/risk-signals', const {});

  Future<JsonMap> getAiGovernance() =>
      _request('GET', '/api/v1/intelligence/ai-governance', const {});

  Future<JsonMap> getExtensionCatalog() =>
      _request('GET', '/api/v1/extensions/catalog', const {});

  Future<JsonMap> getExtensionInstallations() =>
      _request('GET', '/api/v1/extensions/installations', const {});

  Future<JsonMap> getCredentialStatus() =>
      _request('GET', '/api/v1/credentials/status', const {});

  Future<JsonMap> recordAnalyticsSnapshot(String metricId, JsonMap body) =>
      _request('POST', '/api/v1/intelligence/metrics/$metricId/snapshots', body);

  Future<JsonMap> createLearnerRiskSignal(String studentId, JsonMap body) {
    final score = body['score_basis_points'];
    if (score is! int || score < 0 || score > 10000) {
      throw ArgumentError('Risk score must use 0–10000 basis points.');
    }
    return _request('POST', '/api/v1/intelligence/students/$studentId/risk-signals', body);
  }

  Future<JsonMap> reviewLearnerRiskSignal(
    String signalId,
    String decision,
    String reasonCode,
  ) =>
      _request(
        'POST',
        '/api/v1/intelligence/risk-signals/$signalId/review',
        {'decision': decision, 'reason_code': reasonCode},
      );

  Future<JsonMap> runRoleAssistant(String profileId, JsonMap body) {
    if (body['age_mode'] == 'minor' && body['consent_receipt_id'] == null) {
      throw ArgumentError('A minor assistant run requires guardian consent evidence.');
    }
    if (body['retrieval_receipt_id'] == null) {
      throw ArgumentError('Assistant run requires an approved retrieval receipt.');
    }
    return _request(
      'POST',
      '/api/v1/intelligence/assistant-profiles/$profileId/runs',
      body,
    );
  }

  Future<JsonMap> recordAiEvaluation(String profileId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/intelligence/assistant-profiles/$profileId/evaluations',
        body,
      );

  Future<JsonMap> authorizeAiRetrieval(JsonMap body) =>
      _request('POST', '/api/v1/intelligence/retrieval-receipts', body);

  Future<JsonMap> configureAiRuntimePolicy(String profileId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/intelligence/assistant-profiles/$profileId/runtime-policies',
        body,
      );

  Future<JsonMap> recordAiPromotionSuite(String profileId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/intelligence/assistant-profiles/$profileId/promotion-suites',
        body,
      );

  Future<JsonMap> registerExtensionPackage(JsonMap body) =>
      _request('POST', '/api/v1/extensions/packages', body);

  Future<JsonMap> recordExtensionSecurityScan(String packageId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/extensions/packages/$packageId/security-scans',
        body,
      );

  Future<JsonMap> decideExtensionPackage(String packageId, String decision) =>
      _request(
        'POST',
        '/api/v1/extensions/packages/$packageId/decision',
        {'decision': decision},
      );

  Future<JsonMap> requestExtensionInstallation(String packageId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/extensions/packages/$packageId/installations',
        body,
      );

  Future<JsonMap> decideExtensionInstallation(
    String installationId,
    String decision,
  ) =>
      _request(
        'POST',
        '/api/v1/extensions/installations/$installationId/decision',
        {'decision': decision},
      );

  Future<JsonMap> issueVerifiableCredential(JsonMap body) =>
      _request('POST', '/api/v1/credentials', body);

  Future<JsonMap> activateInstitutionPack(String packageId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/extensions/packages/$packageId/pack-activations',
        body,
      );

  Future<JsonMap> _request(String method, String path, JsonMap body) =>
      transport.request(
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
        },
      );
}
