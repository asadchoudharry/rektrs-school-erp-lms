<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('campuses', function (Blueprint $table): void {
            $table->unique(
                ['tenant_id', 'institution_id', 'id'],
                'cafeteria_campus_scope_unique',
            );
        });

        Schema::create('cafeteria_menus', function (Blueprint $table): void {
            $this->scopeColumns($table);

            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->string('status', 24)->default('active');

            $this->requestColumns($table);

            $table->unique(
                ['tenant_id', 'institution_id', 'campus_id', 'id'],
                'cafeteria_menu_scope_unique',
            );
        });

        Schema::create('cafeteria_menu_items', function (Blueprint $table): void {
            $this->scopeColumns($table);

            $table->uuid('menu_id');
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->unsignedBigInteger('price_minor');
            $table->string('currency', 3);
            $table->string('status', 24)->default('active');

            $this->requestColumns($table);

            $this->menuReference($table, 'cafeteria_item_menu_fk');
        });

        Schema::create('cafeteria_meal_plans', function (Blueprint $table): void {
            $this->scopeColumns($table);

            $table->uuid('menu_id');
            $table->string('name', 180);
            $table->text('description')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedBigInteger('price_minor');
            $table->string('currency', 3);
            $table->string('status', 24)->default('active');

            $this->requestColumns($table);

            $this->menuReference($table, 'cafeteria_plan_menu_fk');
        });

        if (DB::getDriverName() === 'pgsql') {
            foreach ($this->tables() as $table) {
                DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
                DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
                DB::statement(
                    "CREATE POLICY tenant_isolation ON {$table} ".
                    'AS PERMISSIVE FOR ALL '.
                    "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
                    "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
                );
                DB::statement(
                    "ALTER TABLE {$table} ADD CHECK ".
                    "(status IN ('active', 'inactive'))"
                );
            }

            DB::statement(
                'ALTER TABLE cafeteria_menu_items '.
                'ADD CHECK (price_minor >= 0)'
            );

            DB::statement(
                'ALTER TABLE cafeteria_meal_plans '.
                'ADD CHECK (price_minor >= 0 AND ends_on >= starts_on)'
            );
        }
    }

    private function scopeColumns(Blueprint $table): void
    {
        $table->uuid('id')->primary();
        $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
        $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
        $table->uuid('campus_id');

        $table->foreign(
            ['tenant_id', 'institution_id', 'campus_id'],
            $table->getTable().'_campus_fk',
        )->references(
            ['tenant_id', 'institution_id', 'id']
        )->on('campuses')->restrictOnDelete();

        $table->index(['tenant_id', 'institution_id', 'campus_id']);
    }

    private function requestColumns(Blueprint $table): void
    {
        $table->string('request_key', 120);
        $table->string('request_checksum', 64);
        $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
        $table->timestampsTz();
        $table->unique(['tenant_id', 'request_key']);
    }

    private function menuReference(Blueprint $table, string $constraint): void
    {
        $table->foreign(
            ['tenant_id', 'institution_id', 'campus_id', 'menu_id'],
            $constraint,
        )->references(
            ['tenant_id', 'institution_id', 'campus_id', 'id']
        )->on('cafeteria_menus')->restrictOnDelete();
    }

    /** @return list<string> */
    private function tables(): array
    {
        return [
            'cafeteria_menus',
            'cafeteria_menu_items',
            'cafeteria_meal_plans',
        ];
    }

    public function down(): void
    {
        foreach (array_reverse($this->tables()) as $table) {
            Schema::dropIfExists($table);
        }

        Schema::table('campuses', function (Blueprint $table): void {
            $table->dropUnique('cafeteria_campus_scope_unique');
        });
    }
};
