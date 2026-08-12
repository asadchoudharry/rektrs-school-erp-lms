import 'package:flutter_test/flutter_test.dart';
import 'package:school_erp_mobile/core/sync/mobile_sync_engine.dart';

void main() {
  test('outbox deduplicates command idempotency and advances cursor monotonically', () async {
    final transport = _FakeTransport();
    final engine = MobileSyncEngine(transport: transport);
    final command = OfflineCommand(
      commandKey: 'command-0000000001',
      idempotencyKey: 'idempotency-000001',
      commandType: 'communication.acknowledge',
      aggregateReferenceHash: 'a' * 64,
      payloadChecksum: 'b' * 64,
      occurredAt: DateTime.utc(2026, 7, 29),
    );

    engine.enqueue(command);
    engine.enqueue(command);
    expect(engine.outbox, hasLength(1));
    await engine.synchronize({'communications'});
    expect(engine.outbox, isEmpty);
    expect(engine.serverSequence, 14);
  });
}

final class _FakeTransport implements MobileSyncTransport {
  @override
  Future<int> pull({required int afterSequence, required Set<String> collections}) async => 14;

  @override
  Future<List<OfflineCommand>> push(List<OfflineCommand> commands) async {
    return commands.map((command) => command.withState(SyncCommandState.accepted)).toList();
  }
}
