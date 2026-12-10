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
        Schema::create('tbl_assistant_conversations', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id');
            $table->foreign('user_id')->references('id')->on('tbl_users')->cascadeOnDelete();
            $table->string('title', 80);
            $table->json('chat_memory')->nullable();
            $table->dateTime('last_message_at');
            $table->timestamps();

            $table->index(['user_id', 'last_message_at']);
        });

        Schema::create('tbl_assistant_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assistant_conversation_id')->constrained('tbl_assistant_conversations')->cascadeOnDelete();
            $table->string('role', 10);
            $table->text('body');
            $table->string('status', 20)->nullable();
            $table->string('mood', 20)->nullable();
            $table->json('sources')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('tbl_assistant_messages');
        Schema::dropIfExists('tbl_assistant_conversations');
    }
};
