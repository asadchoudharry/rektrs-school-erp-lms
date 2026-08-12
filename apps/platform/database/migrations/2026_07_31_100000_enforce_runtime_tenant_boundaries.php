<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('runtime_probe_receipts', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->char('probe_key_hash', 64);
            $table->string('status', 24);
            $table->timestampTz('processed_at');
            $table->timestampsTz();
            $table->unique(['tenant_id', 'probe_key_hash']);
        });

        if (DB::getDriverName() !== 'pgsql') {
            throw new RuntimeException('The production schema requires PostgreSQL.');
        }

        $tables = DB::select(
            <<<'SQL'
                SELECT table_name
                FROM information_schema.columns
                WHERE table_schema = current_schema()
                  AND column_name = 'tenant_id'
                GROUP BY table_name
                ORDER BY table_name
            SQL,
        );

        foreach ($tables as $record) {
            $table = (string) $record->table_name;
            if (! preg_match('/^[a-z][a-z0-9_]*$/', $table)) {
                throw new RuntimeException('Unsafe tenant table identifier detected.');
            }

            DB::statement("ALTER TABLE {$table} ENABLE ROW LEVEL SECURITY");
            DB::statement("ALTER TABLE {$table} FORCE ROW LEVEL SECURITY");

            $policies = DB::table('pg_policies')
                ->whereRaw('schemaname = current_schema()')
                ->where('tablename', $table)
                ->orderBy('policyname')
                ->pluck('policyname');

            foreach ($policies as $policy) {
                DB::statement(sprintf(
                    'DROP POLICY %s ON %s',
                    $this->quoteIdentifier((string) $policy),
                    $this->quoteIdentifier($table),
                ));
            }

            DB::statement(
                "CREATE POLICY tenant_isolation ON {$table} ".
                'AS PERMISSIVE FOR ALL '.
                "USING (tenant_id::text = nullif(current_setting('app.tenant_id', true), '')) ".
                "WITH CHECK (tenant_id::text = nullif(current_setting('app.tenant_id', true), ''))",
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('runtime_probe_receipts');
    }

    private function quoteIdentifier(string $identifier): string
    {
        if (! preg_match('/^[a-z_][a-z0-9_]*$/', $identifier)) {
            throw new RuntimeException('Unsafe PostgreSQL identifier detected.');
        }

        return '"'.$identifier.'"';
    }
};
