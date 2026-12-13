import test from 'node:test';
import assert from 'node:assert/strict';
import { runRecovery, verifyRecovery } from '../scripts/acceptance/empty-tenant-recovery.mjs';

const evidence = () => ({
  synthetic_only: true, role: { name: 'school_app', super: false, bypass: false },
  tenant_tables: ['tenant_onboarding_runs'], rls: { tables: 1, missing: 0 },
  tenants: ['a','b'].map(id => ({ id, mode: 'fresh_start', status: id === 'a' ? 'active' : 'onboarding', steps: id === 'a' ? 7 : 4,
    isolation: true, replay: true, scope_rejection: true, legacy_rejection: true, activation_blocked: true,
    empty: Object.fromEntries(['households','guardians','students','student_guardians','enrollments',
      'legacy_record_links','tenant_import_plans','tenant_import_batches'].map(k => [k, 0])),
    rows: { tenant_onboarding_runs: { rows: 1, sha256: 'a'.repeat(64) } },
  })),
});

test('empty recovery requires exact application records and controls after actual restore', () => {
  const source = evidence();
  verifyRecovery(source, structuredClone(source));
  for (const mutate of [
    e => { e.tenants[0].empty.students = 1; },
    e => { e.tenants[0].rows.tenant_onboarding_runs.sha256 = 'b'.repeat(64); },
    e => { e.tenants[0].steps = 6; },
    e => { e.tenants[0].scope_rejection = false; },
    e => { e.role.bypass = true; },
    e => { e.rls.missing = 1; },
    e => { e.synthetic_only = false; },
  ]) {
    const restored = structuredClone(source);
    mutate(restored);
    assert.throws(() => verifyRecovery(source, restored));
    // Identical unsafe source/target snapshots cannot certify recovery either.
    if (restored.tenants[0].rows.tenant_onboarding_runs.sha256 === source.tenants[0].rows.tenant_onboarding_runs.sha256) {
      assert.throws(() => verifyRecovery(restored, structuredClone(restored)));
    }
  }
});

test('empty recovery fails closed for duplicate schools or missing empty-data checks', () => {
  const same = evidence();
  same.tenants[1].id = same.tenants[0].id;
  assert.throws(() => verifyRecovery(same, structuredClone(same)));
  const missing = evidence();
  delete missing.tenants[0].empty.guardians;
  assert.throws(() => verifyRecovery(missing, structuredClone(missing)));
});

test('running synthetic recovery requires explicit opt-in before creating a cluster', () => {
  const previous = process.env.REKTRS_SYNTHETIC_RECOVERY;
  delete process.env.REKTRS_SYNTHETIC_RECOVERY;
  try { assert.throws(() => runRecovery(), /REKTRS_SYNTHETIC_RECOVERY=yes/); }
  finally {
    if (previous === undefined) delete process.env.REKTRS_SYNTHETIC_RECOVERY;
    else process.env.REKTRS_SYNTHETIC_RECOVERY = previous;
  }
});
