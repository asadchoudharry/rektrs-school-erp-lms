<?php

use App\Contracts\Tenancy\TenantContext;
use App\Domain\Finance\Actions\PublishFeePlan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('replays an independently published fee plan exactly and rejects publish drift', function (): void {
    $runtime = runtimeTenantContext('finance-publish-replay');
    $sessionId = (string) Str::uuid7();

    DB::table('academic_sessions')->insert([
        'id' => $sessionId,
        'tenant_id' => $runtime['tenant_id'],
        'institution_id' => $runtime['institution_id'],
        'campus_id' => $runtime['campus_id'],
        'code' => '2026-27-REPLAY',
        'name' => 'Academic Session 2026-27 Replay',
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
        'name' => 'Fee Plan Replay Checker',
        'email' => 'fee-plan-replay-checker-'.Str::lower((string) Str::uuid()).'@example.test',
        'password' => 'not-used-in-test',
        'platform_role' => null,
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

    $input = [
        'operation' => 'stage',
        'name' => 'Grade Seven Annual Fees',
        'code' => 'GRADE-7-ANNUAL',
        'currency' => 'PKR',
        'billing_frequency' => 'annual',
        'version' => 1,
        'lines' => [[
            'fee_code' => 'TUITION',
            'name' => 'Tuition Fee',
            'amount_minor' => 135000,
            'due_on' => '2026-08-15',
        ]],
    ];
    $action = app(PublishFeePlan::class);

    $draft = $action->handle($runtime['actor'], $input);
    $publishInput = [...$input, 'operation' => 'publish'];
    $published = $action->handle($checker, $publishInput);
    $replayed = $action->handle($checker, $publishInput);

    expect($draft->status)->toBe('draft')
        ->and($published->status)->toBe('published')
        ->and($replayed->status)->toBe('published')
        ->and($replayed->getKey())->toBe($published->getKey())
        ->and((string) $replayed->published_by)->toBe((string) $checker->getKey())
        ->and(DB::table('audit_events')
            ->where('action', 'finance.fee_plan.published')
            ->where('aggregate_id', $published->getKey())
            ->count())->toBe(1);

    $changed = $publishInput;
    $changed['lines'][0]['amount_minor'] = 135001;

    expect(fn () => $action->handle($checker, $changed))
        ->toThrow(
            ValidationException::class,
            'Fee-plan publish replay does not match the original payload or publisher.',
        );

    expect(DB::table('audit_events')
        ->where('action', 'finance.fee_plan.published')
        ->where('aggregate_id', $published->getKey())
        ->count())->toBe(1);
});
