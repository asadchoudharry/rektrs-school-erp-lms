<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('finance_payments', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'finance_payments_tenant_id_unique');
        });

        Schema::table('hostel_fee_payments', function (Blueprint $table): void {
            $table->dropForeign(['finance_payment_id']);
            $table->foreign(['tenant_id', 'finance_payment_id'], 'hostel_fee_payments_tenant_payment_foreign')
                ->references(['tenant_id', 'id'])
                ->on('finance_payments')
                ->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('hostel_fee_payments', function (Blueprint $table): void {
            $table->dropForeign('hostel_fee_payments_tenant_payment_foreign');
            $table->foreign('finance_payment_id')->references('id')->on('finance_payments')->restrictOnDelete();
        });

        Schema::table('finance_payments', function (Blueprint $table): void {
            $table->dropUnique('finance_payments_tenant_id_unique');
        });
    }
};
