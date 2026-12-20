<?php

use App\Domain\Finance\Support\FeeAssignmentIdentityLock;

it('rejects invalid fee assignment identity inputs before database access', function (): void {
    $lock = new FeeAssignmentIdentityLock;

    expect(fn () => $lock->lockHashes('', [hash('sha256', 'fixture')]))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $lock->lockHashes('fixture-tenant', [123]))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => $lock->lockHashes('fixture-tenant', [[]]))
        ->toThrow(InvalidArgumentException::class);
});
