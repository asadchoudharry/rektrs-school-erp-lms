<?php

test('aggregate acceptance and release regression tests are present and wired to the pilot runner', function (): void {
    $root = dirname(__DIR__, 4);
    if (! is_file($root.'/scripts/acceptance/verify.mjs')) {
        $root = dirname(__DIR__, 2);
    }
    $runner = file_get_contents($root.'/scripts/acceptance/run.mjs');
    $verifier = file_get_contents($root.'/scripts/acceptance/verify.mjs');
    $adapter = file_get_contents($root.'/scripts/acceptance/adapters.mjs');
    $tests = file_get_contents($root.'/scripts/acceptance/aggregate.test.mjs');

    expect($runner)->toBeString()->toContain('await executeAdapter(')
        ->and($verifier)->toBeString()->toContain('verifyReportEnvelope(', 'verifyObservedEnvelope(', 'verifyReconciledObservation(')
        ->and($adapter)->toBeString()->toContain('verifyReleaseEvidence(', 'await expectedRelease(')
        ->and($tests)->toBeString()->toContain('foreign tenant', 'excluded evidence', 'exact source digest');
});

test('aggregate verifier reruns persisted domain reconciliation for every signed gate', function (): void {
    $root = dirname(__DIR__, 4);
    if (! is_file($root.'/scripts/acceptance/verify.mjs')) {
        $root = dirname(__DIR__, 2);
    }
    $verifier = file_get_contents($root.'/scripts/acceptance/verify.mjs');
    $adapter = file_get_contents($root.'/scripts/acceptance/adapters.mjs');
    $reconciliation = file_get_contents($root.'/scripts/acceptance/reconciliation.mjs');

    expect($verifier)->toBeString()->toContain('await reconcileGate(', 'verifyReconciledObservation(')
        ->and($adapter)->toBeString()->toContain('export async function reconcileGate(', 'reconcileAcademic(', 'reconcileOperations(', 'reconcileConfigurationPortal(')
        ->and($reconciliation)->toBeString()->toContain('isDeepStrictEqual', 'max_restore_ms', 'Recovery objective exceeded');
});
