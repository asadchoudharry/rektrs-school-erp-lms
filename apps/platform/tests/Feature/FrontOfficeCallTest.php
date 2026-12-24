<?php

use App\Domain\Operations\Models\FrontOfficeCall;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

function frontOfficeCallInput(): array
{
    return [
        'call_key' => 'front-office-call-test-001',
        'direction' => 'incoming',
        'contact_name' => 'Synthetic Caller',
        'phone_number' => '+15550123456',
        'called_at' => '2026-01-01T10:00:00Z',
        'duration_seconds' => 60,
        'notes' => 'Synthetic note',
    ];
}

it('P3-T13 registers a call and binds replay to the original input without duplicate audit', function (): void {
    $runtime = runtimeTenantContext('p3-call-register');
    $input = frontOfficeCallInput();
    $url = '/api/v1/operations/front-office/calls';
    $this->getJson($url, $runtime['headers'])->assertOk()->assertJsonPath('total', 0);
    $first = $this->postJson($url, $input, $runtime['headers'])->assertCreated()->assertJsonPath('meta.replayed', false);
    $id = $first->json('data.id');
    $this->postJson($url, $input, $runtime['headers'])->assertOk()->assertJsonPath('data.id', $id)->assertJsonPath('meta.replayed', true);
    $this->postJson($url, [...$input, 'duration_seconds' => 61], $runtime['headers'])->assertUnprocessable();
    $this->getJson($url.'/'.$id, $runtime['headers'])->assertOk()->assertJsonPath('data.contact_name', $input['contact_name']);
    $this->getJson($url.'?direction=outgoing', $runtime['headers'])->assertOk()->assertJsonPath('total', 0);
    activateTestTenantContext($runtime);
    expect(FrontOfficeCall::query()->count())->toBe(1);
    expect(DB::table('front_office_calls')->where('id', $id)->value('phone_number'))->not->toBe($input['phone_number']);
    expect(DB::table('audit_events')->where('aggregate_type', 'front_office_call')->count())->toBe(1);
});

it('P3-T14 validates direction duration and call date', function (): void {
    $runtime = runtimeTenantContext('p3-call-validation');
    $this->postJson('/api/v1/operations/front-office/calls', [
        ...frontOfficeCallInput(),
        'direction' => 'unknown',
        'duration_seconds' => -1,
        'called_at' => '2099-01-01T00:00:00Z',
    ], $runtime['headers'])->assertUnprocessable()->assertJsonValidationErrors(['direction', 'duration_seconds', 'called_at']);
    activateTestTenantContext($runtime);
    expect(FrontOfficeCall::query()->count())->toBe(0);
});

it('P3-T15 isolates calls across tenants and raw SQL', function (): void {
    $first = runtimeTenantContext('p3-call-first');
    $url = '/api/v1/operations/front-office/calls';
    $id = $this->postJson($url, frontOfficeCallInput(), $first['headers'])->assertCreated()->json('data.id');
    $second = runtimeTenantContext('p3-call-second');
    $this->getJson($url, $second['headers'])->assertOk()->assertJsonPath('total', 0);
    $this->getJson($url.'/'.$id, $second['headers'])->assertNotFound();
    activateTestTenantContext($second);
    expect(DB::table('front_office_calls')->where('id', $id)->exists())->toBeFalse();
});

it('P3-T16 denies unprivileged reads and writes without mutation', function (): void {
    $runtime = runtimeTenantContext('p3-call-denied');
    DB::table('tenant_memberships')->where('user_id', $runtime['actor']->getKey())->update(['permissions' => json_encode(['operations.front_office.read'], JSON_THROW_ON_ERROR)]);
    $url = '/api/v1/operations/front-office/calls';
    $this->getJson($url, $runtime['headers'])->assertForbidden();
    $this->postJson($url, frontOfficeCallInput(), $runtime['headers'])->assertForbidden();
    activateTestTenantContext($runtime);
    expect(FrontOfficeCall::query()->count())->toBe(0);
});
