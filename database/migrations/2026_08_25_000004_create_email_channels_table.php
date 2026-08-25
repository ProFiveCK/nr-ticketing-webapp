<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_channels', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('host');
            $table->unsignedInteger('port')->default(993);
            $table->string('encryption')->default('ssl');
            $table->string('username');
            $table->text('password')->nullable();
            $table->string('mailbox')->default('INBOX');
            $table->string('processed_mailbox')->nullable();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('help_topic_id')->nullable()->constrained()->nullOnDelete();
            $table->boolean('mark_seen')->default(true);
            $table->boolean('active')->default(true);
            $table->timestamp('last_tested_at')->nullable();
            $table->string('last_test_status')->nullable();
            $table->text('last_test_message')->nullable();
            $table->timestamp('last_polled_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_channels');
    }
};
