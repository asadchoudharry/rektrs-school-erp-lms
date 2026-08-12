<?php

use App\Domain\Admissions\Actions\SubmitAdmissionApplication;
use App\Domain\Admissions\Models\AdmissionApplication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

/** @param array{tenant_id:string,institution_id:string} $runtime */
function admissionSequence(array $runtime, string $label): string
{
    $sequenceId = (string) Str::uuid7();
    DB::table('tenant_number_sequences')->insert([
        'id' => $sequenceId,
        'tenant_id' => $runtime['tenant_id'],
        'sequence_key_hash' => hash('sha256', "admission-sequence-{$label}"),
        'sequence_code' => 'ADMISSION_APPLICATION',
        'scope_type' => 'institution',
        'scope_id' => $runtime['institution_id'],
        'reset_policy' => 'never',
        'format_pattern' => 'APP-{period}-{number}',
        'next_value' => 1,
        'padding_width' => 5,
        'version' => 1,
        'status' => 'active',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    return $sequenceId;
}

it('allocates one application number, replays exactly and rejects payload drift', function (): void {
    $runtime = runtimeTenantContext('admission-replay');
    $programId = (string) DB::table('academic_programs')->value('id');
    $classId = (string) DB::table('academic_classes')->value('id');
    $sequenceId = admissionSequence($runtime, 'replay');
    $input = [
        'academic_program_id' => $programId,
        'academic_class_id' => $classId,
        'number_sequence_id' => $sequenceId,
        'period_key' => '2026-27',
        'applicant_name' => 'Areeba Zahid',
        'date_of_birth' => '2014-04-12',
        'guardian_name' => 'Zahid Mehmood',
        'guardian_email' => 'zahid@example.test',
        'guardian_phone' => '+92 300 1234567',
        'source' => 'online',
        'document_checklist' => [
            ['code' => 'BIRTH', 'status' => 'verified'],
        ],
    ];
    $key = 'admission-replay-key-0001';
    $action = app(SubmitAdmissionApplication::class);

    $first = $action->handle($runtime['actor'], $input, $key);
    $second = $action->handle($runtime['actor'], $input, $key);

    expect($first['replayed'])->toBeFalse()
        ->and($second['replayed'])->toBeTrue()
        ->and($second['application']->getKey())->toBe($first['application']->getKey())
        ->and($first['application']->application_number)->toBe('APP-2026-27-00001')
        ->and(DB::table('tenant_number_allocations')->count())->toBe(1)
        ->and(DB::table('admission_applications')->count())->toBe(1)
        ->and(DB::table('admission_application_events')->count())->toBe(1)
        ->and((int) DB::table('tenant_number_sequences')->where('id', $sequenceId)->value('next_value'))->toBe(2);

    $changed = [...$input, 'guardian_name' => 'Changed Guardian'];

    expect(fn () => $action->handle($runtime['actor'], $changed, $key))
        ->toThrow(ValidationException::class, 'Admission replay payload does not match the original request.');

    expect(fn () => $action->handle($runtime['actor'], $input, 'admission-replay-key-0002'))
        ->toThrow(ValidationException::class, 'possible duplicate application requires admissions review');

    expect(fn () => $action->handle(
        $runtime['actor'],
        [...$input, 'application_number' => 'CALLER-OWNED-0001'],
        'admission-caller-number-0001',
    ))->toThrow(ValidationException::class, 'Application numbers are allocated by the server.');

    expect(DB::table('tenant_number_allocations')->count())->toBe(1)
        ->and(DB::table('admission_applications')->count())->toBe(1);
});

it('fails closed when an old admission idempotency receipt cannot prove its payload', function (): void {
    $runtime = runtimeTenantContext('admission-legacy');
    $sequenceId = admissionSequence($runtime, 'legacy');
    $action = app(SubmitAdmissionApplication::class);
    $input = [
        'number_sequence_id' => $sequenceId,
        'period_key' => '2026-27',
        'applicant_name' => 'Legacy Applicant',
        'date_of_birth' => '2015-02-11',
        'guardian_name' => 'Legacy Guardian',
        'guardian_phone' => '+92 300 1111111',
    ];
    $created = $action->handle($runtime['actor'], $input, 'admission-current-key-0001');
    $legacyKey = 'admission-legacy-key-0001';

    DB::table('idempotency_keys')->insert([
        'id' => (string) Str::uuid7(),
        'scope' => "admission.application.submit.{$runtime['tenant_id']}",
        'key_hash' => hash('sha256', $legacyKey),
        'resource_type' => AdmissionApplication::class,
        'resource_id' => $created['application']->getKey(),
        'created_at' => now(),
        'expires_at' => now()->addDay(),
    ]);

    expect(fn () => $action->handle($runtime['actor'], $input, $legacyKey))
        ->toThrow(ValidationException::class, 'legacy admission key cannot be safely replayed');

    expect(DB::table('admission_applications')->count())->toBe(1)
        ->and(DB::table('tenant_number_allocations')->count())->toBe(1);
});

it('rejects academic references outside the active tenant and institution', function (): void {
    $foreign = runtimeTenantContext('admission-foreign');
    $foreignProgramId = (string) DB::table('academic_programs')->value('id');
    $foreignClassId = (string) DB::table('academic_classes')->value('id');

    $runtime = runtimeTenantContext('admission-local');
    $sequenceId = admissionSequence($runtime, 'local');
    $input = [
        'academic_program_id' => $foreignProgramId,
        'academic_class_id' => $foreignClassId,
        'number_sequence_id' => $sequenceId,
        'period_key' => '2026-27',
        'applicant_name' => 'Scoped Applicant',
        'date_of_birth' => '2015-08-08',
        'guardian_name' => 'Scoped Guardian',
        'guardian_phone' => '+92 300 2222222',
    ];

    expect(fn () => app(SubmitAdmissionApplication::class)->handle(
        $runtime['actor'],
        $input,
        'admission-foreign-reference-0001',
    ))->toThrow(ValidationException::class, 'Academic program is unavailable in the active institution.');

    expect(DB::table('admission_applications')->count())->toBe(0)
        ->and(DB::table('tenant_number_allocations')->count())->toBe(0);
});
