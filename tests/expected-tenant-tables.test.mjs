import assert from "node:assert/strict";
import { execFileSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import test from "node:test";
import { tenantTablesIn as tenantTablesFromMigration } from "../scripts/tenant-table-inventory.mjs";

test("direct tenant columns are discovered while global and index-only tables are excluded", () => {
  const source = `
    Schema::create('owned', function (Blueprint $table): void {
        $table->foreignUuid('tenant_id')->constrained();
    });
    Schema::create('global_catalog', function (Blueprint $table): void {
        $table->uuid('id');
        $table->index(['tenant_id']);
    });
    Schema::create('self_service_onboarding_requests', function (Blueprint $table): void {
        $table->foreignUuid('tenant_id');
    });
  `;
  assert.deepEqual(tenantTablesFromMigration(source), ["owned"]);
});

test("literal foreach declarations resolve all created tenant table names", () => {
  const source = `
    foreach (['second', 'first'] as $name) {
        Schema::create($name, function (Blueprint $blueprint) use ($name): void {
            $blueprint->uuid('tenant_id');
        });
    }
  `;
  assert.deepEqual(tenantTablesFromMigration(source), ["first", "second"]);
});

test("local Blueprint helpers resolve columns without treating mere references as ownership", () => {
  const source = `
    Schema::create('owned', function (Blueprint $table): void {
        $this->scopeColumns($table);
    });
    Schema::create('index_only', function (Blueprint $table): void {
        $this->requestColumns($table);
    });

    private function scopeColumns(Blueprint $blueprint): void
    {
        $this->tenantColumn($blueprint);
    }

    private function tenantColumn(Blueprint $schema): void
    {
        $schema->foreignUuid('tenant_id')->constrained();
    }

    private function requestColumns(Blueprint $table): void
    {
        $table->unique(['tenant_id', 'request_key']);
    }
  `;
  assert.deepEqual(tenantTablesFromMigration(source), ["owned"]);
});

test("a dynamic table name without a literal source list fails closed", () => {
  const source = `
    foreach ($this->tables() as $name) {
        Schema::create($name, function (Blueprint $table): void {
            $table->uuid('tenant_id');
        });
    }
  `;
  assert.throws(
    () => tenantTablesFromMigration(source, "dynamic.php"),
    /dynamic\.php: unresolved Schema::create table variable/,
  );
});

test("an unfamiliar create expression is rejected instead of disappearing from the manifest", () => {
  const source = `
    Schema::create($this->name(), function (Blueprint $table): void {
        $table->uuid('tenant_id');
    });
  `;
  assert.throws(() => tenantTablesFromMigration(source), /unsupported Schema::create declaration/);
});

test("unresolved Blueprint helpers fail closed", () => {
  const source = `
    Schema::create('owned', function (Blueprint $table): void {
        $this->unknownScope($table);
    });
  `;
  assert.throws(() => tenantTablesFromMigration(source), /unresolved Blueprint helper unknownScope/);
});

test("the repository manifest includes helper- and loop-created tables without losing accreditation", () => {
  const cli = fileURLToPath(new URL("../scripts/expected-tenant-tables.mjs", import.meta.url));
  const tables = execFileSync("node", [cli], { encoding: "utf8" }).trim().split("\n");
  const expected = [
    "accreditation_evidence_items",
    "accreditation_evidence_events",
    "cafeteria_menus",
    "cafeteria_menu_items",
    "cafeteria_meal_plans",
    "question_bank_items",
    "question_bank_blueprints",
    "question_bank_assemblies",
    "question_bank_item_results",
    "sports",
    "teams",
    "team_memberships",
    "student_digital_id_print_batches",
    "staff_digital_id_print_batches",
  ];
  for (const table of expected) assert.ok(tables.includes(table), table);
  assert.equal(new Set(tables).size, tables.length);
  assert.deepEqual(tables, [...tables].sort());
  assert.ok(!tables.includes("self_service_onboarding_requests"));
});

test("double-quoted static names and tenant columns remain supported", () => {
  const source = `
    Schema::create("direct_owned", function (Blueprint $table): void {
        $table->uuid("tenant_id");
    });
    foreach (["loop_owned", 'second_owned'] as $name) {
        Schema::create($name, function (Blueprint $table): void {
            $this->scope($table);
        });
    }
    private function scope(Blueprint $table): void {
        $table->foreignUuid("tenant_id");
    }
  `;
  assert.deepEqual(tenantTablesFromMigration(source), ["direct_owned", "loop_owned", "second_owned"]);
});

test("recursive Blueprint helper chains fail closed", () => {
  const source = `
    Schema::create('owned', function (Blueprint $table): void {
        $this->scope($table);
    });
    private function scope(Blueprint $table): void {
        $this->scope($table);
    }
  `;
  assert.throws(() => tenantTablesFromMigration(source), /recursive Blueprint helper scope/);
});
