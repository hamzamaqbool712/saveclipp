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
        Schema::create('advanced_media_batches', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique('amb_uuid_unique');
            $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'amb_user_fk')->nullOnDelete();
            $table->enum('status', ['draft', 'analyzing', 'ready', 'queued', 'processing', 'completed', 'partial', 'failed', 'cancelled'])->default('draft');
            $table->unsignedSmallInteger('total_items')->default(0);
            $table->unsignedSmallInteger('completed_items')->default(0);
            $table->unsignedSmallInteger('failed_items')->default(0);
            $table->decimal('progress', 5, 2)->default(0);
            $table->json('common_settings')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('advanced_media_batch_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('advanced_media_batch_id')->constrained('advanced_media_batches', 'id', 'ambi_batch_fk')->cascadeOnDelete();
            $table->string('source_url', 2048);
            $table->string('normalized_url', 2048);
            $table->string('fingerprint', 64);
            $table->string('platform', 80)->nullable();
            $table->string('title', 500)->nullable();
            $table->string('thumbnail_url', 2048)->nullable();
            $table->unsignedInteger('duration')->nullable();
            $table->json('metadata')->nullable();
            $table->string('selected_format', 20)->nullable();
            $table->string('selected_format_id', 120)->nullable();
            $table->string('selected_quality', 120)->nullable();
            $table->foreignId('download_job_id')->nullable()->constrained('download_jobs', 'id', 'ambi_download_fk')->nullOnDelete();
            $table->enum('status', ['pending', 'analyzing', 'ready', 'queued', 'processing', 'completed', 'failed', 'cancelled', 'removed'])->default('pending');
            $table->decimal('progress', 5, 2)->default(0);
            $table->text('error_message')->nullable();
            $table->timestamps();
            $table->unique(['advanced_media_batch_id', 'fingerprint'], 'ambi_batch_fingerprint_unique');
            $table->index(['download_job_id', 'status'], 'ambi_job_status_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('advanced_media_batch_items');
        Schema::dropIfExists('advanced_media_batches');
    }
};
