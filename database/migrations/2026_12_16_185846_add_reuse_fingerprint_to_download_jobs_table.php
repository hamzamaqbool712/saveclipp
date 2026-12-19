<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_jobs') || Schema::hasColumn('download_jobs', 'reuse_fingerprint')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->string('reuse_fingerprint', 64)->nullable()->after('request_fingerprint')->index();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('download_jobs') && Schema::hasColumn('download_jobs', 'reuse_fingerprint')) {
            Schema::table('download_jobs', function (Blueprint $table): void {
                $table->dropColumn('reuse_fingerprint');
            });
        }
    }
};
