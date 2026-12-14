// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// The Flutter app injects authentication and its offline mutation queue.

typedef JsonMap = Map<String, Object?>;

class SubmitAdmissionApplicationInput {
  const SubmitAdmissionApplicationInput({
    required this.numberSequenceId,
    required this.periodKey,
    required this.applicantName,
    required this.dateOfBirth,
    required this.guardianName,
    required this.guardianPhone,
    this.admissionCampaignId,
    this.academicProgramId,
    this.academicClassId,
    this.guardianEmail,
    this.source,
    this.documentChecklist = const [],
  });

  final String numberSequenceId;
  final String periodKey;
  final String applicantName;
  final String dateOfBirth;
  final String guardianName;
  final String guardianPhone;
  final String? admissionCampaignId;
  final String? academicProgramId;
  final String? academicClassId;
  final String? guardianEmail;
  final String? source;
  final List<JsonMap> documentChecklist;

  JsonMap toJson() => {
        'number_sequence_id': numberSequenceId,
        'period_key': periodKey,
        'applicant_name': applicantName,
        'date_of_birth': dateOfBirth,
        'guardian_name': guardianName,
        'guardian_phone': guardianPhone,
        if (admissionCampaignId != null) 'admission_campaign_id': admissionCampaignId,
        if (academicProgramId != null) 'academic_program_id': academicProgramId,
        if (academicClassId != null) 'academic_class_id': academicClassId,
        if (guardianEmail != null) 'guardian_email': guardianEmail,
        if (source != null) 'source': source,
        if (documentChecklist.isNotEmpty) 'document_checklist': documentChecklist,
      };
}

class ConvertAcceptedAdmissionInput {
  const ConvertAcceptedAdmissionInput({
    required this.studentNumberSequenceId,
    required this.householdNumberSequenceId,
    required this.familyAccountNumberSequenceId,
    required this.periodKey,
    required this.studentGivenName,
    required this.guardianGivenName,
    required this.guardianRelationship,
    required this.academicSectionId,
    required this.admittedOn,
    this.studentMiddleName,
    this.studentFamilyName,
    this.guardianFamilyName,
    this.guardianFinancialResponsibility,
    this.guardianCanPickUp,
    this.primaryLanguage,
    this.rollNumber,
  });

  final String studentNumberSequenceId;
  final String householdNumberSequenceId;
  final String familyAccountNumberSequenceId;
  final String periodKey;
  final String studentGivenName;
  final String? studentMiddleName;
  final String? studentFamilyName;
  final String guardianGivenName;
  final String? guardianFamilyName;
  final String guardianRelationship;
  final bool? guardianFinancialResponsibility;
  final bool? guardianCanPickUp;
  final String? primaryLanguage;
  final String academicSectionId;
  final String admittedOn;
  final String? rollNumber;

  JsonMap toJson() => {
        'student_number_sequence_id': studentNumberSequenceId,
        'household_number_sequence_id': householdNumberSequenceId,
        'family_account_number_sequence_id': familyAccountNumberSequenceId,
        'period_key': periodKey,
        'student_given_name': studentGivenName,
        if (studentMiddleName != null) 'student_middle_name': studentMiddleName,
        if (studentFamilyName != null) 'student_family_name': studentFamilyName,
        'guardian_given_name': guardianGivenName,
        if (guardianFamilyName != null) 'guardian_family_name': guardianFamilyName,
        'guardian_relationship': guardianRelationship,
        if (guardianFinancialResponsibility != null)
          'guardian_financial_responsibility': guardianFinancialResponsibility,
        if (guardianCanPickUp != null) 'guardian_can_pick_up': guardianCanPickUp,
        if (primaryLanguage != null) 'primary_language': primaryLanguage,
        'academic_section_id': academicSectionId,
        'admitted_on': admittedOn,
        if (rollNumber != null) 'roll_number': rollNumber,
      };
}

class AdmissionsFinanceContext {
  const AdmissionsFinanceContext({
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

abstract interface class AdmissionsFinanceTransport {
  Future<JsonMap> request(
    String method,
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class AdmissionsFinanceApi {
  const AdmissionsFinanceApi({
    required this.transport,
    required this.context,
  });

  final AdmissionsFinanceTransport transport;
  final AdmissionsFinanceContext context;

  Future<JsonMap> getAdmissionsOverview() =>
      _get('/api/v1/admissions/overview');

  Future<JsonMap> getAdmissionApplications({
    String? query,
    String? status,
    String? source,
    int page = 1,
    int perPage = 25,
  }) =>
      _get(_withQuery('/api/v1/admissions/applications', {
        'q': query,
        'status': status,
        'source': source,
        'page': page,
        'per_page': perPage,
      }));

  Future<JsonMap> getFinanceOverview() =>
      _get('/api/v1/finance/overview');

  Future<JsonMap> getFeePlans({String? status, int page = 1, int perPage = 25}) =>
      _get(_withQuery('/api/v1/finance/fee-plans', {
        'status': status,
        'page': page,
        'per_page': perPage,
      }));

  Future<JsonMap> getFamilyAccounts({
    String? query,
    String? status,
    int page = 1,
    int perPage = 25,
  }) =>
      _get(_withQuery('/api/v1/finance/family-accounts', {
        'q': query,
        'status': status,
        'page': page,
        'per_page': perPage,
      }));

  Future<JsonMap> getFamilyAccount(String accountId) =>
      _get('/api/v1/finance/family-accounts/$accountId');

  Future<JsonMap> getFinanceAdjustments() =>
      _get('/api/v1/finance/adjustments');

  Future<JsonMap> getFinanceOperations() =>
      _get('/api/v1/finance/operations');

  Future<JsonMap> submitAdmissionApplication(
    SubmitAdmissionApplicationInput body, {
    required String idempotencyKey,
  }) =>
      _request(
        '/api/v1/admissions/applications',
        body.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> transitionAdmissionApplication(
    String applicationId,
    JsonMap body,
  ) =>
      _request(
        '/api/v1/admissions/applications/$applicationId/transitions',
        body,
      );

  Future<JsonMap> convertAcceptedAdmission(
    String applicationId,
    ConvertAcceptedAdmissionInput body, {
    required String idempotencyKey,
  }) =>
      _request(
        '/api/v1/admissions/applications/$applicationId/enrollment-conversions',
        body.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> publishFeePlan(JsonMap body) =>
      _request('/api/v1/finance/fee-plans', body);

  Future<JsonMap> postFamilyInvoice(
    String accountId,
    JsonMap body, {
    required String idempotencyKey,
  }) =>
      _request(
        '/api/v1/finance/family-accounts/$accountId/invoices',
        body,
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> recordFamilyPayment(
    String accountId,
    JsonMap body, {
    required String idempotencyKey,
  }) =>
      _request(
        '/api/v1/finance/family-accounts/$accountId/payments',
        body,
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> decideFeeConcession(String concessionId, String decision) =>
      _request(
        '/api/v1/finance/concessions/$concessionId/decision',
        {'decision': decision},
      );

  Future<JsonMap> decideFinanceRefund(String refundId, String decision) =>
      _request(
        '/api/v1/finance/refunds/$refundId/decision',
        {'decision': decision},
      );

  Future<JsonMap> assignFeePlan(String planId, JsonMap body) =>
      _request('/api/v1/finance/fee-plans/$planId/assignments', body);

  Future<JsonMap> bulkAssignFeePlan(String planId, JsonMap body) =>
      _request('/api/v1/finance/fee-plans/$planId/bulk-assignments', body);

  Future<JsonMap> queueFinanceReceipt(String paymentId, JsonMap body) =>
      _request('/api/v1/finance/payments/$paymentId/receipt-jobs', body);

  Future<JsonMap> createFeeReminderCampaign(JsonMap body) =>
      _request('/api/v1/finance/reminder-campaigns', body);

  Future<JsonMap> decideFeeReminderCampaign(
    String campaignId,
    String decision,
  ) =>
      _request(
        '/api/v1/finance/reminder-campaigns/$campaignId/decision',
        {'decision': decision},
      );

  Future<JsonMap> requestFinancePeriodClose(String periodId) =>
      _request(
        '/api/v1/finance/accounting-periods/$periodId/close-request',
        const {},
      );

  Future<JsonMap> decideFinancePeriodClose(
    String periodId,
    String decision,
  ) =>
      _request(
        '/api/v1/finance/accounting-periods/$periodId/close-decision',
        {'decision': decision},
      );

  Future<JsonMap> queueFinanceExport(JsonMap body) =>
      _request('/api/v1/finance/export-jobs', body);

  Future<JsonMap> _request(
    String path,
    JsonMap body, {
    String? idempotencyKey,
  }) {
    if (idempotencyKey != null &&
        (idempotencyKey.length < 16 || idempotencyKey.length > 180)) {
      throw ArgumentError.value(
        idempotencyKey,
        'idempotencyKey',
        'Must contain between 16 and 180 characters.',
      );
    }
    _assertMinorUnits(body);
    return transport.request(
      'POST',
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

  Future<JsonMap> _get(String path) => transport.request(
        'GET',
        path,
        body: const {},
        headers: _headers(),
      );

  Map<String, String> _headers() => {
        'Accept': 'application/vnd.api+json',
        'Content-Type': 'application/json',
        'Authorization': 'Bearer ${context.accessToken}',
        'X-Tenant-ID': context.tenantId,
        'X-Institution-ID': context.institutionId,
        'X-Campus-ID': context.campusId,
        'X-Academic-Session-ID': context.academicSessionId,
      };

  String _withQuery(String path, Map<String, Object?> values) {
    final query = values.entries
        .where((entry) => entry.value != null && entry.value.toString().isNotEmpty)
        .map((entry) => '${Uri.encodeQueryComponent(entry.key)}=${Uri.encodeQueryComponent(entry.value.toString())}')
        .join('&');
    return query.isEmpty ? path : '$path?$query';
  }

  void _assertMinorUnits(Object? value) {
    if (value is Map) {
      for (final entry in value.entries) {
        if (entry.key.toString().endsWith('_minor') &&
            (entry.value is! int || (entry.value as int) < 0)) {
          throw ArgumentError('Money values must be non-negative integer minor units.');
        }
        _assertMinorUnits(entry.value);
      }
    } else if (value is Iterable) {
      for (final item in value) {
        _assertMinorUnits(item);
      }
    }
  }
}
