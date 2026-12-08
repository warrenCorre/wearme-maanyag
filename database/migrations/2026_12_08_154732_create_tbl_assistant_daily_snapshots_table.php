<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('tbl_assistant_daily_snapshots', function (Blueprint $table) {
            $table->id();
            $table->date('snapshot_date')->unique();
            $table->unsignedInteger('sales_transaction_count')->nullable();
            $table->decimal('sales_total', 12, 2)->nullable();
            $table->string('sales_accuracy', 20)->default('unavailable');
            $table->unsignedInteger('inventory_product_count')->nullable();
            $table->unsignedInteger('inventory_total_units')->nullable();
            $table->decimal('inventory_stock_value', 14, 2)->nullable();
            $table->string('inventory_accuracy', 20)->default('unavailable');
            $table->unsignedInteger('unpaid_pending_count')->nullable();
            $table->decimal('unpaid_outstanding_balance', 12, 2)->nullable();
            $table->dateTime('unpaid_observed_at')->nullable();
            $table->string('unpaid_accuracy', 20)->default('unavailable');
            $table->string('status', 20)->default('final');
            $table->char('content_hash', 64)->nullable();
            $table->string('origin', 20)->default('scheduled');
            $table->string('stale_reason', 255)->nullable();
            $table->dateTime('stale_detected_at')->nullable();
            $table->unsignedInteger('repair_count')->default(0);
            $table->dateTime('last_repaired_at')->nullable();
            $table->dateTime('captured_at');
            $table->dateTime('verified_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'snapshot_date']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_assistant_daily_snapshots');
    }
};
