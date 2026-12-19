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
        if (! Schema::hasTable('download_jobs')) {
            return;
        }

        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->string('moderation_status', 30)->default('not_reviewed')->after('status')->index();
            $table->string('moderation_reason')->nullable()->after('moderation_status');
            $table->text('moderation_notes')->nullable()->after('moderation_reason');
            $table->string('moderation_scope', 30)->nullable()->after('moderation_notes');
            $table->timestamp('moderation_expires_at')->nullable()->after('moderation_scope');
            $table->foreignId('moderated_by')->nullable()->after('moderation_expires_at')->constrained('users')->nullOnDelete();
            $table->timestamp('moderated_at')->nullable()->after('moderated_by');
            $table->string('moderation_restriction_type', 30)->nullable()->after('moderated_at');
            $table->unsignedBigInteger('moderation_restriction_id')->nullable()->after('moderation_restriction_type');
            $table->index(['moderation_restriction_type', 'moderation_restriction_id'], 'download_jobs_moderation_restriction_idx');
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
            $table->dropForeign(['moderated_by']);
            $table->dropIndex('download_jobs_moderation_restriction_idx');
            $table->dropColumn([
                'moderation_status', 'moderation_reason', 'moderation_notes', 'moderation_scope',
                'moderation_expires_at', 'moderated_by', 'moderated_at', 'moderation_restriction_type',
                'moderation_restriction_id',
            ]);
        });
    }
};
