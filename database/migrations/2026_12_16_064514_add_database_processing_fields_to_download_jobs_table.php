<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_jobs')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table) {
            $table->string('request_fingerprint', 64)->nullable()->index();
            $table->unsignedTinyInteger('retry_attempts')->default(0);
            $table->unsignedTinyInteger('retry_limit')->default(2);
            $table->decimal('progress', 5, 2)->default(0);
            $table->timestamp('analyzing_at')->nullable();
            $table->timestamp('queued_at')->nullable();
            $table->timestamp('downloading_at')->nullable();
            $table->timestamp('processing_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamp('expired_at')->nullable();
            $table->timestamp('file_expires_at')->nullable()->index();
            $table->timestamp('last_heartbeat_at')->nullable();
            $table->index(['request_fingerprint', 'status']);
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('download_jobs')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table) {
            $table->dropIndex(['request_fingerprint', 'status']);
            $table->dropIndex(['file_expires_at']);
            $table->dropIndex(['request_fingerprint']);
            $table->dropColumn([
                'request_fingerprint', 'retry_attempts', 'retry_limit', 'progress',
                'analyzing_at', 'queued_at', 'downloading_at', 'processing_at',
                'cancelled_at', 'expired_at', 'file_expires_at', 'last_heartbeat_at',
            ]);
        });
    }
};
