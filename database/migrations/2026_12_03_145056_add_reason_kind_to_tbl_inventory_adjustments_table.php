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
        Schema::table('tbl_inventory_adjustments', function (Blueprint $table) {
            $table->string('reason_kind', 20)->default('other')->after('reason');
        });

        DB::table('tbl_inventory_adjustments')
            ->where('direction', 'decrease')
            ->where('reason', 'like', 'Damaged item: %')
            ->update(['reason_kind' => 'damaged']);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('tbl_inventory_adjustments')->exists()) {
            throw new RuntimeException('Cannot remove adjustment classifications while history exists.');
        }

        Schema::table('tbl_inventory_adjustments', function (Blueprint $table) {
            $table->dropColumn('reason_kind');
        });
    }
};
