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
        Schema::create('tbl_store_settings', function (Blueprint $table) {
            $table->increments('id');
            $table->string('setting_key', 60)->unique();
            $table->string('setting_value', 255)->nullable();
            $table->unsignedInteger('updated_by');
            $table->dateTime('created_at');
            $table->dateTime('updated_at');

            $table->foreign('updated_by')->references('id')->on('tbl_users')->restrictOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_store_settings');
    }
};
