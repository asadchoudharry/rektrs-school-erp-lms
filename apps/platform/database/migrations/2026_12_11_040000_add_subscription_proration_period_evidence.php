<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_change_requests', function (Blueprint $table): void {
            $table->char('request_intent_checksum', 64)->nullable()->after('request_checksum');
            $table->timestampTz('proration_period_starts_at')->nullable()->after('request_intent_checksum');
            $table->timestampTz('proration_period_ends_at')->nullable()->after('proration_period_starts_at');
            $table->timestampTz('proration_calculated_at')->nullable()->after('proration_period_ends_at');
            $table->string('proration_anchor_source', 24)->nullable()->after('proration_calculated_at');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_change_requests', function (Blueprint $table): void {
            $table->dropColumn([
                'request_intent_checksum',
                'proration_period_starts_at',
                'proration_period_ends_at',
                'proration_calculated_at',
                'proration_anchor_source',
            ]);
        });
    }
};
