// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// The Flutter app injects its authenticated HTTP transport and offline queue.

typedef JsonMap = Map<String, Object?>;

class SisRequestContext {
  const SisRequestContext({
    required this.accessToken,
    required this.tenantId,
    required this.institutionId,
    required this.campusId,
    this.academicSessionId,
  });

  final String accessToken;
  final String tenantId;
  final String institutionId;
  final String campusId;
  final String? academicSessionId;
}

abstract interface class SisTransport {
  Future<JsonMap> get(
    String path, {
    required Map<String, String> headers,
  });

  Future<JsonMap> post(
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class StudentProfileCorrectionInput {
  const StudentProfileCorrectionInput({
    required this.expectedStudentVersion,
    required this.changes,
    required this.reason,
    required this.evidenceChecksum,
    this.guardianId,
    this.expectedGuardianVersion,
    this.expectedHouseholdVersion,
  });

  final int expectedStudentVersion;
  final JsonMap changes;
  final String reason;
  final String evidenceChecksum;
  final String? guardianId;
  final int? expectedGuardianVersion;
  final int? expectedHouseholdVersion;

  JsonMap toJson() => {
        'expected_student_version': expectedStudentVersion,
        'changes': changes,
        'reason': reason,
        'evidence_checksum': evidenceChecksum,
        if (guardianId != null) 'guardian_id': guardianId,
        if (expectedGuardianVersion != null)
          'expected_guardian_version': expectedGuardianVersion,
        if (expectedHouseholdVersion != null)
          'expected_household_version': expectedHouseholdVersion,
      };
}

class StudentHouseholdTransferInput {
  const StudentHouseholdTransferInput({
    required this.sourceHouseholdId,
    required this.targetHouseholdId,
    required this.targetPrimaryGuardianId,
    required this.expectedStudentVersion,
    required this.expectedSourceHouseholdVersion,
    required this.expectedTargetHouseholdVersion,
    required this.targetRelationship,
    required this.targetFinancialResponsibility,
    required this.targetCanPickUp,
    required this.reason,
    required this.evidenceChecksum,
  });

  final String sourceHouseholdId;
  final String targetHouseholdId;
  final String targetPrimaryGuardianId;
  final int expectedStudentVersion;
  final int expectedSourceHouseholdVersion;
  final int expectedTargetHouseholdVersion;
  final String targetRelationship;
  final bool targetFinancialResponsibility;
  final bool targetCanPickUp;
  final String reason;
  final String evidenceChecksum;

  JsonMap toJson() => {
        'source_household_id': sourceHouseholdId,
        'target_household_id': targetHouseholdId,
        'target_primary_guardian_id': targetPrimaryGuardianId,
        'expected_student_version': expectedStudentVersion,
        'expected_source_household_version': expectedSourceHouseholdVersion,
        'expected_target_household_version': expectedTargetHouseholdVersion,
        'target_relationship': targetRelationship,
        'target_financial_responsibility': targetFinancialResponsibility,
        'target_can_pick_up': targetCanPickUp,
        'reason': reason,
        'evidence_checksum': evidenceChecksum,
      };
}

class StudentDuplicateReviewInput {
  const StudentDuplicateReviewInput({
    required this.canonicalStudentId,
    required this.duplicateStudentId,
    required this.expectedCanonicalVersion,
    required this.expectedDuplicateVersion,
    required this.matchingSignals,
    required this.confidenceBasisPoints,
    required this.reason,
    required this.evidenceChecksum,
  });

  final String canonicalStudentId;
  final String duplicateStudentId;
  final int expectedCanonicalVersion;
  final int expectedDuplicateVersion;
  final List<String> matchingSignals;
  final int confidenceBasisPoints;
  final String reason;
  final String evidenceChecksum;

  JsonMap toJson() => {
        'canonical_student_id': canonicalStudentId,
        'duplicate_student_id': duplicateStudentId,
        'expected_canonical_version': expectedCanonicalVersion,
        'expected_duplicate_version': expectedDuplicateVersion,
        'matching_signals': matchingSignals,
        'confidence_basis_points': confidenceBasisPoints,
        'reason': reason,
        'evidence_checksum': evidenceChecksum,
      };
}

class EnrollStudentInput {
  const EnrollStudentInput({
    required this.studentNumberSequenceId,
    required this.householdNumberSequenceId,
    required this.periodKey,
    required this.givenName,
    required this.dateOfBirth,
    required this.admittedOn,
    required this.householdName,
    required this.guardianGivenName,
    required this.guardianRelationship,
    required this.academicSectionId,
    this.middleName,
    this.familyName,
    this.gender,
    this.studentEmail,
    this.studentPhone,
    this.primaryLanguage,
    this.guardianFamilyName,
    this.guardianEmail,
    this.guardianPhone,
    this.guardianFinancialResponsibility = true,
    this.guardianCanPickUp = true,
    this.rollNumber,
  }) : assert(
          guardianEmail != null || guardianPhone != null,
          'A guardian email or phone is required.',
        );

  final String studentNumberSequenceId;
  final String householdNumberSequenceId;
  final String periodKey;
  final String givenName;
  final String dateOfBirth;
  final String admittedOn;
  final String householdName;
  final String guardianGivenName;
  final String guardianRelationship;
  final String academicSectionId;
  final String? middleName;
  final String? familyName;
  final String? gender;
  final String? studentEmail;
  final String? studentPhone;
  final String? primaryLanguage;
  final String? guardianFamilyName;
  final String? guardianEmail;
  final String? guardianPhone;
  final bool guardianFinancialResponsibility;
  final bool guardianCanPickUp;
  final String? rollNumber;

  JsonMap toJson() => {
        'student_number_sequence_id': studentNumberSequenceId,
        'household_number_sequence_id': householdNumberSequenceId,
        'period_key': periodKey,
        'given_name': givenName,
        'date_of_birth': dateOfBirth,
        'admitted_on': admittedOn,
        'household_name': householdName,
        'guardian_given_name': guardianGivenName,
        'guardian_relationship': guardianRelationship,
        'academic_section_id': academicSectionId,
        if (middleName != null) 'middle_name': middleName,
        if (familyName != null) 'family_name': familyName,
        if (gender != null) 'gender': gender,
        if (studentEmail != null) 'student_email': studentEmail,
        if (studentPhone != null) 'student_phone': studentPhone,
        if (primaryLanguage != null) 'primary_language': primaryLanguage,
        if (guardianFamilyName != null) 'guardian_family_name': guardianFamilyName,
        if (guardianEmail != null) 'guardian_email': guardianEmail,
        if (guardianPhone != null) 'guardian_phone': guardianPhone,
        'guardian_financial_responsibility': guardianFinancialResponsibility,
        'guardian_can_pick_up': guardianCanPickUp,
        if (rollNumber != null) 'roll_number': rollNumber,
      };
}

class PromoteStudentInput {
  const PromoteStudentInput({
    required this.expectedEnrollmentId,
    required this.expectedEnrollmentVersion,
    required this.targetAcademicSessionId,
    required this.targetAcademicSectionId,
    required this.effectiveOn,
    this.rollNumber,
    this.reason,
  });

  final String expectedEnrollmentId;
  final int expectedEnrollmentVersion;
  final String targetAcademicSessionId;
  final String targetAcademicSectionId;
  final String effectiveOn;
  final String? rollNumber;
  final String? reason;

  JsonMap toJson() => {
        'expected_enrollment_id': expectedEnrollmentId,
        'expected_enrollment_version': expectedEnrollmentVersion,
        'target_academic_session_id': targetAcademicSessionId,
        'target_academic_section_id': targetAcademicSectionId,
        'effective_on': effectiveOn,
        if (rollNumber != null) 'roll_number': rollNumber,
        if (reason != null) 'reason': reason,
      };
}

class TransferStudentInput {
  const TransferStudentInput({
    required this.expectedEnrollmentId,
    required this.expectedEnrollmentVersion,
    required this.targetCampusId,
    required this.targetAcademicSessionId,
    required this.targetAcademicSectionId,
    required this.effectiveOn,
    required this.reason,
    this.rollNumber,
  });

  final String expectedEnrollmentId;
  final int expectedEnrollmentVersion;
  final String targetCampusId;
  final String targetAcademicSessionId;
  final String targetAcademicSectionId;
  final String effectiveOn;
  final String reason;
  final String? rollNumber;

  JsonMap toJson() => {
        'expected_enrollment_id': expectedEnrollmentId,
        'expected_enrollment_version': expectedEnrollmentVersion,
        'target_campus_id': targetCampusId,
        'target_academic_session_id': targetAcademicSessionId,
        'target_academic_section_id': targetAcademicSectionId,
        'effective_on': effectiveOn,
        'reason': reason,
        if (rollNumber != null) 'roll_number': rollNumber,
      };
}

class CloseStudentLifecycleInput {
  const CloseStudentLifecycleInput({
    required this.expectedEnrollmentId,
    required this.expectedEnrollmentVersion,
    required this.effectiveOn,
    required this.reason,
  });

  final String expectedEnrollmentId;
  final int expectedEnrollmentVersion;
  final String effectiveOn;
  final String reason;

  JsonMap toJson() => {
        'expected_enrollment_id': expectedEnrollmentId,
        'expected_enrollment_version': expectedEnrollmentVersion,
        'effective_on': effectiveOn,
        'reason': reason,
      };
}

class SisApi {
  const SisApi({
    required this.transport,
    required this.context,
  });

  final SisTransport transport;
  final SisRequestContext context;

  Future<JsonMap> enrollStudent(
    EnrollStudentInput input, {
    required String idempotencyKey,
  }) {
    if (context.academicSessionId == null) {
      throw StateError('Academic session context is required for enrollment.');
    }
    return _post(
      '/api/v1/sis/students',
      input.toJson(),
      idempotencyKey: idempotencyKey,
    );
  }

  Future<JsonMap> listStudents({
    String? query,
    String? status,
    int perPage = 25,
  }) {
    final parameters = <String, String>{
      if (query != null && query.isNotEmpty) 'q': query,
      if (status != null && status.isNotEmpty) 'status': status,
      'per_page': '$perPage',
    };
    final suffix = Uri(queryParameters: parameters).query;
    return transport.get(
      '/api/v1/sis/students?$suffix',
      headers: _headers(),
    );
  }

  Future<JsonMap> getStudent(String studentId) => transport.get(
        '/api/v1/sis/students/$studentId',
        headers: _headers(),
      );

  Future<JsonMap> getAcademicStructure() => transport.get(
        '/api/v1/academics/structure',
        headers: _headers(),
      );

  Future<JsonMap> getPortalView() => transport.get(
        '/api/v1/sis/portal',
        headers: _headers(),
      );

  Future<JsonMap> getGuardianStudentRecords(String studentId, {int page = 1}) =>
      transport.get(
        '/api/v1/sis/portal/students/${Uri.encodeComponent(studentId)}/records?page=$page',
        headers: _headers(),
      );

  Future<JsonMap> linkSisPortalIdentity({
    required String userId,
    required String roleType,
    String? studentId,
    String? guardianId,
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/portal-identities',
        {
          'user_id': userId,
          'role_type': roleType,
          if (studentId != null) 'student_id': studentId,
          if (guardianId != null) 'guardian_id': guardianId,
        },
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> listHouseholds({String? query, int perPage = 25}) {
    final parameters = <String, String>{
      if (query != null && query.isNotEmpty) 'q': query,
      'per_page': '$perPage',
    };
    return transport.get(
      '/api/v1/sis/households?${Uri(queryParameters: parameters).query}',
      headers: _headers(),
    );
  }

  Future<JsonMap> listHouseholdTransfers({String status = 'pending'}) =>
      transport.get(
        '/api/v1/sis/household-transfers?status=$status',
        headers: _headers(),
      );

  Future<JsonMap> requestHouseholdTransfer(
    String studentId,
    StudentHouseholdTransferInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/household-transfers',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> decideHouseholdTransfer(
    String transferId, {
    required String decision,
    String? decisionReason,
  }) =>
      _post(
        '/api/v1/sis/household-transfers/$transferId/decision',
        {
          'decision': decision,
          if (decisionReason != null) 'decision_reason': decisionReason,
        },
      );

  Future<JsonMap> listDuplicateCases({String status = 'pending'}) =>
      transport.get(
        '/api/v1/sis/duplicate-cases?status=$status',
        headers: _headers(),
      );

  Future<JsonMap> requestDuplicateReview(
    StudentDuplicateReviewInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/duplicate-cases',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> decideDuplicateReview(
    String caseId, {
    required String decision,
    String? decisionReason,
  }) =>
      _post(
        '/api/v1/sis/duplicate-cases/$caseId/decision',
        {
          'decision': decision,
          if (decisionReason != null) 'decision_reason': decisionReason,
        },
      );

  Future<JsonMap> requestProfileCorrection(
    String studentId,
    StudentProfileCorrectionInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/profile-corrections',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> decideProfileCorrection(
    String correctionId, {
    required String decision,
    String? decisionReason,
  }) =>
      _post(
        '/api/v1/sis/profile-corrections/$correctionId/decision',
        {
          'decision': decision,
          if (decisionReason != null) 'decision_reason': decisionReason,
        },
      );

  Future<JsonMap> promoteStudent(
    String studentId,
    PromoteStudentInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/promotions',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> transferStudent(
    String studentId,
    TransferStudentInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/transfers',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> withdrawStudent(
    String studentId,
    CloseStudentLifecycleInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/withdrawals',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> graduateStudent(
    String studentId,
    CloseStudentLifecycleInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/graduations',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> readmitStudent(
    String studentId,
    TransferStudentInput input, {
    required String idempotencyKey,
  }) =>
      _post(
        '/api/v1/sis/students/$studentId/readmissions',
        input.toJson(),
        idempotencyKey: idempotencyKey,
      );

  Future<JsonMap> recordMigrationRehearsal(JsonMap body) =>
      _post('/api/v1/sis/migration-rehearsals', body);

  Future<JsonMap> _post(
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

    return transport.post(path, body: body, headers: _headers(idempotencyKey));
  }

  Map<String, String> _headers([String? idempotencyKey]) => <String, String>{
      'Accept': 'application/vnd.api+json',
      'Content-Type': 'application/json',
      'Authorization': 'Bearer ${context.accessToken}',
      'X-Tenant-ID': context.tenantId,
      'X-Institution-ID': context.institutionId,
      'X-Campus-ID': context.campusId,
      if (context.academicSessionId != null)
        'X-Academic-Session-ID': context.academicSessionId!,
      if (idempotencyKey != null) 'Idempotency-Key': idempotencyKey,
    };
}
