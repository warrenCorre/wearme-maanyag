<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Keep the file button of a reply, so a reopened chat still has it.
     */
    public function up(): void
    {
        Schema::table('tbl_assistant_messages', function (Blueprint $table): void {
            $table->json('download')->nullable()->after('sources');
        });
    }

    public function down(): void
    {
        Schema::table('tbl_assistant_messages', function (Blueprint $table): void {
            $table->dropColumn('download');
        });
    }
};
