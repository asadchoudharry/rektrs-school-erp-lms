<?php

use App\Domain\Documents\DigitalIdPdfRenderer;
use App\Domain\Operations\Actions\StaffDigitalIdCards;
use App\Domain\Sis\Actions\StudentDigitalIdCards;
use App\Jobs\Documents\RenderDigitalId;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function releaseM4DownloadArtifact(string $tenantId, string $renderId): string
{
    $artifact = DB::table('tenant_document_artifacts')
        ->where('tenant_id', $tenantId)->where('render_job_id', $renderId)->firstOrFail();
    $render = DB::table('tenant_document_render_jobs')
        ->where('tenant_id', $tenantId)->where('id', $renderId)->firstOrFail();

    DB::table('tenant_document_release_approvals')->insert([
        'id' => (string) Str::uuid7(),
        'tenant_id' => $tenantId,
        'artifact_id' => $artifact->id,
        'artifact_checksum' => $artifact->content_checksum,
        'requested_by_hash' => $render->requested_by_hash,
        'approved_by_hash' => hash('sha256', random_bytes(32)),
        'approval_evidence_checksum' => hash('sha256', random_bytes(32)),
        'approved_at' => now(),
        'created_at' => now(),
    ]);
    DB::table('tenant_document_artifacts')->where('id', $artifact->id)->update(['status' => 'released']);

    return Storage::disk('local')->get('digital-id/'.$tenantId.'/'.$renderId.'.pdf');
}

it('downloads a released student ID PDF through the authenticated HTTP route', function (): void {
    Storage::fake('local');
    Queue::fake();
    $f = digitalIdFixture((string) Str::uuid7());
    $action = app(StudentDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['student'], $f['template'], $f['valid'], (string) Str::uuid7());
    $action->releaseQr($f['actor'], $card['data']['id'], (string) Str::uuid7());
    $print = $action->print($f['actor'], $card['data']['id'], (string) Str::uuid7());
    $renderId = $print['data']['render_id'];

    (new RenderDigitalId($f['tenant_id'], $f['institution_id'], $renderId, 'student'))
        ->renderWithinScope(app(DigitalIdPdfRenderer::class));
    $pdf = releaseM4DownloadArtifact($f['tenant_id'], $renderId);
    activateTestTenantContext($f);

    $response = $this->get(route('api.v1.sis.digital-id-cards.download', [
        'card' => $card['data']['id'],
        'render' => $renderId,
    ]), $f['headers']);

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('cache-control', 'no-store, private')
        ->assertHeader('x-content-type-options', 'nosniff')
        ->assertContent($pdf);
});

it('downloads a released staff ID PDF through the authenticated HTTP route', function (): void {
    Storage::fake('local');
    Queue::fake();
    $f = staffDigitalIdFixture((string) Str::uuid7());
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($f['actor'], $f['employee'], $f['template'], $f['valid'], (string) Str::uuid7());
    $action->releaseQr($f['actor'], $card['data']['id'], (string) Str::uuid7());
    $print = $action->print($f['actor'], $card['data']['id'], (string) Str::uuid7());
    $renderId = $print['data']['render_id'];

    (new RenderDigitalId($f['tenant_id'], $f['institution_id'], $renderId, 'staff'))
        ->renderWithinScope(app(DigitalIdPdfRenderer::class));
    $pdf = releaseM4DownloadArtifact($f['tenant_id'], $renderId);
    activateTestTenantContext($f);

    $response = $this->get(route('api.v1.operations.staff-digital-id-cards.download', [
        'card' => $card['data']['id'],
        'render' => $renderId,
    ]), $f['headers']);

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf')
        ->assertHeader('cache-control', 'no-store, private')
        ->assertHeader('x-content-type-options', 'nosniff')
        ->assertContent($pdf);
});

it('serves the student browser print view using neutral display data', function (): void {
    Storage::fake('local');
    Queue::fake();
    $fixture = digitalIdFixture((string) Str::uuid7());
    $action = app(StudentDigitalIdCards::class);
    $card = $action->issue($fixture['actor'], $fixture['student'], $fixture['template'], $fixture['valid'], (string) Str::uuid7());
    $action->releaseQr($fixture['actor'], $card['data']['id'], (string) Str::uuid7());
    $print = $action->print($fixture['actor'], $card['data']['id'], (string) Str::uuid7());
    $renderId = $print['data']['render_id'];

    (new RenderDigitalId($fixture['tenant_id'], $fixture['institution_id'], $renderId, 'student'))
        ->renderWithinScope(app(DigitalIdPdfRenderer::class));
    releaseM4DownloadArtifact($fixture['tenant_id'], $renderId);
    activateTestTenantContext($fixture);

    $response = $this->get(route('api.v1.sis.digital-id-cards.print-view', [
        'card' => $card['data']['id'],
        'render' => $renderId,
    ]), $fixture['headers']);

    $response->assertOk()
        ->assertSee('Download PDF')
        ->assertSee('id="digital-id-pdf"', false)
        ->assertSee('src="data:application/pdf;base64,', false);
    expect(strtolower($response->headers->get('cache-control', '')))
        ->toContain('private')
        ->toContain('no-store');
});

it('serves the staff browser print view using neutral display data', function (): void {
    Storage::fake('local');
    Queue::fake();
    $fixture = staffDigitalIdFixture((string) Str::uuid7());
    $action = app(StaffDigitalIdCards::class);
    $card = $action->issue($fixture['actor'], $fixture['employee'], $fixture['template'], $fixture['valid'], (string) Str::uuid7());
    $action->releaseQr($fixture['actor'], $card['data']['id'], (string) Str::uuid7());
    $print = $action->print($fixture['actor'], $card['data']['id'], (string) Str::uuid7());
    $renderId = $print['data']['render_id'];

    (new RenderDigitalId($fixture['tenant_id'], $fixture['institution_id'], $renderId, 'staff'))
        ->renderWithinScope(app(DigitalIdPdfRenderer::class));
    releaseM4DownloadArtifact($fixture['tenant_id'], $renderId);
    activateTestTenantContext($fixture);

    $response = $this->get(route('api.v1.operations.staff-digital-id-cards.print-view', [
        'card' => $card['data']['id'],
        'render' => $renderId,
    ]), $fixture['headers']);

    $response->assertOk()
        ->assertSee('Download PDF')
        ->assertSee('id="digital-id-pdf"', false)
        ->assertSee('src="data:application/pdf;base64,', false);
    expect(strtolower($response->headers->get('cache-control', '')))
        ->toContain('private')
        ->toContain('no-store');
});
