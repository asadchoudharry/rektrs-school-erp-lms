<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cafeteria_orders', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('institution_id')->constrained()->cascadeOnDelete();
            $table->uuid('campus_id');
            $table->foreign(['tenant_id', 'institution_id', 'campus_id'], 'cafeteria_order_campus_fk')
                ->references(['tenant_id', 'institution_id', 'id'])
                ->on('campuses')
                ->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('family_account_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('menu_id')->constrained('cafeteria_menus')->restrictOnDelete();
            $table->foreignUuid('finance_document_id')->constrained()->restrictOnDelete();
            $table->string('currency', 3);
            $table->unsignedBigInteger('total_minor');
            $table->string('status', 24)->default('placed');
            $table->string('request_key_hash', 64);
            $table->string('request_fingerprint', 64);
            $table->foreignUuid('created_by')->constrained('users')->restrictOnDelete();
            $table->timestampsTz();
            $table->unique(
                ['tenant_id', 'institution_id', 'campus_id', 'request_key_hash'],
                'cafeteria_order_request_unique',
            );
            $table->index(['tenant_id', 'institution_id', 'campus_id', 'status']);
        });

        Schema::create('cafeteria_order_lines', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cafeteria_order_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('menu_item_id')->constrained('cafeteria_menu_items')->restrictOnDelete();
            $table->string('item_name', 180);
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('unit_price_minor');
            $table->unsignedBigInteger('line_total_minor');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'cafeteria_order_id', 'menu_item_id']);
        });

        Schema::create('cafeteria_food_service_events', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('cafeteria_order_id')->constrained()->restrictOnDelete();
            $table->foreignUuid('student_id')->constrained()->restrictOnDelete();
            $table->string('event_type', 24);
            $table->string('event_key_hash', 64);
            $table->string('request_fingerprint', 64);
            $table->string('reason_code', 80)->nullable();
            $table->foreignUuid('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('served_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'event_key_hash'], 'cafeteria_service_event_key_unique');
            $table->unique(
                ['tenant_id', 'cafeteria_order_id', 'event_type'],
                'cafeteria_service_event_order_type_unique',
            );
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('Cafeteria order ledger requires PostgreSQL.');
        }

        foreach (['cafeteria_orders', 'cafeteria_order_lines', 'cafeteria_food_service_events'] as $table) {
            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");
            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table} AS PERMISSIVE FOR ALL "
                ."USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) "
                ."WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
            );
        }

        DB::statement("ALTER TABLE cafeteria_orders ADD CHECK (status IN ('placed', 'served'))");
        DB::statement("ALTER TABLE cafeteria_food_service_events ADD CHECK (event_type IN ('served', 'reversed'))");
        DB::statement('ALTER TABLE cafeteria_order_lines ADD CHECK (quantity > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('cafeteria_food_service_events');
        Schema::dropIfExists('cafeteria_order_lines');
        Schema::dropIfExists('cafeteria_orders');
    }
};
