import 'dart:collection';

enum SyncCommandState { queued, sending, accepted, conflict, rejected }

final class OfflineCommand {
  const OfflineCommand({
    required this.commandKey,
    required this.idempotencyKey,
    required this.commandType,
    required this.aggregateReferenceHash,
    required this.payloadChecksum,
    required this.occurredAt,
    this.expectedVersion,
    this.state = SyncCommandState.queued,
  });

  final String commandKey;
  final String idempotencyKey;
  final String commandType;
  final String aggregateReferenceHash;
  final String payloadChecksum;
  final DateTime occurredAt;
  final int? expectedVersion;
  final SyncCommandState state;

  OfflineCommand withState(SyncCommandState value) => OfflineCommand(
        commandKey: commandKey,
        idempotencyKey: idempotencyKey,
        commandType: commandType,
        aggregateReferenceHash: aggregateReferenceHash,
        payloadChecksum: payloadChecksum,
        occurredAt: occurredAt,
        expectedVersion: expectedVersion,
        state: value,
      );
}

abstract interface class MobileSyncTransport {
  Future<List<OfflineCommand>> push(List<OfflineCommand> commands);
  Future<int> pull({required int afterSequence, required Set<String> collections});
}

final class MobileSyncEngine {
  MobileSyncEngine({required MobileSyncTransport transport}) : _transport = transport;

  static const allowedCommands = {
    'attendance.register.submit',
    'learning.submission.create',
    'learning.submission.grade',
    'communication.acknowledge',
    'payment.intent.create',
  };

  final MobileSyncTransport _transport;
  final List<OfflineCommand> _outbox = [];
  int _serverSequence = 0;

  UnmodifiableListView<OfflineCommand> get outbox => UnmodifiableListView(_outbox);
  int get serverSequence => _serverSequence;

  void enqueue(OfflineCommand command) {
    if (!allowedCommands.contains(command.commandType)) {
      throw ArgumentError.value(command.commandType, 'commandType', 'Command is not allowlisted for offline sync.');
    }
    if (_outbox.any((item) => item.idempotencyKey == command.idempotencyKey)) return;
    _outbox.add(command);
  }

  Future<void> synchronize(Set<String> collections) async {
    final pending = _outbox.where((item) => item.state == SyncCommandState.queued).toList(growable: false);
    if (pending.isNotEmpty) {
      final results = await _transport.push(pending);
      final byKey = {for (final result in results) result.idempotencyKey: result};
      for (var index = 0; index < _outbox.length; index++) {
        _outbox[index] = byKey[_outbox[index].idempotencyKey] ?? _outbox[index];
      }
      _outbox.removeWhere((item) => item.state == SyncCommandState.accepted);
    }
    final nextSequence = await _transport.pull(afterSequence: _serverSequence, collections: collections);
    if (nextSequence < _serverSequence) throw StateError('Server sequence cannot move backwards.');
    _serverSequence = nextSequence;
  }
}
