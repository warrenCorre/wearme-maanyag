<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Each recording form carries its own key, so the same form sent twice cannot make two sales.
     * Sales recorded before this keep an empty key.
     */
    public function up(): void
    {
        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->uuid('form_key')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('tbl_sales_transactions', function (Blueprint $table) {
            $table->dropUnique(['form_key']);
            $table->dropColumn('form_key');
        });
    }
};
