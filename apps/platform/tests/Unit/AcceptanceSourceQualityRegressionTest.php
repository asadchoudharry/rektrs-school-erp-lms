<?php

test('A1 source quality regressions remain corrected', function (): void {
    $root = dirname(__DIR__, 4);
    $questionBank = file_get_contents($root.'/apps/platform/resources/js/pages/question-bank.tsx');
    $academics = file_get_contents($root.'/apps/platform/resources/js/pages/school-initial-academics.tsx');
    $reconciliation = file_get_contents($root.'/scripts/acceptance/reconciliation.mjs');

    expect($questionBank)->toBeString()
        ->not->toContain('useRef', 'lock.current', 'keys.current')
        ->and($academics)->toBeString()
        ->toContain('server&apos;s readiness')
        ->not->toContain("server's readiness")
        ->and($reconciliation)->toBeString()
        ->not->toContain('recordedTime', 'freshTime');
});
