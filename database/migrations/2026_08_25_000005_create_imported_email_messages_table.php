<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('imported_email_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('email_channel_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ticket_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_uid');
            $table->string('message_id')->nullable();
            $table->string('action')->default('created');
            $table->string('subject')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->timestamps();
            $table->unique(['email_channel_id', 'provider_uid']);
            $table->index(['email_channel_id', 'message_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('imported_email_messages');
    }
};
