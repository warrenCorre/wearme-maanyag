<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tbl_unpaid_payment_entries', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('unpaid_payment_id');
            $table->decimal('amount', 10, 2);
            $table->decimal('balance_after', 10, 2);
            $table->enum('entry_type', ['initial', 'payment', 'legacy']);
            $table->unsignedInteger('recorded_by');
            $table->dateTime('created_at');

            $table->index(['unpaid_payment_id', 'created_at', 'id']);
            $table->foreign('unpaid_payment_id')->references('id')->on('tbl_unpaid_payments')->restrictOnDelete();
            $table->foreign('recorded_by')->references('id')->on('tbl_users')->restrictOnDelete();
        });

        DB::table('tbl_unpaid_payments')
            ->join('tbl_sales_transactions', 'tbl_sales_transactions.id', '=', 'tbl_unpaid_payments.transaction_id')
            ->where('tbl_unpaid_payments.amount_paid', '>', 0)
            ->select([
                'tbl_unpaid_payments.id',
                'tbl_unpaid_payments.amount_paid',
                'tbl_unpaid_payments.balance',
                'tbl_unpaid_payments.payment_date',
                'tbl_unpaid_payments.updated_by',
                'tbl_sales_transactions.transaction_date',
            ])
            ->orderBy('tbl_unpaid_payments.id')
            ->each(function (object $payment): void {
                DB::table('tbl_unpaid_payment_entries')->insert([
                    'unpaid_payment_id' => $payment->id,
                    'amount' => $payment->amount_paid,
                    'balance_after' => $payment->balance,
                    'entry_type' => 'legacy',
                    'recorded_by' => $payment->updated_by,
                    'created_at' => $payment->payment_date ?? $payment->transaction_date,
                ]);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('tbl_unpaid_payment_entries')->exists()) {
            throw new RuntimeException('Cannot remove payment history while entries exist.');
        }

        Schema::dropIfExists('tbl_unpaid_payment_entries');
    }
};
