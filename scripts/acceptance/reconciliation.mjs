import { isDeepStrictEqual } from 'node:util';
import { requireProof } from './evidence.mjs';

const record = value => value !== null && typeof value === 'object' && !Array.isArray(value);

export function verifyReconciledObservation(gate, recorded, fresh, proof) {
  requireProof(['G02','G03','G05','G06','G07'].includes(gate) &&
    record(recorded) && record(fresh), 'Invalid reconciliation observation');
  if (gate === 'G06') {
    const limit = proof?.max_restore_ms;
    requireProof(Number.isSafeInteger(limit) && limit > 0, 'Invalid recovery objective');
    for (const observation of [recorded, fresh]) {
      requireProof(Number.isSafeInteger(observation.restore_ms) &&
        observation.restore_ms >= 0 && observation.restore_ms <= limit,
      'Recovery objective exceeded');
    }
    const recordedFacts = Object.fromEntries(Object.entries(recorded).filter(([key]) => key !== 'restore_ms'));
    const freshFacts = Object.fromEntries(Object.entries(fresh).filter(([key]) => key !== 'restore_ms'));
    requireProof(isDeepStrictEqual(recordedFacts, freshFacts), 'Restored evidence mismatch');
    return;
  }
  requireProof(isDeepStrictEqual(recorded, fresh), 'Independent observation mismatch: ' + gate);
}
