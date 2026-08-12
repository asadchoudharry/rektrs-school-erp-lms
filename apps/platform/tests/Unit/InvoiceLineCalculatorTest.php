<?php

use App\Domain\Finance\Support\InvoiceLineCalculator;
use App\Domain\Finance\Support\InvoiceRequestFingerprint;

it('derives every invoice total from scaled quantity and line adjustments', function (): void {
    $result = (new InvoiceLineCalculator)->calculate([
        [
            'line_code' => 'TUITION',
            'unit_amount_minor' => 12_500,
            'quantity_scaled' => 200,
            'discount_minor' => 1_000,
            'tax_minor' => 500,
        ],
        [
            'line_code' => 'LAB',
            'unit_amount_minor' => 2_000,
        ],
    ]);

    expect($result['subtotal_minor'])->toBe(27_000)
        ->and($result['discount_minor'])->toBe(1_000)
        ->and($result['tax_minor'])->toBe(500)
        ->and($result['total_minor'])->toBe(26_500)
        ->and($result['lines'][0]['line_total_minor'])->toBe(24_500)
        ->and($result['lines'][1]['line_total_minor'])->toBe(2_000);
});

it('canonicalizes invoice object keys while preserving line order', function (): void {
    $fingerprint = new InvoiceRequestFingerprint;

    expect($fingerprint->hash([
        'currency' => 'PKR',
        'lines' => [['line_code' => 'A'], ['line_code' => 'B']],
    ]))->toBe($fingerprint->hash([
        'lines' => [['line_code' => 'A'], ['line_code' => 'B']],
        'currency' => 'PKR',
    ]))->not->toBe($fingerprint->hash([
        'currency' => 'PKR',
        'lines' => [['line_code' => 'B'], ['line_code' => 'A']],
    ]));
});

it('rejects fractional minor units and discounts above the derived subtotal', function (): void {
    expect(fn () => (new InvoiceLineCalculator)->calculate([
        ['unit_amount_minor' => 1, 'quantity_scaled' => 1],
    ]))->toThrow(\InvalidArgumentException::class);

    expect(fn () => (new InvoiceLineCalculator)->calculate([
        ['unit_amount_minor' => 100, 'discount_minor' => 101],
    ]))->toThrow(\InvalidArgumentException::class);

    expect(fn () => (new InvoiceLineCalculator)->calculate([
        ['unit_amount_minor' => PHP_INT_MAX, 'quantity_scaled' => 101],
    ]))->toThrow(\InvalidArgumentException::class, 'integer arithmetic boundary');
});
