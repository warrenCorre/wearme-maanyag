<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Let the Owner cancel an unpaid sale that has no payment (for example a
     * returned parcel). Rows are kept; only new allowed values and columns are added.
     */
    public function up(): void
    {
        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'unpaid', 'partially_paid', 'cancelled'])->change();
        });

        Schema::table('tbl_unpaid_payments', function (Blueprint $table) {
            $table->enum('status', ['pending', 'settled', 'cancelled'])->change();
            $table->dateTime('cancelled_at')->nullable();
            $table->unsignedInteger('cancelled_by')->nullable();
            $table->string('cancel_reason', 30)->nullable();
            $table->foreign('cancelled_by')->references('id')->on('tbl_users')->restrictOnDelete();
        });
    }

    /**
     * Reverse only while no sale has been cancelled, so no record loses its state.
     */
    public function down(): void
    {
        if (DB::table('tbl_sales_transactions')->where('payment_status', 'cancelled')->exists()) {
            throw new RuntimeException('Cannot remove cancellation while cancelled sales exist.');
        }

        Schema::table('tbl_unpaid_payments', function (Blueprint $table) {
            $table->dropForeign(['cancelled_by']);
            $table->dropColumn(['cancelled_at', 'cancelled_by', 'cancel_reason']);
            $table->enum('status', ['pending', 'settled'])->change();
        });

        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->enum('payment_status', ['paid', 'unpaid', 'partially_paid'])->change();
        });
    }
};
