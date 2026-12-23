<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files sent with a response. Stored under a random private name; the
        // answer itself keeps the name, size and type for display and export.
        Schema::create('submission_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('field_key', 48);
            $table->string('disk_path', 191)->unique();
            $table->string('original_name');
            $table->string('mime_type', 100);
            $table->unsignedBigInteger('size');
            $table->char('sha256', 64);
            $table->string('state', 20)->default('quarantined'); // quarantined, clean
            $table->timestamp('created_at')->nullable();
            $table->unique(['submission_id', 'field_key']);
            $table->index(['workspace_id', 'size']);
        });

        Schema::create('form_webhooks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->string('url', 500);
            $table->text('secret'); // encrypted with the app key
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_success_at')->nullable();
            $table->timestamp('last_failure_at')->nullable();
            $table->timestamps();
        });

        // One row per endpoint and event. The payload is rebuilt from the
        // response at each attempt and never stored here.
        Schema::create('webhook_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('form_webhook_id')->constrained()->cascadeOnDelete();
            $table->foreignId('submission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 40); // response.created, ping
            $table->string('event_key', 191)->unique();
            $table->string('state', 20)->default('pending'); // pending, sending, sent, failed, cancelled
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamp('next_try_at')->nullable();
            $table->timestamp('lease_until')->nullable();
            $table->unsignedSmallInteger('response_status')->nullable();
            $table->string('last_error', 120)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
            $table->index(['state', 'next_try_at']);
            $table->index(['form_webhook_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('form_webhooks');
        Schema::dropIfExists('submission_files');
    }
};
