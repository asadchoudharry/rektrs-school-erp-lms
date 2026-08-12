<?php

use App\Support\Tenancy\RequestTenantContext;

it('fails closed and cannot switch tenant during a request', function (): void {
    $context = new RequestTenantContext;

    expect(fn () => $context->tenantId())->toThrow(LogicException::class);

    $context->initialize('019c1234-0000-7000-8000-000000000001');
    expect($context->tenantId())->toBe('019c1234-0000-7000-8000-000000000001');

    expect(fn () => $context->initialize('019c1234-0000-7000-8000-000000000002'))
        ->toThrow(LogicException::class);
});

