<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\PublishFeePlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

uses(RefreshDatabase::class);

function feePlanApprovalFixture(string $label): array
{
    $runtime = runtimeTenantContext('fee-approval-'.$label);
    $sessionId = (string) Str::uuid7();
    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27-'.$label,
        'name' => 'Academic Session '.$label,
        'starts_on' => '2026-08-01',
        'ends_on' => '2027-06-30',
        'status' => 'active',
        'is_current' => true,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    app(TenantContext::class)->initialize(
        tenantId: $runtime['tenant_id'],
        institutionId: $runtime['institution_id'],
        campusId: $runtime['campus_id'],
        academicSessionId: $sessionId,
    );
    $checker = User::query()->create([
        'name' => 'Independent Fee Approver',
        'email' => 'fee-approver-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'email_verified_at' => now(),
    ]);
    DB::table('tenant_memberships')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $runtime['tenant_id'],
        'user_id' => $checker->getKey(),
        'role_key' => 'finance_checker',
        'permissions' => json_encode(['finance.fee_plans.publish'], JSON_THROW_ON_ERROR),
        'status' => 'active',
        'accepted_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [$runtime, $checker, [
        'operation' => 'stage',
        'name' => 'Fee Approval '.$label,
        'code' => 'FEE-APPROVAL-'.$label,
        'currency' => 'PKR',
        'billing_frequency' => 'annual',
        'version' => 1,
        'lines' => [[
            'fee_code' => 'TUITION',
            'name' => 'Tuition Fee',
            'amount_minor' => 100000,
            'due_on' => '2026-08-15',
        ]],
    ], app(PublishFeePlan::class)];
}

it('F1 fee approval records draft as awaiting independent publication with maker audit evidence', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('state');
    $draft = $action->handle($runtime['actor'], $input);
    $audit = DB::table('audit_events')->where('action', 'finance.fee_plan.staged')
        ->where('aggregate_id', $draft->getKey())->first();
    expect($draft->status)->toBe('draft')
        ->and($draft->created_by)->toBe($runtime['actor']->getKey())
        ->and($audit)->not->toBeNull()
        ->and($audit->metadata)->toContain('awaiting_independent_publisher');
});

it('F1 fee approval rejects maker self-approval and preserves the draft state', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('self');
    $draft = $action->handle($runtime['actor'], $input);
    expect(fn () => $action->handle($runtime['actor'], [...$input, 'operation' => 'publish']))
        ->toThrow(ValidationException::class, 'Maker-checker control requires a different fee-plan publisher.');
    expect($draft->fresh()->status)->toBe('draft')
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.published')->count())->toBe(0);
});

it('F1 fee approval requires the independent approver permission', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('permission');
    $draft = $action->handle($runtime['actor'], $input);
    DB::table('tenant_memberships')->where('user_id', $checker->getKey())
        ->update(['permissions' => json_encode(['sis.students.read'], JSON_THROW_ON_ERROR)]);
    expect(fn () => $action->handle($checker, [...$input, 'operation' => 'publish']))
        ->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    expect($draft->fresh()->status)->toBe('draft');
});

it('F1 fee approval publishes once for an independent authorized approver with immutable audit trail', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('approve');
    $draft = $action->handle($runtime['actor'], $input);
    $publishInput = [...$input, 'operation' => 'publish'];
    $published = $action->handle($checker, $publishInput);
    $audit = DB::table('audit_events')->where('action', 'finance.fee_plan.published')
        ->where('aggregate_id', $draft->getKey())->first();
    expect($published->status)->toBe('published')
        ->and((string) $published->published_by)->toBe((string) $checker->getKey())
        ->and($audit)->not->toBeNull()
        ->and($audit->metadata)->toContain((string) $runtime['actor']->getKey())
        ->and($audit->metadata)->toContain((string) $checker->getKey())
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.published')
            ->where('aggregate_id', $draft->getKey())->count())->toBe(1);
});

it('F1 fee approval rejects publication without a staged version', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('missing');
    expect(fn () => $action->handle($checker, [...$input, 'operation' => 'publish']))
        ->toThrow(ValidationException::class, 'The exact fee-plan version must be staged before independent publication.');
});

it('F1 fee approval rejects a changed payload and leaves the approval state untouched', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('drift');
    $draft = $action->handle($runtime['actor'], $input);
    $changed = [...$input, 'operation' => 'publish'];
    $changed['lines'][0]['amount_minor'] = 100001;
    expect(fn () => $action->handle($checker, $changed))
        ->toThrow(ValidationException::class, 'Published input must exactly match the independently staged fee-plan version.');
    expect($draft->fresh()->status)->toBe('draft')
        ->and(DB::table('audit_events')->where('action', 'finance.fee_plan.published')->count())->toBe(0);
});

it('F1 fee approval prevents a second staged version with the same identity', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('duplicate');
    $action->handle($runtime['actor'], $input);
    expect(fn () => $action->handle($runtime['actor'], $input))
        ->toThrow(ValidationException::class, 'This fee-plan version is already staged or published.');
});


it('F1 rejects an approver with elevated but unrelated permissions', function (): void {
    [$runtime, $checker, $input, $action] = feePlanApprovalFixture('role-elevation');
    $draft = $action->handle($runtime['actor'], $input);
    DB::table('tenant_memberships')->where('user_id', $checker->getKey())
        ->update(['permissions' => json_encode(['platform.tenants.create'], JSON_THROW_ON_ERROR)]);
    expect(fn () => $action->handle($checker, [...$input, 'operation' => 'publish']))
        ->toThrow(\Illuminate\Auth\Access\AuthorizationException::class);
    expect($draft->fresh()->status)->toBe('draft');
});
