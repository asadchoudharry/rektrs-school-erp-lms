import test from 'node:test';
import assert from 'node:assert/strict';
import { verifyReconciledObservation } from './reconciliation.mjs';

test('G02 matches exact independently reconciled nested metrics regardless of key order', () => {
  const facts={students:2,finance:{PKR:{debit_minor:'100',credit_minor:'0'}},academic:{published_exams:1}};
  verifyReconciledObservation('G02',facts,{academic:{published_exams:1},finance:{PKR:{credit_minor:'0',debit_minor:'100'}},students:2},{});
  assert.throws(()=>verifyReconciledObservation('G02',facts,{...facts,students:3},{}));
  assert.throws(()=>verifyReconciledObservation('G02',facts,{...facts,finance:{PKR:{debit_minor:100,credit_minor:'0'}}},{}));
  assert.throws(()=>verifyReconciledObservation('G02',facts,{...facts,extra:true},{}));
});
test('G03 and G05 reject forged persisted provider counts and isolation results', () => {
  assert.throws(()=>verifyReconciledObservation('G03',{matched_deliveries:3},{matched_deliveries:2},{}));
  assert.throws(()=>verifyReconciledObservation('G05',{a:{a:1,b:0}},{a:{a:1,b:1}},{}));
});
test('G06 tolerates differing durations only within the signed limit', () => {
  const facts={metrics:{students:2},backup_sha256:'a'.repeat(64),rls:{tables:10,missing:0}};
  const recorded={...facts,restore_ms:100},fresh={...facts,restore_ms:120};
  verifyReconciledObservation('G06',recorded,fresh,{max_restore_ms:200});
  for(const invalid of [-1,201,NaN,'100',undefined]) {
    assert.throws(()=>verifyReconciledObservation('G06',recorded,{...fresh,restore_ms:invalid},{max_restore_ms:200}));
    assert.throws(()=>verifyReconciledObservation('G06',{...recorded,restore_ms:invalid},fresh,{max_restore_ms:200}));
  }
  assert.throws(()=>verifyReconciledObservation('G06',recorded,{...fresh,backup_sha256:'b'.repeat(64)},{max_restore_ms:200}));
  assert.throws(()=>verifyReconciledObservation('G06',recorded,{...fresh,metrics:{students:9}},{max_restore_ms:200}));
  assert.throws(()=>verifyReconciledObservation('G06',recorded,fresh,{}));
});
test('G07 rejects changed source marker or health and unknown gates fail closed', () => {
  const facts={owner_approval_attested:true,source_digest:'a'.repeat(64),frontend_status:200,backend_status:200};
  verifyReconciledObservation('G07',facts,{...facts},{});
  assert.throws(()=>verifyReconciledObservation('G07',facts,{...facts,source_digest:'b'.repeat(64)},{}));
  assert.throws(()=>verifyReconciledObservation('G07',facts,{...facts,backend_status:403},{}));
  assert.throws(()=>verifyReconciledObservation('G04',facts,facts,{}));
  assert.throws(()=>verifyReconciledObservation('G02',null,{},{}));
});
