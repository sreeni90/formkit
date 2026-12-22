<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('slug', 80)->unique();
            $table->string('title', 200);
            $table->string('state', 10)->default('draft'); // draft, live, closed
            $table->json('draft_json');
            // Points at form_versions.id; kept without a foreign key to avoid a cycle.
            $table->unsignedBigInteger('active_version_id')->nullable()->index();
            $table->foreignId('notify_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('embed_origins')->nullable();
            $table->unsignedSmallInteger('retention_days')->nullable();
            $table->text('thank_you')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['workspace_id', 'state']);
        });

        Schema::create('form_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version_no');
            $table->json('schema_json');
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at');
            $table->unique(['form_id', 'version_no']);
        });

        Schema::create('submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained()->cascadeOnDelete();
            $table->foreignId('form_version_id')->constrained()->cascadeOnDelete();
            $table->char('request_key', 32);
            $table->string('receipt', 20)->unique();
            $table->timestamp('received_at');
            $table->unique(['form_id', 'request_key']);
            $table->index(['form_id', 'received_at']);
            $table->index(['form_version_id', 'received_at']);
        });

        Schema::create('submission_values', function (Blueprint $table) {
            $table->id();
            $table->foreignId('submission_id')->constrained()->cascadeOnDelete();
            $table->string('field_key', 48);
            $table->json('value_json');
            $table->unique(['submission_id', 'field_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('submission_values');
        Schema::dropIfExists('submissions');
        Schema::dropIfExists('form_versions');
        Schema::dropIfExists('forms');
    }
};
