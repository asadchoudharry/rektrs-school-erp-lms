<?php

use App\Domain\Accreditation\Support\AccreditationEvidenceState as State;

it('allows only the defined accreditation evidence lifecycle transitions', function (): void {
    expect(State::canTransition(null, State::SUBMITTED))->toBeTrue()
        ->and(State::canTransition(State::SUBMITTED, State::ACCEPTED))->toBeTrue()
        ->and(State::canTransition(State::SUBMITTED, State::REVISION_REQUIRED))->toBeTrue()
        ->and(State::canTransition(State::SUBMITTED, State::REJECTED))->toBeTrue()
        ->and(State::canTransition(State::REVISION_REQUIRED, State::SUBMITTED))->toBeTrue();
});

it('rejects invalid, repeated and terminal evidence transitions', function (): void {
    expect(State::canTransition(null, State::ACCEPTED))->toBeFalse()
        ->and(State::canTransition(State::ACCEPTED, State::SUBMITTED))->toBeFalse()
        ->and(State::canTransition(State::REJECTED, State::SUBMITTED))->toBeFalse()
        ->and(State::canTransition(State::SUBMITTED, State::SUBMITTED))->toBeFalse()
        ->and(State::canTransition('unknown', State::ACCEPTED))->toBeFalse();
});

it('publishes a stable finite set of evidence statuses', function (): void {
    expect(State::statuses())->toBe([
        'submitted',
        'accepted',
        'revision_required',
        'rejected',
    ]);
});
