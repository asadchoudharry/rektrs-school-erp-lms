<?php

use App\Domain\Onboarding\Support\FreshSchoolDatabase;
use App\Support\Tenancy\PostgresTenantScope;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('rejects unscoped or foreign tenant zeroes as empty-school evidence', function (): void {
    $first = runtimeTenantContext('empty-scope-first');
    $second = runtimeTenantContext('empty-scope-second');
    expect(FreshSchoolDatabase::evidence($second['tenant_id'])['record_counts']['students'])->toBe(0);
    expect(fn () => FreshSchoolDatabase::evidence($first['tenant_id']))
        ->toThrow(ValidationException::class, 'exact existing tenant database scope');
    app(PostgresTenantScope::class)->clear();
    expect(fn () => FreshSchoolDatabase::evidence($second['tenant_id']))
        ->toThrow(ValidationException::class, 'exact existing tenant database scope');

    $missing = (string) Str::uuid7();
    app(PostgresTenantScope::class)->activate($missing);
    expect(fn () => FreshSchoolDatabase::evidence($missing))
        ->toThrow(ValidationException::class, 'exact existing tenant database scope');
});

it('does not let an empty foreign scope conceal unexpected family rows', function (): void {
    $first = runtimeTenantContext('empty-scope-populated');
    DB::table('households')->insert([
        'id' => (string) Str::uuid7(), 'tenant_id' => $first['tenant_id'],
        'institution_id' => $first['institution_id'], 'household_number' => 'SYNTHETIC-SCOPE-001',
        'display_name' => 'Synthetic Scope Fixture', 'status' => 'active',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $second = runtimeTenantContext('empty-scope-isolated');
    expect(FreshSchoolDatabase::evidence($second['tenant_id'])['record_counts']['households'])->toBe(0);
    expect(fn () => FreshSchoolDatabase::evidence($first['tenant_id']))
        ->toThrow(ValidationException::class, 'exact existing tenant database scope');
    activateTestTenantContext($first);
    expect(fn () => FreshSchoolDatabase::evidence($first['tenant_id']))
        ->toThrow(ValidationException::class, 'requires empty learner');
});
