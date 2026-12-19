<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('landing_statistics')) {
            Schema::create('landing_statistics', function (Blueprint $table): void {
                $table->id();
                $table->string('stat_key')->unique();
                $table->string('title');
                $table->string('icon')->default('chart-no-axes-combined');
                $table->string('manual_value')->default('0');
                $table->string('prefix')->nullable();
                $table->string('suffix')->nullable();
                $table->string('source_override')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->boolean('animate')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_enabled', 'sort_order']);
            });
        }

        $now = now();
        foreach ([
            ['stat_key' => 'videos_downloaded', 'title' => 'Videos Downloaded', 'icon' => 'download', 'manual_value' => '5M+', 'prefix' => null, 'suffix' => null, 'sort_order' => 1],
            ['stat_key' => 'active_users', 'title' => 'Active Users', 'icon' => 'users', 'manual_value' => '250K+', 'prefix' => null, 'suffix' => null, 'sort_order' => 2],
            ['stat_key' => 'success_rate', 'title' => 'Success Rate', 'icon' => 'badge-check', 'manual_value' => '99', 'prefix' => null, 'suffix' => '%', 'sort_order' => 3],
            ['stat_key' => 'user_rating', 'title' => 'User Rating', 'icon' => 'star', 'manual_value' => '4.8', 'prefix' => null, 'suffix' => '/5', 'sort_order' => 4],
        ] as $stat) {
            DB::table('landing_statistics')->updateOrInsert(
                ['stat_key' => $stat['stat_key']],
                $stat + ['is_enabled' => true, 'animate' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        foreach ([
            ['trusted_stats_enabled', '1', 'boolean'],
            ['trusted_stats_heading', 'Trusted by millions worldwide', 'string'],
            ['trusted_stats_description', 'Join users worldwide who trust VidDownloader for fast, reliable video downloads.', 'string'],
            ['trusted_stats_mode', 'realtime', 'string'],
            ['trusted_stats_display_order', '1', 'integer'],
            ['trusted_stats_background', '#f7f5ff', 'string'],
            ['trusted_stats_heading_color', '#111936', 'string'],
            ['trusted_stats_description_color', '#68728f', 'string'],
            ['trusted_stats_card_background', '#ffffff', 'string'],
            ['trusted_stats_number_color', '#5b21d6', 'string'],
            ['trusted_stats_card_border_color', '#e5e7f1', 'string'],
            ['trusted_stats_counter_animation', '1', 'boolean'],
            ['trusted_stats_refresh_interval', '60', 'integer'],
            ['trusted_stats_activity_period_days', '30', 'integer'],
            ['trusted_stats_neutral_heading', 'VidDownloader in numbers', 'string'],
        ] as [$key, $value, $type]) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'type' => $type, 'is_public' => false, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        if (! Schema::hasTable('content_restriction_settings')) {
            Schema::create('content_restriction_settings', function (Blueprint $table): void {
                $table->id();
                $table->boolean('enabled')->default(true);
                $table->boolean('block_adult')->default(true);
                $table->boolean('block_explicit')->default(true);
                $table->boolean('block_age_restricted')->default(true);
                $table->boolean('block_private')->default(true);
                $table->boolean('block_prohibited_websites')->default(true);
                $table->boolean('block_prohibited_urls')->default(true);
                $table->boolean('block_unsupported')->default(false);
                $table->boolean('block_keywords')->default(true);
                $table->boolean('block_drm')->default(true);
                $table->boolean('block_live_streams')->default(false);
                $table->boolean('block_playlists')->default(false);
                $table->unsignedSmallInteger('activity_period_days')->default(30);
                $table->string('unclassifiable_policy')->default('allow');
                $table->string('moderation_provider')->nullable();
                $table->timestamps();
            });
            DB::table('content_restriction_settings')->insert(['created_at' => $now, 'updated_at' => $now]);
        }

        if (! Schema::hasTable('restricted_domains')) {
            Schema::create('restricted_domains', function (Blueprint $table): void {
                $table->id();
                $table->string('name');
                $table->string('domain')->unique();
                $table->string('reason')->nullable();
                $table->boolean('include_subdomains')->default(true);
                $table->boolean('is_enabled')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_enabled', 'domain']);
            });
        }

        if (! Schema::hasTable('restricted_video_urls')) {
            Schema::create('restricted_video_urls', function (Blueprint $table): void {
                $table->id();
                $table->text('url');
                // Keep the indexed canonical URL below MySQL's utf8mb4 index limit.
                $table->string('normalized_url', 700)->unique();
                $table->string('source_platform')->nullable();
                $table->string('video_identifier')->nullable();
                $table->string('reason')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_enabled', 'source_platform']);
            });
        }

        if (! Schema::hasTable('restricted_keywords')) {
            Schema::create('restricted_keywords', function (Blueprint $table): void {
                $table->id();
                $table->string('keyword');
                $table->string('match_type')->default('partial');
                $table->string('reason')->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['is_enabled', 'keyword']);
            });
        }

        if (! Schema::hasTable('restriction_activity_logs')) {
            Schema::create('restriction_activity_logs', function (Blueprint $table): void {
                $table->id();
                $table->string('requested_host')->nullable();
                $table->text('requested_url')->nullable();
                $table->string('restriction_type');
                $table->string('reason')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['restriction_type', 'created_at']);
            });
        }

        if (! Schema::hasTable('user_ratings')) {
            Schema::create('user_ratings', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->unsignedTinyInteger('rating');
                $table->text('comment')->nullable();
                $table->boolean('is_published')->default(true);
                $table->timestamps();
                $table->index(['is_published', 'rating']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('user_ratings');
        Schema::dropIfExists('restriction_activity_logs');
        Schema::dropIfExists('restricted_keywords');
        Schema::dropIfExists('restricted_video_urls');
        Schema::dropIfExists('restricted_domains');
        Schema::dropIfExists('content_restriction_settings');
        Schema::dropIfExists('landing_statistics');
    }
};
