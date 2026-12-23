import 'package:flutter/material.dart';

import '../../core/theme/mobile_theme.dart';
import '../../api/generated/rewards_api.dart';
import '../rewards/teacher_rewards_screen.dart';
import '../journeys/connected_mobile_workspace.dart';

enum MobileRole { student, guardian, teacher }

class MobileHomeShell extends StatefulWidget {
  const MobileHomeShell({super.key, this.gateway, this.rewardsApi});

  final MobileJourneyGateway? gateway;
  final RewardsApi? rewardsApi;

  @override
  State<MobileHomeShell> createState() => _MobileHomeShellState();
}

class _MobileHomeShellState extends State<MobileHomeShell> {
  MobileRole role = MobileRole.student;
  int destination = 0;
  bool offline = false;
  int queued = 0;
  ConnectedMobileSnapshot? connected;
  String? connectionError;
  bool loading = false;

  @override
  void initState() {
    super.initState();
    if (widget.gateway != null) _loadConnected();
  }

  Future<void> _loadConnected() async {
    setState(() {
      loading = true;
      connectionError = null;
    });
    try {
      final snapshot = await widget.gateway!.load();
      if (!mounted) return;
      setState(() {
        connected = snapshot;
        role = switch (snapshot.roleScope) {
          'guardian' => MobileRole.guardian,
          'teacher' => MobileRole.teacher,
          _ => MobileRole.student,
        };
        loading = false;
      });
    } on Object {
      if (!mounted) return;
      setState(() {
        connectionError = 'Authorized mobile data could not be loaded.';
        loading = false;
      });
    }
  }

  String get firstName => switch (role) {
        MobileRole.student => 'Ayesha',
        MobileRole.guardian => 'Muhammad',
        MobileRole.teacher => 'Ms. Sara',
      };

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: const Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Text('Islamia Model Public School', style: TextStyle(fontSize: 15, fontWeight: FontWeight.w800)),
            Text('Allahabad Campus · 2026–27', style: TextStyle(fontSize: 10)),
          ],
        ),
        actions: [
          IconButton(onPressed: () {}, icon: const Badge(label: Text('3'), child: Icon(Icons.notifications_outlined))),
          const Padding(
            padding: EdgeInsets.only(right: 14),
            child: CircleAvatar(child: Text('AF')),
          ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(18, 10, 18, 24),
          children: [
            if (widget.gateway == null)
              const _TruthBanner(
                connected: false,
                message: 'Rehearsal data · inject an authenticated MobileJourneyGateway for server records.',
              ),
            if (loading)
              const _TruthBanner(connected: false, message: 'Loading authorized mobile role data…'),
            if (connectionError != null)
              _TruthBanner(connected: false, message: connectionError!, onRetry: _loadConnected),
            if (connected != null)
              _TruthBanner(
                connected: true,
                message: '${connected!.roleScope} API connected · ${connected!.installations.length} owned installation(s)',
                onRetry: _loadConnected,
              ),
            if (offline || queued > 0)
              _SyncBanner(
                offline: offline,
                queued: queued,
                onSync: () => setState(() {
                  offline = false;
                  queued = 0;
                }),
              ),
            Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('Good morning, $firstName', style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.w900)),
                      const SizedBox(height: 4),
                      const Text('Wednesday, 29 July', style: TextStyle(fontSize: 12, color: Colors.grey)),
                    ],
                  ),
                ),
                PopupMenuButton<MobileRole>(
                  enabled: connected == null,
                  initialValue: role,
                  onSelected: (value) => setState(() => role = value),
                  itemBuilder: (_) => MobileRole.values
                      .map((value) => PopupMenuItem(value: value, child: Text(value.name)))
                      .toList(),
                  child: Chip(avatar: const Icon(Icons.switch_account_outlined, size: 16), label: Text(role.name)),
                ),
              ],
            ),
            if (connected?.roleScope == 'teacher' && widget.rewardsApi != null && !loading && connectionError == null)
              ListTile(
                leading: const Icon(Icons.emoji_events_outlined),
                title: const Text('Rewards'),
                subtitle: const Text('Recognize assigned students'),
                onTap: () => Navigator.of(context).push(MaterialPageRoute<void>(
                  builder: (_) => TeacherRewardsScreen(api: widget.rewardsApi!),
                )),
              ),
            const SizedBox(height: 18),
            _HeroCard(role: role, connected: connected),
            const SizedBox(height: 14),
            _MetricGrid(role: role, connected: connected),
            const SizedBox(height: 20),
            Text('Today', style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.w900)),
            const SizedBox(height: 10),
            ..._todayItems(role, connected).map((item) => Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: _TodayCard(
                    icon: item.$1,
                    title: item.$2,
                    detail: item.$3,
                    action: item.$4,
                    onTap: () => setState(() {
                      if (offline) queued++;
                    }),
                  ),
                )),
            const SizedBox(height: 8),
            if (connected == null) SwitchListTile.adaptive(
              contentPadding: const EdgeInsets.symmetric(horizontal: 12),
              value: offline,
              onChanged: (value) => setState(() => offline = value),
              title: const Text('Simulate offline mode', style: TextStyle(fontWeight: FontWeight.w800)),
              subtitle: const Text('Writes stay in the encrypted command outbox.'),
            ),
          ],
        ),
      ),
      bottomNavigationBar: NavigationBar(
        selectedIndex: destination,
        onDestinationSelected: (value) => setState(() => destination = value),
        destinations: const [
          NavigationDestination(icon: Icon(Icons.home_outlined), selectedIcon: Icon(Icons.home), label: 'Home'),
          NavigationDestination(icon: Icon(Icons.calendar_month_outlined), label: 'Schedule'),
          NavigationDestination(icon: Icon(Icons.school_outlined), label: 'Learning'),
          NavigationDestination(icon: Icon(Icons.chat_bubble_outline), label: 'Inbox'),
          NavigationDestination(icon: Icon(Icons.grid_view_outlined), label: 'More'),
        ],
      ),
    );
  }
}

class _TruthBanner extends StatelessWidget {
  const _TruthBanner({required this.connected, required this.message, this.onRetry});
  final bool connected;
  final String message;
  final VoidCallback? onRetry;

  @override
  Widget build(BuildContext context) => Container(
        margin: const EdgeInsets.only(bottom: 12),
        padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 10),
        decoration: BoxDecoration(
          color: connected ? const Color(0xFFE8F7F1) : const Color(0xFFFFF4E5),
          borderRadius: BorderRadius.circular(14),
        ),
        child: Row(children: [
          Icon(connected ? Icons.verified_user_outlined : Icons.info_outline, size: 18),
          const SizedBox(width: 8),
          Expanded(child: Text(message, style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w700))),
          if (onRetry != null) IconButton(onPressed: onRetry, icon: const Icon(Icons.refresh, size: 18)),
        ]),
      );
}

class _SyncBanner extends StatelessWidget {
  const _SyncBanner({required this.offline, required this.queued, required this.onSync});
  final bool offline;
  final int queued;
  final VoidCallback onSync;

  @override
  Widget build(BuildContext context) {
    return Container(
      margin: const EdgeInsets.only(bottom: 14),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: offline ? const Color(0xFFFFF1E7) : const Color(0xFFE8F7F1),
        borderRadius: BorderRadius.circular(14),
      ),
      child: Row(
        children: [
          Icon(offline ? Icons.cloud_off_outlined : Icons.sync, color: offline ? MobileTheme.amber : MobileTheme.mint),
          const SizedBox(width: 10),
          Expanded(child: Text(offline ? 'Offline · $queued changes queued' : '$queued changes ready to sync')),
          if (!offline) TextButton(onPressed: onSync, child: const Text('Sync now')),
        ],
      ),
    );
  }
}

class _HeroCard extends StatelessWidget {
  const _HeroCard({required this.role, required this.connected});
  final MobileRole role;
  final ConnectedMobileSnapshot? connected;

  @override
  Widget build(BuildContext context) {
    final content = connected != null
        ? ('Authorized mobile control', '${connected!.journeys.length} accepted journeys · server scope active', 'Open journeys')
        : switch (role) {
      MobileRole.student => ('Your day is ready', '5 classes · 2 tasks · 1 notice', 'Open timetable'),
      MobileRole.guardian => ('Ayesha is on track', '94% attendance · fees paid', 'View child'),
      MobileRole.teacher => ('Grade 7-B needs attendance', 'Period 2 starts in 18 minutes', 'Open class'),
    };
    return Container(
      padding: const EdgeInsets.all(20),
      decoration: BoxDecoration(
        gradient: const LinearGradient(colors: [Color(0xFF7655F6), Color(0xFF4E76E8)]),
        borderRadius: BorderRadius.circular(24),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(content.$1, style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.w900)),
                const SizedBox(height: 6),
                Text(content.$2, style: const TextStyle(color: Color(0xFFE7E2FF), fontSize: 12)),
                const SizedBox(height: 16),
                FilledButton.tonal(onPressed: () {}, child: Text(content.$3)),
              ],
            ),
          ),
          const Icon(Icons.auto_awesome, color: Colors.white, size: 44),
        ],
      ),
    );
  }
}

class _MetricGrid extends StatelessWidget {
  const _MetricGrid({required this.role, required this.connected});
  final MobileRole role;
  final ConnectedMobileSnapshot? connected;

  @override
  Widget build(BuildContext context) {
    final overview = connected?.overviewAttributes;
    final installations = overview?['installations'] as Map<String, Object?>?;
    final sync = overview?['sync'] as Map<String, Object?>?;
    final delivery = overview?['delivery'] as Map<String, Object?>?;
    final journeys = overview?['journeys'] as Map<String, Object?>?;
    final metrics = connected != null
        ? [
            ('${installations?['active'] ?? 0}', 'Active devices'),
            ('${sync?['queued_commands'] ?? 0}', 'Queued changes'),
            ('${delivery?['active_push_subscriptions'] ?? 0}', 'Push subscriptions'),
            ('${journeys?['accepted'] ?? 0}', 'Accepted journeys'),
          ]
        : switch (role) {
      MobileRole.student => [('94%', 'Attendance'), ('3', 'Open tasks'), ('88%', 'Learning'), ('0', 'Fee due')],
      MobileRole.guardian => [('2', 'Children'), ('94%', 'Attendance'), ('Paid', 'Fees'), ('4', 'Notices')],
      MobileRole.teacher => [('5', 'Classes'), ('1', 'Attendance'), ('12', 'To grade'), ('3', 'Messages')],
    };
    return GridView.count(
      crossAxisCount: 2,
      shrinkWrap: true,
      physics: const NeverScrollableScrollPhysics(),
      mainAxisSpacing: 10,
      crossAxisSpacing: 10,
      childAspectRatio: 1.8,
      children: metrics
          .map((metric) => Card(
                child: Padding(
                  padding: const EdgeInsets.all(14),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      Text(metric.$1, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w900)),
                      Text(metric.$2, style: const TextStyle(fontSize: 11, color: Colors.grey)),
                    ],
                  ),
                ),
              ))
          .toList(),
    );
  }
}

class _TodayCard extends StatelessWidget {
  const _TodayCard({required this.icon, required this.title, required this.detail, required this.action, required this.onTap});
  final IconData icon;
  final String title;
  final String detail;
  final String action;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      child: ListTile(
        onTap: onTap,
        leading: CircleAvatar(backgroundColor: MobileTheme.violet.withValues(alpha: .1), child: Icon(icon, color: MobileTheme.violet)),
        title: Text(title, style: const TextStyle(fontWeight: FontWeight.w800)),
        subtitle: Text(detail),
        trailing: Text(action, style: const TextStyle(color: MobileTheme.violet, fontWeight: FontWeight.w800, fontSize: 11)),
      ),
    );
  }
}

List<(IconData, String, String, String)> _todayItems(MobileRole role, ConnectedMobileSnapshot? connected) {
  if (connected != null) {
    final sync = connected.syncAttributes;
    final push = connected.pushAttributes;
    final handoff = connected.handoffAttributes;
    final commands = (sync?['commands'] as List<Object?>?)?.length ?? 0;
    final subscriptions = (push?['subscriptions'] as List<Object?>?)?.length ?? 0;
    final media = (handoff?['media_uploads'] as List<Object?>?)?.length ?? 0;
    return [
      (Icons.sync_outlined, 'Offline command state', '$commands visible command records', 'Review'),
      (Icons.notifications_active_outlined, 'Push consent state', '$subscriptions subscription records', 'Open'),
      (Icons.shield_outlined, 'Media quarantine', '$media upload records · storage refs withheld', 'Inspect'),
    ];
  }
  return switch (role) {
      MobileRole.student => [
          (Icons.menu_book_outlined, 'Mathematics · Algebra', '08:20 · Room 7-B', 'Join'),
          (Icons.task_alt_outlined, 'Science assignment', 'Due today · 2 attachments', 'Open'),
          (Icons.campaign_outlined, 'Sports day notice', 'Acknowledgement requested', 'Read'),
        ],
      MobileRole.guardian => [
          (Icons.directions_bus_outlined, 'Bus arrived at school', 'Route A · verified 08:02', 'Track'),
          (Icons.receipt_long_outlined, 'July fee receipt', 'PKR 12,500 · paid', 'View'),
          (Icons.campaign_outlined, 'Sports day consent', 'Response due tomorrow', 'Review'),
        ],
      MobileRole.teacher => [
          (Icons.fact_check_outlined, 'Grade 7-B attendance', '34 learners · not submitted', 'Mark'),
          (Icons.rate_review_outlined, 'Science submissions', '12 ready for grading', 'Grade'),
          (Icons.video_camera_front_outlined, 'Grade 8 live class', '10:40 · Google Meet', 'Start'),
        ],
    };
}
