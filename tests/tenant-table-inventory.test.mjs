import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { tenantTablesIn } from '../scripts/tenant-table-inventory.mjs';

test('inventory includes tenant tables declared in literal loops and Blueprint helpers', () => {
  for (const migration of [
    '2026_12_03_180000_create_cafeteria_catalog',
    '2026_12_03_180200_create_sports_registers',
    '2026_12_05_130000_create_question_bank',
    '2026_12_06_140000_create_digital_id_print_batches',
  ]) {
    const source = readFileSync(new URL(`../apps/platform/database/migrations/${migration}.php`, import.meta.url), 'utf8');
    assert.ok(tenantTablesIn(source).length >= 2, migration);
  }
  const inventory = execFileSync(process.execPath, ['scripts/expected-tenant-tables.mjs'], {
    cwd: new URL('../', import.meta.url), encoding: 'utf8',
  }).trim().split('\n');
  for (const table of ['cafeteria_menus','cafeteria_menu_items','cafeteria_meal_plans',
    'sports','teams','team_memberships','question_bank_items','question_bank_blueprints',
    'question_bank_assemblies','question_bank_item_results',
    'student_digital_id_print_batches','staff_digital_id_print_batches']) {
    assert.ok(inventory.includes(table), table);
  }
  assert.ok(!inventory.includes('self_service_onboarding_requests'));
  assert.equal(new Set(inventory).size, inventory.length);
});

test('inventory does not confuse unrelated literals or global tables with looped tenant declarations', () => {
  const source = `
    Schema::create('global_table', function (Blueprint $table): void {
      $table->uuid('id');
    });
    foreach (['tenant_one', 'tenant_two'] as $name) {
      Schema::create($name, function (Blueprint $table): void {
        $table->uuid('tenant_id');
      });
    }
    foreach (['unrelated_one', 'unrelated_two'] as $name) { echo $name; }
  `;
  assert.deepEqual(tenantTablesIn(source), ['tenant_one', 'tenant_two']);
});

test('inventory follows same-migration Blueprint helpers without promoting unrelated helpers', () => {
  const source = `
return new class {
    private function tenantColumns(Blueprint $table): void {
        $table->uuid('tenant_id');
    }
    private function unrelatedColumns(Blueprint $table): void {
        $table->string('label');
    }
    public function up(): void {
        Schema::create('helper_owned', function (Blueprint $table): void {
            $this->tenantColumns($table);
        });
        Schema::create('not_tenant_owned', function (Blueprint $table): void {
            $this->unrelatedColumns($table);
        });
    }
};
  `;
  assert.deepEqual(tenantTablesIn(source), ['helper_owned']);
});
