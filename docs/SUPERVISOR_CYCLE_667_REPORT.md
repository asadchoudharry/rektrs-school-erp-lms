# Supervisor cycle 667 — phase76 fee-assignment replay report

Date: 14 December 2026

Exact branch: chatgpt/phase76-fee-assignment-replay-20261211
Parent before this batch: 78a6c677a9c69e5773987bc0fe15565f590e5934
Push identity: asadchoudharry

## Execution blocker — exact error

Both terminal attempts failed before any command output:

container.exec -> ClientError: Encountered exception: <class 'caas.internal.errors.ClientError'>

The failure reproduced with both bash -lc and /bin/sh -lc probes. PHP, Composer, Pint, PHPStan, Pest and PostgreSQL commands could not execute. No Pest tests were run.

GitHub Actions were not used because the owner previously directed that GitHub Actions not be used. The connected GitHub MCP route exposes no workflow-dispatch action. No Actions minutes were spent. No production VPS or live database was used as a test runner.

## Code changes in this batch

1. Versioned replay fingerprints: new assignments persist request_fingerprint_version = 2.
2. Stable intent identity: v2 hashes tenant/institution/campus/session, actor, assignment key hash, fee-plan ID, family-account ID, optional student ID, dates and policy reference. Mutable plan/account attributes are excluded from retry identity.
3. Backward compatibility: existing rows with no fingerprint version use the previous v1 calculation. Missing/unverifiable fingerprints and unknown versions fail closed.
4. Audit evidence: fingerprint version is recorded alongside assignment-key hash and request fingerprint.
5. Bulk replay: exact bulk replay is tested against plan/account state changes; mixed batches report per-row created/replayed outcomes.

## Fee-assignment test inventory — NOT EXECUTED

apps/platform/tests/Feature/FeeAssignmentReplayIntegrityTest.php: 16 authored Pest cases.

Coverage includes exact single/bulk replay, actor/payload drift, v1 fingerprint compatibility, v2 replay after plan/account mutation, tenant-isolated assignment keys, mixed bulk replay, atomic rollback, duplicate targets, HTTP 201/200 and independent PostgreSQL advisory-lock sessions.

apps/platform/tests/Feature/PlatformSubscriptionProrationTest.php: 12 authored cases, also not executed in this environment.

Authored test count is not execution evidence. No passing result is claimed.

## Exact next execution command

    cd apps/platform
    ./vendor/bin/pest tests/Feature/FeeAssignmentReplayIntegrityTest.php

Then run the subscription suite separately, followed by Pint, Larastan/PHPStan and the canonical PostgreSQL/RLS/Valkey runtime gate.

## Remaining acceptance gaps

- All 16 fee-assignment Pest cases remain unexecuted.
- No real concurrent bulk HTTP stress or production-like PostgreSQL/RLS/Valkey evidence.
- Subscription proration remains separate Phase 2 scope; its invoice/ledger posting remains open.
- Finance-role browser UAT and approved fresh-data acceptance remain pending.
- No staging/main push, tenant reset, legacy Smart School import, paid service, credential or secret-value capture.

## Read-only source review

Executed 17 explicit JavaScript assertions over the GitHub source blobs: **17/17 PASS**. Assertions cover v2 stable-intent fields, exclusion of mutable plan/account fields, v1 compatibility, fail-closed unknown versions, versioned evidence, all 16 Pest case declarations, bulk replay/rollback/lock ordering and tenant namespace. This is static source inspection only; it is not PHP/Pest execution and does not count as executed test evidence.
