<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Let the Owner refund items of a paid sale. The sale then holds what the customer kept,
     * and these tables hold what came back. Only new tables and one new allowed status are added.
     */
    public function up(): void
    {
        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'unpaid', 'partially_paid', 'cancelled', 'refunded'])->change();
        });

        Schema::create('tbl_sale_refunds', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('transaction_id');
            $table->decimal('amount', 10, 2);
            $table->string('reason', 30);
            $table->boolean('restocked');
            $table->unsignedInteger('refunded_by');
            $table->dateTime('created_at');

            $table->index('created_at');
            $table->foreign('transaction_id')->references('id')->on('tbl_sales_transactions')->restrictOnDelete();
            $table->foreign('refunded_by')->references('id')->on('tbl_users')->restrictOnDelete();
        });

        Schema::create('tbl_sale_refund_items', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('refund_id');
            $table->unsignedInteger('product_id');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 2);
            $table->decimal('subtotal', 10, 2);

            $table->foreign('refund_id')->references('id')->on('tbl_sale_refunds')->restrictOnDelete();
            $table->foreign('product_id')->references('id')->on('tbl_products')->restrictOnDelete();
        });
    }

    /**
     * Reverse only while nothing has been refunded, so no record is lost.
     */
    public function down(): void
    {
        if (DB::table('tbl_sale_refunds')->exists()) {
            throw new RuntimeException('Cannot remove refunds while refund records exist.');
        }

        Schema::dropIfExists('tbl_sale_refund_items');
        Schema::dropIfExists('tbl_sale_refunds');

        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'unpaid', 'partially_paid', 'cancelled'])->change();
        });
    }
};
