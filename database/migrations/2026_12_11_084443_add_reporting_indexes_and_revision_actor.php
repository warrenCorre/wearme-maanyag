<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Indexes for the date and status filters used by the dashboard, reports, lists
     * and Maanyag, plus who made each product revision. Additive only.
     */
    public function up(): void
    {
        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->index('transaction_date');
            $table->index(['payment_status', 'transaction_date']);
        });

        Schema::table('tbl_products', function (Blueprint $table) {
            $table->index(['status', 'deleted_at']);
            $table->index('collection_date');
        });

        Schema::table('tbl_unpaid_payments', function (Blueprint $table) {
            $table->index('status');
        });

        Schema::table('product_inventory_revisions', function (Blueprint $table) {
            $table->unsignedInteger('changed_by')->nullable()->after('available');
        });
    }

    public function down(): void
    {
        Schema::table('product_inventory_revisions', function (Blueprint $table) {
            $table->dropColumn('changed_by');
        });

        Schema::table('tbl_unpaid_payments', function (Blueprint $table) {
            $table->dropIndex(['status']);
        });

        Schema::table('tbl_products', function (Blueprint $table) {
            $table->dropIndex(['status', 'deleted_at']);
            $table->dropIndex(['collection_date']);
        });

        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->dropIndex(['transaction_date']);
            $table->dropIndex(['payment_status', 'transaction_date']);
        });
    }
};
