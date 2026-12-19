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
            $table->index('created_at', 'download_jobs_created_at_index');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->index('created_at', 'payments_created_at_index');
        });

        Schema::table('admin_activity_logs', function (Blueprint $table): void {
            $table->index('created_at', 'admin_activity_logs_created_at_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->dropIndex('download_jobs_created_at_index');
        });

        Schema::table('payments', function (Blueprint $table): void {
            $table->dropIndex('payments_created_at_index');
        });

        Schema::table('admin_activity_logs', function (Blueprint $table): void {
            $table->dropIndex('admin_activity_logs_created_at_index');
        });
    }
};
