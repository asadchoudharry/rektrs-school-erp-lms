<?php

use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Domain\Documents\DownloadDigitalId;
use App\Domain\Operations\Actions\StaffDigitalIdCards;
use App\Domain\Operations\Models\Employee;
use App\Jobs\Documents\RenderDigitalId;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(RefreshDatabase::class);

function staffDigitalIdFixture(string $label): array
{
    $runtime = runtimeTenantContext($label);
    $employee = Employee::query()->create([
        'institution_id' => $runtime['institution_id'],
        'employee_number' => 'TEST-E-001',
        'display_name' => 'Test Employee',
        'department_code' => 'ADMIN',
        'designation_code' => 'OFFICER',
        'employment_type' => 'full_time',
        'joined_on' => now()->toDateString(),
        'status' => 'active',
    ]);
    $template = (string) Str::uuid7();
    DB::table('tenant_document_templates')->insert([
        'id' => $template,
        'tenant_id' => $runtime['tenant_id'],
        'template_key_hash' => hash('sha256', $label),
        'version' => 1,
        'document_type' => 'staff_id',
        'locale' => 'en',
        'page_profile' => 'label',
        'allowed_formats' => '["pdf"]',
        'required_fields' => '["employee_number"]',
        'layout_checksum' => str_repeat('a', 64),
        'policy_checksum' => str_repeat('b', 64),
        'requested_by_hash' => str_repeat('c', 64),
        'approved_by_hash' => str_repeat('d', 64),
        'status' => 'approved',
        'approved_at' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return [...$runtime, 'employee' => (string) $employee->getKey(), 'template' => $template, 'valid' => now()->addYear()->toDateString()];
}

it('M4-T02 issues a employee card with an opaque QR and exact replay', function (): void {
    $f = staffDigitalIdFixture('digital-id-issue');
    $action = app(StaffDigitalIdCards::class);
    $first = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-issue-0001');
    $again = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-issue-0001');
    expect($first['replayed'])->toBeFalse()
        ->and($again['replayed'])->toBeTrue()
        ->and($again['data'])->toBe($first['data'])
        ->and($first['data'])->not->toHaveKey('qr_payload')
        ->and(DB::table('staff_digital_id_cards')->count())->toBe(1);
    expect(fn () => $action->issue($f['actor'], $f['employee'], $f['template'], now()->addYears(2)->toDateString(), 'staff-id-issue-0001'))
        ->toThrow(HttpException::class);
});

it('M4-ST03 leaves a fresh tenant empty and rejects a foreign template', function (): void {
    $first = staffDigitalIdFixture('digital-id-first');
    $second = staffDigitalIdFixture('digital-id-second');
    expect(DB::table('staff_digital_id_cards')->count())->toBe(0);
    expect(fn () => app(StaffDigitalIdCards::class)->issue($second['actor'], $second['employee'], $first['template'], $second['valid'], 'staff-id-foreign-001'))
        ->toThrow(ValidationException::class);
    expect(DB::table('staff_digital_id_cards')->count())->toBe(0);
});

it('M4-ST16 queues one governed render record and replays without creating another card', function (): void {
    $f = staffDigitalIdFixture('digital-id-print');
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-issue-0002');
    $action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-qr-release-0002');
    $first = $action->print($f['actor'], $card['data']['id'], 'staff-id-print-0001');
    $again = $action->print($f['actor'], $card['data']['id'], 'staff-id-print-0001');
    expect($first['data']['status'])->toBe('queued')
        ->and($again['data'])->toBe($first['data'])
        ->and($again['replayed'])->toBeTrue()
        ->and(DB::table('staff_digital_id_cards')->count())->toBe(1)
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(1)
        ->and(DB::table('tenant_document_artifacts')->count())->toBe(0);
});

it('M4-ST05 denies read-only members and preserves generic platform document gates', function (): void {
    $f = staffDigitalIdFixture('digital-id-denied');
    expect(Gate::forUser($f['actor'])->denies('platform.documents.snapshots.capture'))->toBeTrue()
        ->and(Gate::forUser($f['actor'])->denies('platform.documents.renders.queue'))->toBeTrue();
    DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])
        ->where('user_id', $f['actor']->getKey())
        ->update(['permissions' => json_encode(['operations.people.read'], JSON_THROW_ON_ERROR)]);
    expect(fn () => app(StaffDigitalIdCards::class)->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-denied-001'))
        ->toThrow(AuthorizationException::class);
    expect(DB::table('staff_digital_id_cards')->count())->toBe(0);
});

it('requires dedicated employee ID issue and print permissions', function (): void {
    $f = staffDigitalIdFixture('digital-id-dedicated-permissions');
    $membership = DB::table('tenant_memberships')
        ->where('tenant_id', $f['tenant_id'])
        ->where('user_id', $f['actor']->getKey());
    $membership->update([
        'permissions' => json_encode(['operations.people.read', 'operations.employees.create'], JSON_THROW_ON_ERROR),
    ]);

    expect(fn () => app(StaffDigitalIdCards::class)->issue(
        $f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-no-issue-001'
    ))->toThrow(AuthorizationException::class);

    $membership->update([
        'permissions' => json_encode(['operations.people.read', 'operations.staff_id.issue'], JSON_THROW_ON_ERROR),
    ]);
    $card = app(StaffDigitalIdCards::class)->issue(
        $f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-issue-allowed-001'
    );

    expect($card['data'])->not->toHaveKey('qr_payload');
    expect(fn () => app(StaffDigitalIdCards::class)->print(
        $f['actor'], $card['data']['id'], 'staff-id-print-denied-001'
    ))->toThrow(AuthorizationException::class);
});

it('allows print-only staff to queue a governed snapshot and render without issuance authority', function (): void {
    $f = staffDigitalIdFixture('digital-id-print-only');
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-print-only-setup');
    $action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-print-only-qr-setup');
    DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])
        ->where('user_id', $f['actor']->getKey())
        ->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.print'], JSON_THROW_ON_ERROR)]);

    expect(Gate::forUser($f['actor'])->denies('operations.staff_id.issue'))->toBeTrue()
        ->and(Gate::forUser($f['actor'])->allows('operations.staff_id.print'))->toBeTrue()
        ->and(Gate::forUser($f['actor'])->denies('platform.documents.snapshots.capture'))->toBeTrue()
        ->and(Gate::forUser($f['actor'])->denies('platform.documents.renders.queue'))->toBeTrue();

    $result = $action->print($f['actor'], $card['data']['id'], 'staff-id-print-only-001');
    expect($result['data']['status'])->toBe('queued')
        ->and(DB::table('tenant_document_snapshots')->count())->toBe(1)
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(1)
        ->and(DB::table('staff_digital_id_cards')->count())->toBe(1)
        ->and(DB::table('tenant_document_artifacts')->count())->toBe(0);
});

it('denies issuance to staff granted only employee read and ID print', function (): void {
    $f = staffDigitalIdFixture('digital-id-print-only-denied');
    DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])
        ->where('user_id', $f['actor']->getKey())
        ->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.print'], JSON_THROW_ON_ERROR)]);

    expect(fn () => app(StaffDigitalIdCards::class)->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-print-only-denied'))
        ->toThrow(AuthorizationException::class);
    expect(DB::table('staff_digital_id_cards')->count())->toBe(0);
});

it('releases QR only to dedicated QR-release permission and only for active unexpired cards', function (): void {
    $f = staffDigitalIdFixture('digital-id-qr-release');
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-qr-release-issue');
    $membership = DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])->where('user_id', $f['actor']->getKey());
    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.issue'], JSON_THROW_ON_ERROR)]);
    expect(fn () => $action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-qr-release-denied'))
        ->toThrow(AuthorizationException::class);
    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.qr.release'], JSON_THROW_ON_ERROR)]);
    DB::table('staff_digital_id_cards')->where('id', $card['data']['id'])->update(['valid_until' => now()->subDay()->toDateString()]);
    expect(fn () => $action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-qr-release-expired'))
        ->toThrow(ValidationException::class);
    DB::table('staff_digital_id_cards')->where('id', $card['data']['id'])->update(['valid_until' => $f['valid']]);
    $released = $action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-qr-release-allowed');
    expect($released['data']['qr_payload'])->toMatch('/^rektrs-id:v1:[a-f0-9]{64}$/')
        ->and($released['replayed'])->toBeFalse()
        ->and($action->releaseQr($f['actor'], $card['data']['id'], 'staff-id-qr-release-allowed')['replayed'])->toBeTrue()
        ->and(DB::table('staff_digital_id_cards')->where('id', $card['data']['id'])->value('qr_released_by'))->toBe($f['actor']->getKey());
});

it('replaces the previous active card atomically and prevents QR release of the replaced card', function (): void {
    $f = staffDigitalIdFixture('digital-id-one-active');
    $action = app(StaffDigitalIdCards::class);
    $first = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-active-first');
    $second = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-active-second');
    expect(DB::table('staff_digital_id_cards')->where('employee_id', $f['employee'])->where('status', 'active')->count())->toBe(1)
        ->and(DB::table('staff_digital_id_cards')->where('id', $first['data']['id'])->value('status'))->toBe('replaced')
        ->and(DB::table('staff_digital_id_cards')->where('id', $second['data']['id'])->value('status'))->toBe('active');
    expect(fn () => $action->releaseQr($f['actor'], $first['data']['id'], 'staff-id-replaced-qr'))
        ->toThrow(ValidationException::class);
    $action->releaseQr($f['actor'], $second['data']['id'], 'staff-id-active-qr');
    expect(DB::table('staff_digital_id_cards')->where('employee_id', $f['employee'])->where('status', 'active')->count())->toBe(1);
});

it('rejects printing a card before QR release', function (): void {
    $f = staffDigitalIdFixture('digital-id-print-before-release');
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-print-before-release-issue');

    expect(fn () => $action->print($f['actor'], $card['data']['id'], 'staff-id-print-before-release-request'))
        ->toThrow(HttpException::class);
    expect(DB::table('tenant_document_render_jobs')->count())->toBe(0)
        ->and(DB::table('tenant_document_snapshots')->count())->toBe(0);
});

it('rejects printing a replaced card after its replacement is issued', function (): void {
    $f = staffDigitalIdFixture('digital-id-print-replaced');
    $action = app(StaffDigitalIdCards::class);
    $old = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-print-replaced-old');
    $action->releaseQr($f['actor'], $old['data']['id'], 'staff-id-print-replaced-old-qr');
    $new = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-print-replaced-new');

    expect(fn () => $action->print($f['actor'], $old['data']['id'], 'staff-id-print-replaced-old-request'))
        ->toThrow(HttpException::class);
    expect(DB::table('staff_digital_id_cards')->where('id', $new['data']['id'])->value('status'))->toBe('active')
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(0);
});

it('scopes QR release idempotency to the card as well as the tenant and request key', function (): void {
    $f = staffDigitalIdFixture('digital-id-qr-key-card-scope');
    $action = app(StaffDigitalIdCards::class);
    $first = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-qr-card-one');
    $otherEmployee = Employee::query()->create([
        'institution_id' => $f['institution_id'],
        'employee_number' => 'TEST-E-002',
        'display_name' => 'Test Second Employee',
        'department_code' => 'ADMIN',
        'designation_code' => 'OFFICER',
        'employment_type' => 'full_time',
        'joined_on' => now()->toDateString(),
        'status' => 'active',
    ]);
    $second = $action->issue($f['actor'], (string) $otherEmployee->getKey(), $f['template'], $f['valid'], 'staff-id-qr-card-two');
    $action->releaseQr($f['actor'], $first['data']['id'], 'same-qr-release-key-for-two-cards');
    $released = $action->releaseQr($f['actor'], $second['data']['id'], 'same-qr-release-key-for-two-cards');

    expect($released['data']['id'])->toBe($second['data']['id'])
        ->and($released['data']['qr_payload'])->toMatch('/^rektrs-id:v1:[a-f0-9]{64}$/')
        ->and(DB::table('staff_digital_id_cards')->whereNotNull('qr_released_at')->count())->toBe(2);
});

it('queues staff bulk print atomically and replays the same selection', function (): void {
    $f = staffDigitalIdFixture('staff-bulk-print');
    $action = app(StaffDigitalIdCards::class);
    $first = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-bulk-issue-first');
    $action->releaseQr($f['actor'], $first['data']['id'], 'staff-bulk-qr-first');
    $second = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-bulk-issue-second');
    $action->releaseQr($f['actor'], $second['data']['id'], 'staff-bulk-qr-second');

    expect(fn () => $action->bulkPrint($f['actor'], [$first['data']['id'], $second['data']['id']], 'staff-bulk-invalid-selection'))
        ->toThrow(HttpException::class);
    expect(DB::table('staff_digital_id_print_batches')->count())->toBe(0)
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(0);

    $result = $action->bulkPrint($f['actor'], [$second['data']['id']], 'staff-bulk-valid-selection');
    $replay = $action->bulkPrint($f['actor'], [$second['data']['id']], 'staff-bulk-valid-selection');
    expect($result['data'][0]['status'])->toBe('queued')
        ->and($replay['replayed'])->toBeTrue()
        ->and($replay['data'])->toBe($result['data'])
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(1);
    expect(fn () => $action->bulkPrint($f['actor'], [$first['data']['id']], 'staff-bulk-valid-selection'))
        ->toThrow(HttpException::class);
});

it('replays staff bulk print with replaced and expired items without queuing new jobs', function (): void {
    $f = staffDigitalIdFixture('staff-bulk-stale-replay');
    $action = app(StaffDigitalIdCards::class);
    $ids = [];
    foreach (['TEST-S-102', 'TEST-S-103'] as $number) {
        $subject = Employee::query()->create([
            'institution_id' => $f['institution_id'],
            'employee_number' => $number,
            'display_name' => 'Test Employee',
            'department_code' => 'ADMIN',
            'designation_code' => 'OFFICER',
            'employment_type' => 'full_time',
            'joined_on' => now()->toDateString(),
            'status' => 'active',
        ]);
        $card = $action->issue($f['actor'], (string) $subject->getKey(), $f['template'], $f['valid'], 'staff-bulk-stale-issue-'.$number);
        $action->releaseQr($f['actor'], $card['data']['id'], 'staff-bulk-stale-qr-'.$number);
        $ids[] = $card['data']['id'];
    }
    $original = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-bulk-stale-original');
    $action->releaseQr($f['actor'], $original['data']['id'], 'staff-bulk-stale-original-qr');
    $ids[] = $original['data']['id'];

    $initial = $action->bulkPrint($f['actor'], $ids, 'staff-bulk-stale-batch');
    expect($initial['replayed'])->toBeFalse()
        ->and($initial['data'])->toHaveCount(3);

    $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-bulk-stale-replacement');
    DB::table('staff_digital_id_cards')->where('id', $ids[0])->update(['valid_until' => now()->subDay()->toDateString()]);

    $replay = $action->bulkPrint($f['actor'], array_reverse($ids), 'staff-bulk-stale-batch');
    $items = collect($replay['data'])->keyBy('card_id');
    $originalItems = collect($initial['data'])->keyBy('card_id');

    expect($replay['replayed'])->toBeTrue()
        ->and($items[$original['data']['id']])->toBe(['card_id' => $original['data']['id'], 'render_id' => null, 'status' => 'replaced'])
        ->and($items[$ids[0]])->toBe(['card_id' => $ids[0], 'render_id' => null, 'status' => 'expired'])
        ->and($items[$ids[1]])->toBe($originalItems[$ids[1]])
        ->and(DB::table('tenant_document_render_jobs')->count())->toBe(3)
        ->and(DB::table('staff_digital_id_print_batches')->count())->toBe(1);
});

it('proves the staff ID journey with separated issue, verify and print permissions', function (): void {
    $f = staffDigitalIdFixture('staff-id-role-journey');
    $action = app(StaffDigitalIdCards::class);
    $actor = $f['actor'];
    $membership = DB::table('tenant_memberships')->where('tenant_id', $f['tenant_id'])->where('user_id', $actor->getKey());
    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.issue', 'operations.staff_id.qr.release'], JSON_THROW_ON_ERROR)]);
    expect(collect($action->templates($actor))->pluck('id')->all())->toContain($f['template']);
    $card = $action->issue($actor, $f['employee'], $f['template'], $f['valid'], 'staff-journey-issue-001');
    expect($card['data'])->not->toHaveKey('qr_payload');
    $qr = $action->releaseQr($actor, $card['data']['id'], 'staff-journey-release-001')['data']['qr_payload'];
    expect(fn () => $action->verifyQr($actor, $qr))->toThrow(AuthorizationException::class);

    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.qr.verify'], JSON_THROW_ON_ERROR)]);
    expect($action->verifyQr($actor, $qr))->toBe(['valid' => true])
        ->and($action->verifyQr($actor, 'invalid'))->toBe(['valid' => false]);
    expect(fn () => $action->print($actor, $card['data']['id'], 'staff-journey-denied-print'))->toThrow(AuthorizationException::class);

    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.print'], JSON_THROW_ON_ERROR)]);
    $printed = $action->print($actor, $card['data']['id'], 'staff-journey-print-001');
    expect($printed['data']['status'])->toBe('queued')
        ->and(DB::table('tenant_document_render_jobs')->where('id', $printed['data']['render_id'])->count())->toBe(1);
    expect(fn () => $action->verifyQr($actor, $qr))->toThrow(AuthorizationException::class);

    $membership->update(['permissions' => json_encode(['operations.people.read', 'operations.staff_id.issue', 'operations.staff_id.qr.verify'], JSON_THROW_ON_ERROR)]);
    $action->issue($actor, $f['employee'], $f['template'], $f['valid'], 'staff-journey-replace-001');
    expect($action->verifyQr($actor, $qr))->toBe(['valid' => false]);
});

it('renders a private staff PDF artifact and preserves quarantine on worker replay', function (): void {
    Storage::fake('local');
    Queue::fake();
    $f = staffDigitalIdFixture('staff-pdf-worker');
    DB::table('tenant_document_templates')->where('id', $f['template'])->update([
        'digital_id_artwork' => 'preskool-green',
        'layout_checksum' => hash('sha256', DigitalIdPdfRenderer::LAYOUT.'|preskool-green'),
    ]);
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-pdf-worker-issue');
    $action->releaseQr($f['actor'], $card['data']['id'], 'staff-pdf-worker-release');
    $print = $action->print($f['actor'], $card['data']['id'], 'staff-pdf-worker-print');
    $renderId = $print['data']['render_id'];
    $job = new RenderDigitalId($f['tenant_id'], $f['institution_id'], $renderId, 'staff');
    $job->renderWithinScope(app(DigitalIdPdfRenderer::class));
    $job->renderWithinScope(app(DigitalIdPdfRenderer::class));
    $pdf = Storage::disk('local')->get('digital-id/'.$f['tenant_id'].'/'.$renderId.'.pdf');
    expect($pdf)->toStartWith('%PDF-1.4')
        ->and($pdf)->toContain('Scan to verify', '/MediaBox [0 0 340 500]', 'xref', '%%EOF', '0.10 0.45 0.30 rg')
        ->and(DB::table('tenant_document_artifacts')->where('render_job_id', $renderId)->count())->toBe(1)
        ->and(DB::table('tenant_document_artifacts')->where('render_job_id', $renderId)->value('status'))->toBe('quarantined')
        ->and(DB::table('tenant_document_artifacts')->where('render_job_id', $renderId)->value('content_checksum'))->toBe(hash('sha256', $pdf))
        ->and(DB::table('tenant_document_render_jobs')->where('id', $renderId)->value('status'))->toBe('rendered');
    $download = app(DownloadDigitalId::class);
    expect(fn () => $download->download($f['actor'], 'staff', $card['data']['id'], $renderId))->toThrow(HttpException::class);
    $artifact = DB::table('tenant_document_artifacts')->where('render_job_id', $renderId)->firstOrFail();
    $render = DB::table('tenant_document_render_jobs')->where('id', $renderId)->firstOrFail();
    DB::table('tenant_document_release_approvals')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $f['tenant_id'],
        'artifact_id' => $artifact->id,
        'artifact_checksum' => $artifact->content_checksum,
        'requested_by_hash' => $render->requested_by_hash,
        'approved_by_hash' => str_repeat('f', 64),
        'approval_evidence_checksum' => str_repeat('e', 64),
        'approved_at' => now(),
        'created_at' => now(),
    ]);
    DB::table('tenant_document_artifacts')->where('id', $artifact->id)->update(['status' => 'released']);
    $printView = $this->get(route('api.v1.operations.staff-digital-id-cards.print-view', [
        'card' => $card['data']['id'],
        'render' => $renderId,
    ]), $f['headers']);
    $printView->assertOk()
        ->assertHeader('content-type', 'text/html; charset=utf-8')
        ->assertSee('application/pdf')
        ->assertSee(base64_encode($pdf), false)
        ->assertDontSee('Print card')
        ->assertDontSee('contentWindow.print()', false);
    expect($printView->headers->get('Cache-Control'))->toContain('no-store');
    activateTestTenantContext($f);
    expect($download->download($f['actor'], 'staff', $card['data']['id'], $renderId))->toBe($pdf);
    $path = 'digital-id/'.$f['tenant_id'].'/'.$renderId.'.pdf';
    Storage::disk('local')->put($path, '%PDF-tampered');
    expect(fn () => $download->download($f['actor'], 'staff', $card['data']['id'], $renderId))->toThrow(HttpException::class);
    Storage::disk('local')->put($path, $pdf);
    $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-pdf-worker-replace');
    expect(fn () => $download->download($f['actor'], 'staff', $card['data']['id'], $renderId))->toThrow(HttpException::class);

});

it('M4 lists scoped staff identity and release state without disclosing QR credentials', function (): void {
    $f = staffDigitalIdFixture('digital-id-register');
    $action = app(StaffDigitalIdCards::class);
    $issued = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], 'staff-id-register-issue-0001');
    $cardId = $issued['data']['id'];
    $row = (array) $action->listing($f['actor'])['data'][0];
    expect($row['id'])->toBe($cardId)
        ->and($row['subject_name'])->toBe('Test Employee')
        ->and($row['subject_number'])->toBe('TEST-E-001')
        ->and($row['status'])->toBe('active')
        ->and($row['qr_released_at'])->toBeNull()
        ->and($row)->not->toHaveKey('qr_payload')
        ->and($row)->not->toHaveKey('qr_token');
    $action->releaseQr($f['actor'], $cardId, 'staff-id-register-release-0001');
    $released = (array) $action->listing($f['actor'])['data'][0];
    expect($released['qr_released_at'])->not->toBeNull()
        ->and($released)->not->toHaveKey('qr_payload')
        ->and($released)->not->toHaveKey('qr_token');
});
