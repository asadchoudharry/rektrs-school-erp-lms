// Generated contract snapshot from packages/api-contracts/openapi.yaml.
// Authentication and offline mutation delivery are injected by the Flutter app.

typedef JsonMap = Map<String, Object?>;

class OperationsApiContext {
  const OperationsApiContext({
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

abstract interface class OperationsApiTransport {
  Future<JsonMap> request(
    String method,
    String path, {
    required JsonMap body,
    required Map<String, String> headers,
  });
}

class OperationsApi {
  const OperationsApi({required this.transport, required this.context});

  final OperationsApiTransport transport;
  final OperationsApiContext context;

  Future<JsonMap> getOverview() =>
      _request('GET', '/api/v1/operations/overview', const {});

  Future<JsonMap> getPeople() =>
      _request('GET', '/api/v1/operations/people', const {});

  Future<JsonMap> getLibrary() =>
      _request('GET', '/api/v1/operations/library', const {});

  Future<JsonMap> getTransport() =>
      _request('GET', '/api/v1/operations/transport', const {});

  Future<JsonMap> getHostel() =>
      _request('GET', '/api/v1/operations/hostel', const {});

  Future<JsonMap> getInventory() =>
      _request('GET', '/api/v1/operations/inventory', const {});

  Future<JsonMap> getFrontOffice() =>
      _request('GET', '/api/v1/operations/front-office', const {});

  Future<JsonMap> registerEmployee(JsonMap body) =>
      _request('POST', '/api/v1/operations/employees', body);

  Future<JsonMap> transitionEmployee(String employeeId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/employees/$employeeId/transitions',
        body,
      );

  Future<JsonMap> preparePayrollRun(String periodId, JsonMap body) {
    final entries = body['entries'];
    if (entries is! List || entries.isEmpty) {
      throw ArgumentError('Payroll requires at least one employee entry.');
    }
    return _request(
      'POST',
      '/api/v1/operations/payroll-periods/$periodId/runs',
      body,
    );
  }

  Future<JsonMap> decidePayrollRun(String runId, String decision) =>
      _request(
        'POST',
        '/api/v1/operations/payroll-runs/$runId/decision',
        {'decision': decision},
      );

  Future<JsonMap> issueLibraryLoan(String itemId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/library-items/$itemId/loans',
        body,
      );

  Future<JsonMap> returnLibraryLoan(String loanId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/library-loans/$loanId/return',
        body,
      );

  Future<JsonMap> recordTransportEvent(String assignmentId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/transport-assignments/$assignmentId/events',
        body,
      );

  Future<JsonMap> allocateHostelBed(String roomId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/hostel-rooms/$roomId/allocations',
        body,
      );

  Future<JsonMap> recordInventoryMovement(String itemId, JsonMap body) {
    final quantity = body['quantity'];
    if (quantity is! int || quantity < 1) {
      throw ArgumentError('Inventory quantity must be a positive integer.');
    }
    return _request(
      'POST',
      '/api/v1/operations/inventory-items/$itemId/movements',
      body,
    );
  }

  Future<JsonMap> registerFrontOfficeVisit(JsonMap body) {
    final areas = body['allowed_areas'];
    if (areas is! List || areas.isEmpty) {
      throw ArgumentError('A visitor requires at least one allowed area.');
    }
    return _request('POST', '/api/v1/operations/front-office/visits', body);
  }

  Future<JsonMap> transitionFrontOfficeVisit(
    String visitId,
    String toStatus,
    String evidenceChecksum,
  ) =>
      _request(
        'POST',
        '/api/v1/operations/front-office/visits/$visitId/transitions',
        {'to_status': toStatus, 'evidence_checksum': evidenceChecksum},
      );

  Future<JsonMap> createRecruitmentApplication(JsonMap body) =>
      _request('POST', '/api/v1/operations/recruitment-applications', body);

  Future<JsonMap> decideEmployeeLeave(String leaveId, String decision) =>
      _request(
        'POST',
        '/api/v1/operations/leave-requests/$leaveId/decision',
        {'decision': decision},
      );

  Future<JsonMap> queuePayrollBankExport(String runId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/payroll-runs/$runId/bank-exports',
        body,
      );

  Future<JsonMap> reserveLibraryItem(String itemId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/library-items/$itemId/reservations',
        body,
      );

  Future<JsonMap> postLibraryFineEntry(String loanId, JsonMap body) {
    final amount = body['amount_minor'];
    if (amount is! int || amount == 0) {
      throw ArgumentError('Library fine entries require a non-zero integer.');
    }
    return _request(
      'POST',
      '/api/v1/operations/library-loans/$loanId/fine-entries',
      body,
    );
  }

  Future<JsonMap> recordTransportLocation(String vehicleId, JsonMap body) =>
      _request(
        'POST',
        '/api/v1/operations/transport-vehicles/$vehicleId/location-events',
        body,
      );

  Future<JsonMap> decideHostelLeave(String leaveId, String decision) =>
      _request(
        'POST',
        '/api/v1/operations/hostel-leave-requests/$leaveId/decision',
        {'decision': decision},
      );

  Future<JsonMap> createProcurementRequisition(JsonMap body) {
    final lines = body['lines'];
    if (lines is! List || lines.isEmpty) {
      throw ArgumentError('Procurement requires at least one line.');
    }
    return _request(
      'POST',
      '/api/v1/operations/procurement-requisitions',
      body,
    );
  }

  Future<JsonMap> decideProcurementRequisition(
    String requisitionId,
    String decision,
  ) =>
      _request(
        'POST',
        '/api/v1/operations/procurement-requisitions/$requisitionId/decision',
        {'decision': decision},
      );

  Future<JsonMap> registerServiceDeskTicket(JsonMap body) =>
      _request('POST', '/api/v1/operations/service-desk/tickets', body);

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
