<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

/** @return array<string, mixed> */
function acceptanceOperationsMetrics(): array
{
    $sql = file_get_contents(dirname(__DIR__).'/Fixtures/acceptance-operations.sql');
    expect($sql)->toBeString();
    $row = DB::selectOne((string) $sql);
    expect($row)->not->toBeNull();

    return json_decode((string) array_values((array) $row)[0], true, 512, JSON_THROW_ON_ERROR);
}

it('reconciles populated inventory and detects stock drift without leaking tenant rows', function (): void {
    $a = runtimeTenantContext('a1-operations-a');
    $item = (string) Str::uuid7();
    DB::table('inventory_items')->insert([
        'id' => $item,
        'tenant_id' => $a['tenant_id'],
        'institution_id' => $a['institution_id'],
        'campus_id' => $a['campus_id'],
        'item_code' => 'A1-STOCK',
        'name' => 'Synthetic stock',
        'unit_code' => 'EA',
        'store_code' => 'MAIN',
        'quantity_on_hand' => 7,
        'reorder_level' => 2,
        'unit_cost_minor' => 100,
    ]);
    foreach ([['receipt', 10, 10], ['issue', 3, 7]] as [$type, $quantity, $balance]) {
        DB::table('inventory_movements')->insert([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $a['tenant_id'],
            'inventory_item_id' => $item,
            'movement_key' => 'a1-stock-'.$type,
            'movement_type' => $type,
            'quantity' => $quantity,
            'balance_after' => $balance,
            'purpose_code' => 'synthetic',
            'evidence_checksum' => hash('sha256', $type),
            'posted_by' => $a['actor']->getKey(),
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    expect(acceptanceOperationsMetrics())->toMatchArray([
        'inventory_items' => 1,
        'inventory_movements' => 2,
        'stock_errors' => 0,
        'stock_by_unit' => ['EA' => ['quantity' => '7', 'net_movement' => '7']],
    ]);

    $b = runtimeTenantContext('a1-operations-b');
    expect(acceptanceOperationsMetrics())->toMatchArray([
        'inventory_items' => 0,
        'inventory_movements' => 0,
        'employees' => 0,
        'library_items' => 0,
        'approved_payroll_runs' => 0,
    ]);
    expect(DB::table('inventory_items')->where('id', $item)->update(['quantity_on_hand' => 99]))->toBe(0);

    activateTestTenantContext($a);
    expect(acceptanceOperationsMetrics()['stock_errors'])->toBe(0);
    DB::table('inventory_items')->where('id', $item)->update(['quantity_on_hand' => 8]);
    expect(acceptanceOperationsMetrics()['stock_errors'])->toBe(1);
    activateTestTenantContext($b);
    expect(acceptanceOperationsMetrics()['stock_errors'])->toBe(0);
});
