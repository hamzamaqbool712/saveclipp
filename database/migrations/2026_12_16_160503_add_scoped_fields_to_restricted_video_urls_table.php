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
        if (! Schema::hasTable('restricted_video_urls')) {
            return;
        }

        Schema::table('restricted_video_urls', function (Blueprint $table): void {
            $table->string('scope', 30)->default('video')->after('normalized_url');
            $table->string('creator_identifier')->nullable()->after('video_identifier');
            $table->timestamp('restriction_expires_at')->nullable()->after('is_enabled');
            $table->index(['is_enabled', 'scope', 'creator_identifier'], 'restricted_video_scope_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasTable('restricted_video_urls')) {
            return;
        }

        Schema::table('restricted_video_urls', function (Blueprint $table): void {
            $table->dropIndex('restricted_video_scope_idx');
            $table->dropColumn(['scope', 'creator_identifier', 'restriction_expires_at']);
        });
    }
};
