import 'dart:math';

import 'package:flutter/material.dart';

import '../../api/generated/rewards_api.dart';
import '../../api/generated/sis_api.dart';

/// Online-only recognition. The server independently checks every assignment.
class TeacherRewardsScreen extends StatefulWidget {
  const TeacherRewardsScreen({super.key, required this.api});
  final RewardsApi api;

  @override
  State<TeacherRewardsScreen> createState() => _TeacherRewardsScreenState();
}

class _TeacherRewardsScreenState extends State<TeacherRewardsScreen> {
  final reason = TextEditingController();
  final points = TextEditingController(text: '10');
  List<JsonMap> students = [];
  List<JsonMap> badges = [];
  int page = 1;
  int lastPage = 1;
  int badgePage = 1;
  int badgeLastPage = 1;
  String? student;
  String? badge;
  bool badgeMode = false;
  bool loading = true;
  bool saving = false;
  String? error;
  String? notice;
  String? requestKey;

  @override
  void initState() {
    super.initState();
    load();
  }

  @override
  void dispose() {
    reason.dispose();
    points.dispose();
    super.dispose();
  }

  List<JsonMap> rows(JsonMap document) =>
      (document['data'] as List<Object?>).cast<JsonMap>();

  JsonMap attrs(JsonMap row) => row['attributes'] as JsonMap;

  Future<void> load() async {
    setState(() {
      loading = true;
      error = null;
      student = null;
      badge = null;
      students = [];
      badges = [];
    });
    try {
      final result = await widget.api.students(page: page);
      final badgeResult = badgeMode
          ? await widget.api.badgeDefinitions(page: badgePage, perPage: 100)
          : null;
      if (!mounted) return;
      setState(() {
        students = rows(result);
        lastPage = (result['meta'] as JsonMap)['last_page'] as int;
        if (badgeResult != null) {
          badges = rows(badgeResult);
          badgeLastPage = (badgeResult['meta'] as JsonMap)['last_page'] as int;
        }
        loading = false;
      });
    } on Object {
      if (!mounted) return;
      setState(() {
        error = 'Unable to load authorized rewards. Check access and retry.';
        loading = false;
      });
    }
  }

  String newKey() {
    final random = Random.secure();
    return List.generate(32, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  }

  bool get valid {
    final count = int.tryParse(points.text);
    return !loading && !saving && error == null && student != null &&
        reason.text.trim().isNotEmpty &&
        (badgeMode ? badge != null : count != null && count >= 1 && count <= 1000000);
  }

  void changed() => setState(() {
    requestKey = null;
    notice = null;
  });

  Future<void> save() async {
    if (!valid) return;
    setState(() {
      saving = true;
      notice = null;
    });
    try {
      if (badgeMode) {
        await widget.api.awardBadge(AwardRewardBadgeInput(
          studentId: student!, badgeDefinitionId: badge!, reason: reason.text.trim(),
        ));
      } else {
        requestKey ??= newKey();
        await widget.api.awardPoints(AwardRewardPointsInput(
          studentId: student!, points: int.parse(points.text), reason: reason.text.trim(),
        ), idempotencyKey: requestKey!);
      }
      if (!mounted) return;
      setState(() {
        requestKey = null;
        reason.clear();
        student = null;
        badge = null;
        notice = 'Reward saved.';
      });
    } on Object {
      if (!mounted) return;
      setState(() => notice = 'Reward not confirmed. Check access or retry the same request.');
    } finally {
      if (mounted) setState(() => saving = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Rewards')),
    body: ListView(padding: const EdgeInsets.all(16), children: [
      const Text('Recognize students in your assigned classes. Online access is required.'),
      const SizedBox(height: 16),
      SegmentedButton<bool>(
        segments: const [
          ButtonSegment(value: false, label: Text('Points')),
          ButtonSegment(value: true, label: Text('Badge')),
        ],
        selected: {badgeMode},
        onSelectionChanged: saving || loading ? null : (value) {
          setState(() { badgeMode = value.single; requestKey = null; notice = null; });
          load();
        },
      ),
      if (loading) const Center(child: CircularProgressIndicator()),
      if (error != null) ...[
        Text(error!),
        TextButton(onPressed: load, child: const Text('Retry')),
      ],
      if (!loading && error == null) ...[
        if (students.isEmpty) const Text('No eligible students.'),
        DropdownButtonFormField<String>(
          key: ValueKey('student-$page-$student'),
          value: student,
          isExpanded: true,
          decoration: const InputDecoration(labelText: 'Student'),
          items: students.map((row) => DropdownMenuItem(
            value: row['id'] as String,
            child: Text("${attrs(row)['student_number']} · ${attrs(row)['given_name']} ${attrs(row)['family_name'] ?? ''}", overflow: TextOverflow.ellipsis),
          )).toList(),
          onChanged: saving ? null : (value) { student = value; changed(); },
        ),
        Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
          TextButton(onPressed: saving || page <= 1 ? null : () { page--; changed(); load(); }, child: const Text('Previous')),
          Text('Page $page of $lastPage'),
          TextButton(onPressed: saving || page >= lastPage ? null : () { page++; changed(); load(); }, child: const Text('Next')),
        ]),
        if (badgeMode) ...[
          DropdownButtonFormField<String>(
            key: ValueKey('badge-$badgePage-$badge'),
            value: badge,
            isExpanded: true,
            decoration: const InputDecoration(labelText: 'Badge'),
            items: badges.map((row) => DropdownMenuItem(value: row['id'] as String, child: Text(attrs(row)['name'] as String))).toList(),
            onChanged: saving ? null : (value) { badge = value; changed(); },
          ),
          Row(mainAxisAlignment: MainAxisAlignment.spaceBetween, children: [
            TextButton(onPressed: saving || badgePage <= 1 ? null : () { badgePage--; changed(); load(); }, child: const Text('Previous badges')),
            Text('$badgePage / $badgeLastPage'),
            TextButton(onPressed: saving || badgePage >= badgeLastPage ? null : () { badgePage++; changed(); load(); }, child: const Text('Next badges')),
          ]),
        ] else TextField(controller: points, enabled: !saving, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Points'), onChanged: (_) => changed()),
        TextField(controller: reason, enabled: !saving, maxLength: 250, decoration: const InputDecoration(labelText: 'Reason'), onChanged: (_) => changed()),
        FilledButton(onPressed: valid ? save : null, child: Text(saving ? 'Saving…' : 'Save reward')),
      ],
      if (notice != null) Semantics(liveRegion: true, child: Text(notice!)),
    ]),
  );
}
