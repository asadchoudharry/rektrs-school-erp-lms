<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->tables() as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->dropUnique(['tenant_id', 'request_key']);
                $table->unique(
                    ['tenant_id', 'institution_id', 'campus_id', 'request_key'],
                    $name.'_campus_request_unique',
                );
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables() as $name) {
            Schema::table($name, function (Blueprint $table) use ($name): void {
                $table->unique(['tenant_id', 'request_key']);
                $table->dropUnique($name.'_campus_request_unique');
            });
        }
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
};
