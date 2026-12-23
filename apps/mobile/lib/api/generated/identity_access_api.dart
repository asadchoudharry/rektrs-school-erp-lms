import 'dart:convert';
import 'dart:io';

final class IdentityApiContext {
  const IdentityApiContext({
    required this.accessToken,
    required this.tenantId,
    this.supportSessionToken,
  });

  final String accessToken;
  final String tenantId;
  final String? supportSessionToken;
}

final class IdentityAccessApi {
  const IdentityAccessApi({
    required this.baseUri,
    required this.context,
    required this.client,
  });

  final Uri baseUri;
  final IdentityApiContext context;
  final HttpClient client;

  Future<Map<String, Object?>> createInvitation(Map<String, Object?> input) =>
      _request('POST', '/api/v1/identity/invitations', input);

  Future<Map<String, Object?>> acceptInvitation(String invitationId, String token) =>
      _request('POST', '/api/v1/identity/invitations/$invitationId/accept', {
        'invitation_token': token,
      });

  Future<Map<String, Object?>> beginMfa(String method) =>
      _request('POST', '/api/v1/identity/mfa/enrollments', {'method': method});

  Future<Map<String, Object?>> verifyMfa(String enrollmentId, String response) =>
      _request('POST', '/api/v1/identity/mfa/enrollments/$enrollmentId/verify', {
        'challenge_response': response,
      });

  Future<Map<String, Object?>> recoverMfa(
    String enrollmentId,
    String recoveryKey,
    String recoveryCode,
  ) => _request('POST', '/api/v1/identity/mfa/enrollments/$enrollmentId/recover', {
    'recovery_key': recoveryKey,
    'recovery_code': recoveryCode,
  });

  Future<Map<String, Object?>> upsertRole(Map<String, Object?> input) =>
      _request('PUT', '/api/v1/identity/roles', input);

  Future<Map<String, Object?>> assignRole(
    String membershipId,
    Map<String, Object?> input,
  ) => _request(
    'POST',
    '/api/v1/identity/memberships/$membershipId/role-assignments',
    input,
  );

  Future<Map<String, Object?>> registerDomain(Map<String, Object?> input) =>
      _request('POST', '/api/v1/identity/domains', input);

  Future<Map<String, Object?>> verifyDomain(String domainId, String token) =>
      _request('POST', '/api/v1/identity/domains/$domainId/verification', {
        'verification_token': token,
      });

  Future<Map<String, Object?>> requestSupportSession(Map<String, Object?> input) =>
      _request('POST', '/api/v1/identity/support-sessions', input);

  Future<Map<String, Object?>> approveSupportSession(
    String sessionId,
    String evidenceChecksum,
  ) => _request('POST', '/api/v1/identity/support-sessions/$sessionId/approval', {
    'approval_evidence_checksum': evidenceChecksum,
  });

  Future<Map<String, Object?>> revokeSupportSession(String sessionId) =>
      _request('POST', '/api/v1/identity/support-sessions/$sessionId/revocation', const {});

  Future<Map<String, Object?>> _request(
    String method,
    String path,
    Map<String, Object?> body,
  ) async {
    final request = await client.openUrl(method, baseUri.resolve(path));
    request.headers
      ..set(HttpHeaders.authorizationHeader, 'Bearer ${context.accessToken}')
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set('X-Tenant-ID', context.tenantId);
    if (context.supportSessionToken case final supportSessionToken?) {
      request.headers.set('X-Support-Session', supportSessionToken);
    }
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException('Identity access request failed with ${response.statusCode}');
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}


/// Public invitation claim transport. No existing access token is required.
final class StaffInvitationRegistrationApi {
  const StaffInvitationRegistrationApi({
    required this.baseUri,
    required this.client,
  });

  final Uri baseUri;
  final HttpClient client;

  Future<Map<String, Object?>> requestEmailProof({
    required String tenantId,
    required String invitationId,
    required String invitationToken,
    required String email,
  }) => _request('/api/v1/auth/staff-invitations/proof', {
    'tenant_id': tenantId,
    'invitation_id': invitationId,
    'invitation_token': invitationToken,
    'email': email,
  });

  Future<Map<String, Object?>> register({
    required String tenantId,
    required String invitationId,
    required String invitationToken,
    required String email,
    required String name,
    required String password,
    required String emailProof,
  }) => _request('/api/v1/auth/staff-invitations/register', {
    'tenant_id': tenantId,
    'invitation_id': invitationId,
    'invitation_token': invitationToken,
    'email': email,
    'name': name,
    'password': password,
    'email_proof': emailProof,
  });

  Future<Map<String, Object?>> acceptExisting({
    required String tenantId,
    required String invitationId,
    required String invitationToken,
    required String email,
    required String password,
    required String emailProof,
  }) => _request('/api/v1/auth/staff-invitations/accept-existing', {
    'tenant_id': tenantId,
    'invitation_id': invitationId,
    'invitation_token': invitationToken,
    'email': email,
    'password': password,
    'email_proof': emailProof,
  });

  Future<Map<String, Object?>> _request(
    String path,
    Map<String, Object?> body,
  ) async {
    final request = await client.postUrl(baseUri.resolve(path));
    request.followRedirects = false;
    request.headers
      ..set(HttpHeaders.contentTypeHeader, 'application/json')
      ..set(HttpHeaders.acceptHeader, 'application/json');
    request.write(jsonEncode(body));
    final response = await request.close();
    final responseBody = await response.transform(utf8.decoder).join();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      throw HttpException(
        'Staff invitation registration failed with ${response.statusCode}',
      );
    }
    return (jsonDecode(responseBody) as Map).cast<String, Object?>();
  }
}
