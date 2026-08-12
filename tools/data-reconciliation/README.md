# Data reconciliation

Reconcile counts, relationships, balances, payments/refunds, attendance, grades/results, LMS progress, library, transport, hostel, and files before cutover.

No financial cutover proceeds with unexplained balance differences.

## Phase 3 SIS rehearsal

`reconcile_sis.mjs` accepts only a sanitized JSON projection of Smart School
sessions, classes, sections, students and student-session links. It rejects
direct identifier field names, fingerprints the canonical input, then produces:

- deterministic record counts;
- duplicate legacy-ID and student-number checks;
- orphan student, session, section and class references;
- duplicate active-enrollment detection;
- an explicit blocking review queue;
- a report accepted by the tenant-scoped migration-rehearsal API.

The bundled sample fixture intentionally contains three blocking relationships
to prove that duplicates and orphans enter review instead of being silently
merged. It is synthetic and contains no production identities.

## Phase 8 analytics, AI and extensions rehearsal

`reconcile_analytics_ai_extensions.mjs` accepts a sanitized projection of
metric definitions/snapshots, advisory learner signals, consent receipts,
assistant profiles/run receipts, multilingual evaluations and signed extension
packages/installations. It rejects direct identity fields and raw prompt or
response content, then verifies fixed-point metric arithmetic, cohort privacy
thresholds, allowed signal factors, mandatory human authority, provider
storage-off evidence, consent for minors, multilingual promotion scores,
checksums and least-privilege extension scopes.

## Phase 2 platform-entitlements rehearsal

`reconcile_platform_entitlements.mjs` validates sanitized policy versions,
tenant projections, expiring overrides, replay-safe usage events, deterministic
rollouts, emergency kill switches and explainable decision receipts. It rejects
direct identifiers, self approval, quota drift, kill-switch bypass and control
total differences. The included 30-row fixture is deterministic source
evidence only and never marks itself ready for production.
