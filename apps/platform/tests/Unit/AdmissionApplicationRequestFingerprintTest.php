<?php

use App\Domain\Admissions\Support\AdmissionApplicationRequestFingerprint;

it('creates the same admission fingerprint for equivalent key ordering', function (): void {
    $fingerprint = new AdmissionApplicationRequestFingerprint;
    $first = [
        'number_sequence_id' => '0198d018-9000-7000-8000-000000000001',
        'period_key' => '2026-27',
        'applicant_name' => 'Areeba Zahid',
        'document_checklist' => [
            ['code' => 'BIRTH', 'status' => 'verified'],
        ],
    ];
    $second = [
        'document_checklist' => [
            ['status' => 'verified', 'code' => 'BIRTH'],
        ],
        'applicant_name' => 'Areeba Zahid',
        'period_key' => '2026-27',
        'number_sequence_id' => '0198d018-9000-7000-8000-000000000001',
    ];

    expect($fingerprint->hash($first))->toBe($fingerprint->hash($second));
});

it('changes the admission fingerprint when replay payload drifts', function (): void {
    $fingerprint = new AdmissionApplicationRequestFingerprint;
    $input = [
        'number_sequence_id' => '0198d018-9000-7000-8000-000000000001',
        'period_key' => '2026-27',
        'applicant_name' => 'Areeba Zahid',
        'guardian_phone' => '+92 300 0000000',
    ];
    $changed = [...$input, 'guardian_phone' => '+92 300 0000001'];

    expect($fingerprint->hash($input))->not->toBe($fingerprint->hash($changed));
});
