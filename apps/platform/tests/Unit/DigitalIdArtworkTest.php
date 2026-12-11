<?php

use App\Domain\Documents\DigitalIdPdfRenderer;

it('renders distinct approved artwork palettes without changing the card QR geometry', function (): void {
    $renderer = new DigitalIdPdfRenderer;
    $qr = 'rektrs-id:v1:'.str_repeat('a', 64);
    $blue = $renderer->render('Synthetic Student', 'S-001', 'student', '2027-12-08', $qr);
    $green = $renderer->render('Synthetic Student', 'S-001', 'student', '2027-12-08', $qr, 'preskool-green');
    $navy = $renderer->render('Synthetic Student', 'S-001', 'student', '2027-12-08', $qr, 'preskool-navy');

    expect($blue)->toContain('0.24 0.48 0.85 rg')
        ->and($green)->toContain('0.10 0.45 0.30 rg')
        ->and($navy)->toContain('0.13 0.23 0.40 rg')
        ->and($green)->not->toBe($blue)
        ->and($navy)->not->toBe($green)
        ->and(explode('endstream', explode("0 0 0 rg\n", $green)[1])[0])->toBe(explode('endstream', explode("0 0 0 rg\n", $blue)[1])[0]);
});

it('rejects unknown artwork instead of interpolating arbitrary PDF commands', function (): void {
    expect(fn () => (new DigitalIdPdfRenderer)->render('Synthetic', 'S-001', 'staff', '2027-12-08', 'rektrs-id:v1:'.str_repeat('a', 64), 'custom-command'))->toThrow(InvalidArgumentException::class);
});

it('matches the PreSkool card preview hierarchy and 340px preview width in PDF points', function (): void {
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Janet Daniel',
        'AD9892434',
        'student',
        '2027-03-31',
        'rektrs-id:v1:'.str_repeat('a', 64),
        'preskool-blue',
        'PreSkool International',
        'Student · Class III-A',
    );

    expect($pdf)->toContain('/MediaBox [0 0 340 500]')
        ->and($pdf)->toContain('PreSkool International')
        ->and($pdf)->toContain('DIGITAL ID CARD')
        ->and($pdf)->toContain('Janet Daniel')
        ->and($pdf)->toContain('Student')
        ->and($pdf)->toContain('Adm No')
        ->and($pdf)->toContain('AD9892434')
        ->and($pdf)->toContain('Valid Till')
        ->and($pdf)->toContain('Scan to verify')
        ->and($pdf)->toContain('222 42 88 88 re f');
});

it('renders staff identity hierarchy with department subtitle and employee ID label', function (): void {
    $pdf = (new DigitalIdPdfRenderer)->render(
        'Synthetic Employee',
        'E-001',
        'staff',
        '2027-12-31',
        'rektrs-id:v1:'.str_repeat('b', 64),
        'preskool-navy',
        'Rektrs School',
        'Teacher · Science',
    );

    expect($pdf)->toContain('Rektrs School')
        ->and($pdf)->toContain('Synthetic Employee')
        ->and($pdf)->toContain('Employee ID')
        ->and($pdf)->toContain('E-001')
        ->and($pdf)->toContain('Teacher');
});
