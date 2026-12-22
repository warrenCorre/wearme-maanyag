<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Reports the Owner wants to make again: only their options, never figures.
     */
    public function up(): void
    {
        Schema::create('tbl_assistant_saved_reports', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('tbl_users')->cascadeOnDelete();
            $table->string('name', 160);
            $table->json('options');
            $table->timestamps();

            $table->unique(['user_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tbl_assistant_saved_reports');
    }
};
