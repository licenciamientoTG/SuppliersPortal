<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['requisition_items', 'odc_direct_purchase_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                // NULL identifies a historical item whose budget treatment must not change.
                $table->boolean('budget_exempt_non_inventory')->nullable();
                $table->unsignedBigInteger('expense_category_id')->nullable()->change();
                $table->unsignedBigInteger('budget_cedula_id')->nullable()->change();
            });
        }
    }

    public function down(): void
    {
        foreach (['requisition_items', 'odc_direct_purchase_order_items'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table): void {
                $table->dropColumn('budget_exempt_non_inventory');
            });
        }
        // Existing exempt items may have no category; restoring NOT NULL would destroy data.
    }
};
