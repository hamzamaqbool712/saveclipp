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
        if (! Schema::hasTable('download_jobs') || ! Schema::hasColumn('download_jobs', 'reuse_fingerprint')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->index(['reuse_fingerprint', 'status', 'id'], 'download_jobs_reuse_status_id_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('download_jobs')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->dropIndex('download_jobs_reuse_status_id_index');
        });
    }
};
