// Generated contract snapshot from packages/api-contracts/openapi.yaml.
import 'sis_api.dart';

class RewardsApiContext {
  const RewardsApiContext({required this.accessToken, required this.tenantId, required this.institutionId, required this.campusId, required this.academicSessionId});
  final String accessToken, tenantId, institutionId, campusId, academicSessionId;
}

class RewardStudentsPage {
  const RewardStudentsPage({required this.data, required this.currentPage, required this.lastPage, required this.total});
  final List<RewardStudent> data;
  final int currentPage, lastPage, total;
}

class RewardStudent {
  const RewardStudent({required this.id, required this.displayName});
  final String id;
  final String displayName;

  factory RewardStudent.fromJson(JsonMap json) {
    final attributes = json['attributes'];
    if (json['id'] is! String || attributes is! Map || attributes['display_name'] is! String) {
      throw const FormatException('Invalid eligible reward student document.');
    }
    return RewardStudent(id: json['id'] as String, displayName: attributes['display_name'] as String);
  }
}

class AwardRewardPointsInput {
  const AwardRewardPointsInput({required this.studentId, required this.points, required this.reason});
  final String studentId, reason;
  final int points;
  JsonMap toJson() => {'student_id': studentId, 'points': points, 'reason': reason};
}

class AwardRewardBadgeInput {
  const AwardRewardBadgeInput({required this.studentId, required this.badgeDefinitionId, required this.reason});
  final String studentId, badgeDefinitionId, reason;
  JsonMap toJson() => {'student_id': studentId, 'badge_definition_id': badgeDefinitionId, 'reason': reason};
}

class CreateRewardBadgeInput {
  const CreateRewardBadgeInput({required this.name, required this.icon, required this.criteria});
  final String name, icon, criteria;
  JsonMap toJson() => {'name': name, 'icon': icon, 'criteria': criteria};
}

class RewardsApi {
  const RewardsApi({required this.context, required this.transport});
  final RewardsApiContext context;
  final SisTransport transport;

  Future<JsonMap> students({int page = 1, int perPage = 100}) {
    _validatePage(page, perPage);
    final query = Uri(queryParameters: {'page': '$page', 'per_page': '$perPage'}).query;
    return transport.get('/api/v1/rewards/students?$query', headers: _headers());
  }

  Future<RewardStudentsPage> eligibleStudents({int page = 1, int perPage = 100}) async {
    final document = await students(page: page, perPage: perPage);
    final rows = document['data'];
    if (rows is! List) throw const FormatException('Invalid eligible reward students response.');
    final meta = document['meta'];
    if (meta is! Map || meta['current_page'] is! int || meta['last_page'] is! int || meta['total'] is! int) {
      throw const FormatException('Invalid eligible reward students pagination.');
    }
    final parsedStudents = rows.map((row) {
      if (row is! Map) throw const FormatException('Invalid eligible reward student row.');
      return RewardStudent.fromJson(Map<String, dynamic>.from(row));
    }).toList(growable: false);
    return RewardStudentsPage(data: parsedStudents, currentPage: meta['current_page'] as int, lastPage: meta['last_page'] as int, total: meta['total'] as int);
  }

  Future<JsonMap> pointEntries({int page = 1, int perPage = 25, String? studentId}) {
    _validatePage(page, perPage);
    final query = <String, String>{'page': '$page', 'per_page': '$perPage', if (studentId != null && studentId.isNotEmpty) 'student_id': studentId};
    return transport.get('/api/v1/rewards/point-entries?${Uri(queryParameters: query).query}', headers: _headers());
  }

  Future<JsonMap> pointEntry(String id) {
    _requireId(id);
    return transport.get('/api/v1/rewards/point-entries/$id', headers: _headers());
  }

  Future<JsonMap> badgeDefinitions({int page = 1, int perPage = 25, String? icon, String? query}) {
    _validatePage(page, perPage);
    if (icon != null && !const {'medal', 'trophy', 'star'}.contains(icon)) throw ArgumentError.value(icon, 'icon');
    final filters = <String, String>{'page': '$page', 'per_page': '$perPage', if (icon != null) 'icon': icon, if (query != null && query.isNotEmpty) 'q': query};
    return transport.get('/api/v1/rewards/badge-definitions?${Uri(queryParameters: filters).query}', headers: _headers());
  }

  Future<JsonMap> badgeDefinition(String id) {
    _requireId(id);
    return transport.get('/api/v1/rewards/badge-definitions/$id', headers: _headers());
  }

  Future<JsonMap> leaderboard() => transport.get('/api/v1/rewards/leaderboard', headers: _headers());

  Future<JsonMap> badgeAwards({int page = 1, int perPage = 25}) {
    _validatePage(page, perPage);
    final query = Uri(queryParameters: {'page': '$page', 'per_page': '$perPage'}).query;
    return transport.get('/api/v1/rewards/badge-awards?$query', headers: _headers());
  }

  Future<JsonMap> createBadge(CreateRewardBadgeInput input) {
    if (input.name.trim().isEmpty || input.criteria.trim().isEmpty || !const {'medal', 'trophy', 'star'}.contains(input.icon)) throw ArgumentError('Invalid badge definition.');
    return transport.post('/api/v1/rewards/badge-definitions', body: input.toJson(), headers: _headers());
  }

  Future<JsonMap> awardPoints(AwardRewardPointsInput input, {required String idempotencyKey}) {
    if (input.points < 1 || input.points > 1000000 || input.reason.trim().isEmpty || idempotencyKey.length < 16 || idempotencyKey.length > 180) throw ArgumentError('Invalid points award or idempotency key.');
    return transport.post('/api/v1/rewards/point-entries', body: input.toJson(), headers: _headers(idempotencyKey: idempotencyKey));
  }

  Future<JsonMap> awardBadge(AwardRewardBadgeInput input) {
    if (input.reason.trim().isEmpty) throw ArgumentError.value(input.reason, 'reason');
    return transport.post('/api/v1/rewards/badge-awards', body: input.toJson(), headers: _headers());
  }

  Map<String, String> _headers({String? idempotencyKey}) => {
    'Accept': 'application/vnd.api+json', 'Content-Type': 'application/json',
    'Authorization': 'Bearer ${context.accessToken}', 'X-Tenant-ID': context.tenantId,
    'X-Institution-ID': context.institutionId, 'X-Campus-ID': context.campusId,
    'X-Academic-Session-ID': context.academicSessionId,
    if (idempotencyKey != null) 'Idempotency-Key': idempotencyKey,
  };

  static void _validatePage(int page, int perPage) {
    if (page < 1 || page > 100000 || perPage < 1 || perPage > 100) throw ArgumentError('Invalid page bounds.');
  }

  static void _requireId(String id) {
    if (id.isEmpty || id.contains('/')) throw ArgumentError.value(id, 'id');
  }
}
