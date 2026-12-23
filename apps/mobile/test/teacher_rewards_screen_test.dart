import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:school_erp_mobile/api/generated/rewards_api.dart';
import 'package:school_erp_mobile/api/generated/sis_api.dart';
import 'package:school_erp_mobile/features/rewards/teacher_rewards_screen.dart';

const context = RewardsApiContext(
  accessToken: 'synthetic-token',
  tenantId: 'tenant-a',
  institutionId: 'school-a',
  campusId: 'campus-a',
  academicSessionId: 'session-a',
);

class _Transport implements SisTransport {
  bool denied = false;
  bool empty = false;
  bool failWrite = false;
  final reads = <String>[];
  final writes = <(String, JsonMap, Map<String, String>)>[];

  void checkHeaders(Map<String, String> headers) {
    expect(headers['Authorization'], 'Bearer synthetic-token');
    expect(headers['X-Tenant-ID'], 'tenant-a');
    expect(headers['X-Institution-ID'], 'school-a');
    expect(headers['X-Campus-ID'], 'campus-a');
    expect(headers['X-Academic-Session-ID'], 'session-a');
  }

  @override
  Future<JsonMap> get(String path, {required Map<String, String> headers}) async {
    checkHeaders(headers);
    reads.add(path);
    if (denied) throw const HttpException('403');
    return {
      'data': <JsonMap>[
        if (!empty)
          if (path.startsWith('/api/v1/rewards/students?'))
            {'id': 'student-a', 'attributes': <String, Object?>{'display_name': 'Assigned Learner'}}
          else if (path.startsWith('/api/v1/rewards/badge-definitions?'))
            {'id': 'badge-a', 'attributes': <String, Object?>{'name': 'Merit Star'}},
      ],
      'meta': <String, Object?>{'current_page': 1, 'last_page': 1, 'total': empty ? 0 : 1},
    };
  }

  @override
  Future<JsonMap> post(String path, {required JsonMap body, required Map<String, String> headers}) async {
    checkHeaders(headers);
    writes.add((path, body, headers));
    if (failWrite) throw const HttpException('503');
    return {'data': <String, Object?>{'id': 'award-a'}};
  }
}

Future<void> openScreen(WidgetTester tester, _Transport transport) async {
  await tester.pumpWidget(MaterialApp(home: TeacherRewardsScreen(
    api: RewardsApi(context: context, transport: transport),
  )));
  await tester.pumpAndSettle();
}

Future<void> chooseStudent(WidgetTester tester) async {
  await tester.tap(find.byType(DropdownButtonFormField<String>).first);
  await tester.pumpAndSettle();
  await tester.tap(find.textContaining('Assigned Learner').last);
  await tester.pumpAndSettle();
}

Future<void> fillReason(WidgetTester tester) async {
  final field = find.byType(TextField).last;
  await tester.ensureVisible(field);
  await tester.enterText(field, 'Recognition');
  await tester.pumpAndSettle();
}

Future<void> submit(WidgetTester tester) async {
  final button = find.widgetWithText(FilledButton, 'Save reward');
  await tester.ensureVisible(button);
  await tester.tap(button);
  await tester.pumpAndSettle();
}

void main() {
  testWidgets('denial is not an empty success; retry then empty state', (tester) async {
    final transport = _Transport()..denied = true;
    await openScreen(tester, transport);
    expect(find.textContaining('Unable to load authorized rewards'), findsOneWidget);
    expect(find.text('Save reward'), findsNothing);
    transport.denied = false;
    transport.empty = true;
    await tester.tap(find.text('Retry'));
    await tester.pumpAndSettle();
    expect(find.text('No eligible students.'), findsOneWidget);
    expect(tester.widget<FilledButton>(find.widgetWithText(FilledButton, 'Save reward')).onPressed, isNull);
    expect(transport.writes, isEmpty);
  });

  testWidgets('points retry keeps the same idempotency key and scoped student', (tester) async {
    final transport = _Transport()..failWrite = true;
    await openScreen(tester, transport);
    await chooseStudent(tester);
    await fillReason(tester);
    await submit(tester);
    expect(find.textContaining('Reward not confirmed'), findsOneWidget);
    transport.failWrite = false;
    await submit(tester);
    expect(transport.writes, hasLength(2));
    expect(transport.writes.first.$1, '/api/v1/rewards/point-entries');
    expect(transport.writes.first.$2, {'student_id': 'student-a', 'points': 10, 'reason': 'Recognition'});
    expect(transport.writes.first.$3['Idempotency-Key'], hasLength(64));
    expect(transport.writes.last.$3['Idempotency-Key'], transport.writes.first.$3['Idempotency-Key']);
    expect(find.text('Reward saved.'), findsOneWidget);
  });

  testWidgets('badge award uses assigned student and selected definition', (tester) async {
    final transport = _Transport();
    await openScreen(tester, transport);
    await tester.tap(find.text('Badge'));
    await tester.pumpAndSettle();
    await chooseStudent(tester);
    await tester.tap(find.byType(DropdownButtonFormField<String>).last);
    await tester.pumpAndSettle();
    await tester.tap(find.text('Merit Star').last);
    await tester.pumpAndSettle();
    await fillReason(tester);
    await submit(tester);
    expect(transport.writes.single.$1, '/api/v1/rewards/badge-awards');
    expect(transport.writes.single.$2, {'student_id': 'student-a', 'badge_definition_id': 'badge-a', 'reason': 'Recognition'});
    expect(find.text('Reward saved.'), findsOneWidget);
  });
}
