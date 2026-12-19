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
        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->index(['source_platform', 'status', 'completed_at'], 'download_jobs_history_platform_status_completed_index');
            $table->index(['status', 'completed_at'], 'download_jobs_history_status_completed_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->dropIndex('download_jobs_history_platform_status_completed_index');
            $table->dropIndex('download_jobs_history_status_completed_index');
        });
    }
};
