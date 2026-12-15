<?php

use App\Domain\Accreditation\Models\AccreditationEvidenceItem;

it('limits campus evidence queries to shared and active-campus records', function (): void {
    $query = AccreditationEvidenceItem::query()->visibleToCampus('campus-123');

    expect($query->toSql())
        ->toContain('campus_id')
        ->toContain('is null')
        ->and($query->getBindings())
        ->toContain('campus-123');
});

it('leaves institution-wide evidence queries unrestricted by campus', function (): void {
    $query = AccreditationEvidenceItem::query()->visibleToCampus(null);

    expect($query->toSql())->not->toContain('campus_id')
        ->and($query->getBindings())->not->toContain('campus-123');
});
