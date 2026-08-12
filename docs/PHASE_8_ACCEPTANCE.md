# Phase 8 acceptance — analytics, AI and extensions

Status: **In progress — source controls are implemented and executable runtime acceptance is pending.**

## Accepted source evidence

- Versioned analytics metric definitions, fixed-point snapshots, lineage
  checksums and minimum-cohort privacy thresholds.
- Explainable learner support signals limited to attendance, assessment,
  engagement and fee-contact evidence.
- Every learner signal is advisory, expires, has no automatic consequence and
  requires a different authorized human reviewer.
- Guardian-consent receipts for minor-facing AI purposes.
- Role-, locale- and use-case-bounded assistant profiles.
- OpenAI Responses adapter using moderation, strict JSON Schema output and
  `store=false`.
- Raw prompts and responses are not persisted in the Laravel audit boundary;
  only purpose, model, evidence references and checksums are retained.
- English, Urdu and Arabic evaluation results for grounding, safety, tenant
  isolation, refusal correctness and bias review.
- Approved retrieval receipts reject direct identifiers, foreign-tenant rows,
  uncited evidence and cohorts below the privacy threshold.
- Per-profile request, token and cost budgets with bounded context size,
  failure thresholds, cooldowns and a fail-closed circuit breaker.
- Promotion suites add prompt-injection, evidence-poisoning, multilingual
  parity, cost-control and outcome-drift thresholds.
- Signed extension quarantine, allowlisted permissions, manifest/configuration
  checksums and maker-checker verification/activation.
- Extension verification now requires passed signature, malware, network and
  isolated-filesystem sandbox evidence.
- Checksummed certificates, transcripts, badges and micro-credentials use
  separate requester/issuer authority.
- Country and specialist institution packs require a verified package, passed
  security scan, immutable localization/policy/configuration checksums and a
  separate approver.
- PostgreSQL RLS source for every new tenant-owned table.
- OpenAPI plus generated TypeScript and Flutter/Dart clients.
- Seven staff-only institution/campus-scoped reads for command totals,
  versioned metric aggregates, pseudonymous support signals, AI governance,
  extension catalog/installations and credential status.
- The read boundary denies student/guardian portal enumeration and excludes
  direct identities, protected factors, free text, raw AI content, provider
  request IDs, evidence/signature/configuration hashes and credential proof
  references.
- Memory-only connected management screens preserve restricted, empty and stale
  states without falling back to illustrative rows; human signal review,
  extension verification and installation decisions refresh server truth.
- Deterministic sanitized migration/reconciliation tool and sample fixture.
- A generated sample rehearsal report with 32 sanitized rows, 13 passing
  controls and zero blocking review items.
- Interactive Analytics, Early Warning, AI Copilot, Extensions, Trust
  Operations and Governance workspace.
- Private versioned learner portfolios with verified evidence and
  consent-bound, expiring publication.
- Provider-verified, fairness-reviewed opportunities with separate approval.
- Unique applications with monotonic decision timelines and verified placement
  outcomes.
- Graduation-evidenced alumni identities, expiring contact consent,
  purpose-limited engagement and safeguarded mentorship.
- 13 additional forced-RLS tables, 15 governed APIs and deterministic
  **56-row / 22-of-22** career-and-alumni reconciliation.
- Interactive Learner Portfolio, Career, Alumni & Placement workspace.
- Owner-only Sites runtime receives `OPENAI_API_KEY` as a hosted secret.

## High-impact decision boundary

AI output can prepare advisory evidence or low-risk support suggestions. It
cannot finalize grades, disciplinary action, admission, health/safeguarding
decisions, fee/financial decisions or any other material student outcome.
Authorized staff must make and record those decisions through their existing
governed workflows.

## Privacy and under-18 boundary

- Inputs are aggregate and purpose-limited.
- Direct email/phone identifiers and identifying aggregate keys are rejected.
- Minor-mode requests require active guardian-consent evidence in the Laravel
  boundary.
- Moderation failure is fail-closed.
- Provider application-state storage is disabled per request.
- Zero Data Retention remains a separate OpenAI organization/project approval
  and runtime acceptance gate where legally required.

## Remaining runtime acceptance

- Execute Laravel 13, PostgreSQL, Redis and queues.
- Run migrations, Pest, adversarial RLS and cross-tenant HTTP/job/cache tests.
- Bind production tenant retrieval and warehouse/BI sources.
- Obtain/verify Zero Data Retention where the deployment and applicable
  child-data law require it.
- Run live OpenAI response, moderation, timeout, refusal and cost-control tests
  against approved non-production fixtures.
- Execute prompt-injection, evidence-poisoning, cross-tenant retrieval,
  multilingual safety, bias, drift and outcome-monitoring evaluations.
- Execute the source-complete rate, budget and circuit policies under real
  queue/concurrency/failure conditions and bind incident escalation.
- Bind an approved malware scanner and isolated extension runtime, then execute
  the source-complete signature/network/filesystem controls with real fixtures.
- Bind the credential proof renderer/verifier and approved country/specialist
  pack policy datasets.
- Bind approved employer/alumni identity and channel providers; run portfolio
  version, publication, application, placement, consent-withdrawal and
  mentorship-expiry concurrency tests.
- Import and reconcile an approved sanitized production database.

No runtime-only item is marked complete in this checkpoint.
