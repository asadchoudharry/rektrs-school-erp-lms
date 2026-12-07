import 'package:flutter_test/flutter_test.dart';
import 'package:school_erp_mobile/api/generated/rewards_api.dart';
import 'package:school_erp_mobile/api/generated/sis_api.dart';

void main() {
  const context = RewardsApiContext(accessToken: 'token', tenantId: 'tenant-1', institutionId: 'institution-1', campusId: 'campus-1', academicSessionId: 'session-1');

  test('read methods carry authenticated school context and filters', () async {
    final transport = _FakeRewardsTransport();
    final api = RewardsApi(context: context, transport: transport);
    await api.pointEntries(page: 2, perPage: 30, studentId: 'student 1');
    await api.badgeDefinitions(icon: 'star', query: 'first badge');
    await api.leaderboard();
    await api.badgeAwards(page: 3);
    expect(transport.gets, hasLength(4));
    expect(transport.gets[0].$1, contains('student_id=student+1'));
    expect(transport.gets[1].$1, contains('q=first+badge'));
    expect(transport.gets[2].$1, '/api/v1/rewards/leaderboard');
    for (final call in transport.gets) {
      expect(call.$2['Authorization'], 'Bearer token');
      expect(call.$2['X-Tenant-ID'], 'tenant-1');
      expect(call.$2['X-Institution-ID'], 'institution-1');
      expect(call.$2['X-Campus-ID'], 'campus-1');
      expect(call.$2['X-Academic-Session-ID'], 'session-1');
    }
  });

  test('student selector uses reward scope, pagination and authenticated context', () async {
    final transport = _FakeRewardsTransport();
    final api = RewardsApi(context: context, transport: transport);
    await api.students(page: 2, perPage: 50);
    final call = transport.gets.single;
    final uri = Uri.parse(call.$1);
    expect(uri.path, '/api/v1/rewards/students');
    expect(uri.queryParameters, {'page': '2', 'per_page': '50'});
    expect(call.$2['Authorization'], 'Bearer token');
    expect(call.$2['X-Tenant-ID'], 'tenant-1');
    expect(call.$2['X-Institution-ID'], 'institution-1');
    expect(call.$2['X-Campus-ID'], 'campus-1');
    expect(call.$2['X-Academic-Session-ID'], 'session-1');
    expect(() => api.students(page: 0), throwsArgumentError);
    expect(() => api.students(perPage: 101), throwsArgumentError);
    expect(transport.gets, hasLength(1));
  });

  test('write methods serialize award and badge contracts', () async {
    final transport = _FakeRewardsTransport();
    final api = RewardsApi(context: context, transport: transport);
    await api.awardPoints(const AwardRewardPointsInput(studentId: 'student-1', points: 10, reason: 'Merit'), idempotencyKey: 'rewards-request-key-0001');
    await api.awardBadge(const AwardRewardBadgeInput(studentId: 'student-1', badgeDefinitionId: 'badge-1', reason: 'Merit'));
    await api.createBadge(const CreateRewardBadgeInput(name: 'Star', icon: 'star', criteria: 'Manual recognition'));
    expect(transport.posts, hasLength(3));
    expect(transport.posts[0].$1, '/api/v1/rewards/point-entries');
    expect(transport.posts[0].$3['Idempotency-Key'], 'rewards-request-key-0001');
    expect(transport.posts[1].$1, '/api/v1/rewards/badge-awards');
    expect(transport.posts[2].$2['icon'], 'star');
  });

  test('invalid filters and writes fail before transport', () {
    final transport = _FakeRewardsTransport();
    final api = RewardsApi(context: context, transport: transport);
    expect(() => api.pointEntries(page: 0), throwsArgumentError);
    expect(() => api.badgeDefinitions(icon: 'diamond'), throwsArgumentError);
    expect(() => api.awardPoints(const AwardRewardPointsInput(studentId: 's', points: 0, reason: 'Merit'), idempotencyKey: 'short'), throwsArgumentError);
    expect(() => api.createBadge(const CreateRewardBadgeInput(name: ' ', icon: 'medal', criteria: 'Manual')), throwsArgumentError);
    expect(transport.gets, isEmpty);
    expect(transport.posts, isEmpty);
  });
}

final class _FakeRewardsTransport implements SisTransport {
  final gets = <(String, Map<String, String>)>[];
  final posts = <(String, JsonMap, Map<String, String>)>[];

  @override
  Future<JsonMap> get(String path, {required Map<String, String> headers}) async {
    gets.add((path, headers));
    return <String, Object?>{'data': <Object?>[]};
  }

  @override
  Future<JsonMap> post(String path, {required JsonMap body, required Map<String, String> headers}) async {
    posts.add((path, body, headers));
    return <String, Object?>{'data': <String, Object?>{}};
  }
}
