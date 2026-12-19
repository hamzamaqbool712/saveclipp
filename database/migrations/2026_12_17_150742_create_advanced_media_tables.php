<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('advanced_media_tools', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('category', 40)->index();
            $table->string('icon', 80)->default('wand-sparkles');
            $table->text('description')->nullable();
            $table->string('operation', 60);
            $table->string('access_mode', 20)->default('registered');
            $table->json('settings_schema')->nullable();
            $table->json('allowed_formats')->nullable();
            $table->json('config')->nullable();
            $table->text('help_text')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->boolean('show_on_landing')->default(true);
            $table->boolean('show_in_download_card')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->unsignedBigInteger('max_file_size')->nullable();
            $table->unsignedInteger('max_duration_seconds')->nullable();
            $table->timestamps();
        });

        Schema::create('advanced_media_device_presets', function (Blueprint $table): void {
            $table->id();
            $table->string('slug')->unique();
            $table->string('name');
            $table->string('icon', 80)->nullable();
            $table->text('description')->nullable();
            $table->json('settings')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('advanced_media_tool_plan', function (Blueprint $table): void {
            $table->unsignedBigInteger('advanced_media_tool_id');
            $table->unsignedBigInteger('plan_id');
            $table->foreign('advanced_media_tool_id', 'amtp_tool_fk')->references('id')->on('advanced_media_tools')->cascadeOnDelete();
            $table->foreign('plan_id', 'amtp_plan_fk')->references('id')->on('plans')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['advanced_media_tool_id', 'plan_id'], 'amtp_unique');
        });

        Schema::create('advanced_media_preset_plan', function (Blueprint $table): void {
            $table->unsignedBigInteger('advanced_media_device_preset_id');
            $table->unsignedBigInteger('plan_id');
            $table->foreign('advanced_media_device_preset_id', 'ampp_preset_fk')->references('id')->on('advanced_media_device_presets')->cascadeOnDelete();
            $table->foreign('plan_id', 'ampp_plan_fk')->references('id')->on('plans')->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['advanced_media_device_preset_id', 'plan_id'], 'ampp_unique');
        });

        Schema::create('advanced_media_jobs', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('advanced_media_tool_id');
            $table->foreign('advanced_media_tool_id', 'amj_tool_fk')->references('id')->on('advanced_media_tools')->restrictOnDelete();
            $table->string('status', 30)->default('queued')->index();
            $table->decimal('progress', 5, 2)->default(0);
            $table->string('stage', 40)->nullable();
            $table->string('original_filename')->nullable();
            $table->string('input_path')->nullable();
            $table->string('output_path')->nullable();
            $table->string('input_format', 20)->nullable();
            $table->string('output_format', 20)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();
            $table->unsignedInteger('duration_seconds')->nullable();
            $table->json('settings')->nullable();
            $table->json('input_metadata')->nullable();
            $table->json('output_metadata')->nullable();
            $table->text('error_message')->nullable();
            $table->string('error_code', 60)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('advanced_media_job_logs', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('advanced_media_job_id');
            $table->foreign('advanced_media_job_id', 'amjl_job_fk')->references('id')->on('advanced_media_jobs')->cascadeOnDelete();
            $table->string('level', 20)->default('info');
            $table->string('stage', 40)->nullable();
            $table->string('message');
            $table->json('context')->nullable();
            $table->timestamps();
        });

        Schema::create('advanced_media_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('advanced_media_tool_id');
            $table->foreign('advanced_media_tool_id', 'amu_tool_fk')->references('id')->on('advanced_media_tools')->cascadeOnDelete();
            $table->date('usage_date');
            $table->unsignedInteger('job_count')->default(0);
            $table->unsignedBigInteger('processed_bytes')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'advanced_media_tool_id', 'usage_date'], 'amu_unique');
        });

        Schema::create('advanced_media_settings', function (Blueprint $table): void {
            $table->id();
            $table->string('key')->unique();
            $table->text('value')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('advanced_media_settings');
        Schema::dropIfExists('advanced_media_usage');
        Schema::dropIfExists('advanced_media_job_logs');
        Schema::dropIfExists('advanced_media_jobs');
        Schema::dropIfExists('advanced_media_preset_plan');
        Schema::dropIfExists('advanced_media_tool_plan');
        Schema::dropIfExists('advanced_media_device_presets');
        Schema::dropIfExists('advanced_media_tools');
    }
};
