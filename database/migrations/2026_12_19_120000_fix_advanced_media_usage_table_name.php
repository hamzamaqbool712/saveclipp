<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('advanced_media_usage') && ! Schema::hasTable('advanced_media_usages')) {
            Schema::rename('advanced_media_usage', 'advanced_media_usages');

            return;
        }

        if (! Schema::hasTable('advanced_media_usages')) {
            Schema::create('advanced_media_usages', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedBigInteger('advanced_media_tool_id');
                $table->foreign('advanced_media_tool_id', 'amus_tool_fk')->references('id')->on('advanced_media_tools')->cascadeOnDelete();
                $table->date('usage_date');
                $table->unsignedInteger('job_count')->default(0);
                $table->unsignedBigInteger('processed_bytes')->default(0);
                $table->timestamps();
                $table->unique(['user_id', 'advanced_media_tool_id', 'usage_date'], 'amus_unique');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('advanced_media_usages') && ! Schema::hasTable('advanced_media_usage')) {
            Schema::rename('advanced_media_usages', 'advanced_media_usage');
        }
    }
};
