<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_experience_features')) {
            Schema::create('download_experience_features', function (Blueprint $table): void {
                $table->id();
                $table->string('key')->unique();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('kind', 30)->default('feature')->index();
                $table->string('target_value', 80)->nullable();
                $table->boolean('is_enabled')->default(true);
                $table->string('access_mode', 30)->default('everyone')->index();
                $table->string('display_label')->nullable();
                $table->unsignedInteger('display_order')->default(0);
                $table->string('upgrade_message')->nullable();
                $table->boolean('show_lock_icon')->default(true);
                $table->boolean('show_premium_icon')->default(false);
                $table->timestamps();
                $table->index(['kind', 'target_value', 'is_enabled']);
            });
        }

        if (Schema::hasTable('download_experience_feature_plan') && DB::table('download_experience_feature_plan')->count() === 0) {
            Schema::drop('download_experience_feature_plan');
        }

        if (! Schema::hasTable('download_experience_feature_plan')) {
            Schema::create('download_experience_feature_plan', function (Blueprint $table): void {
                $table->unsignedBigInteger('download_experience_feature_id');
                $table->unsignedBigInteger('plan_id');
                $table->timestamps();
                $table->primary(['download_experience_feature_id', 'plan_id']);
                $table->foreign('download_experience_feature_id', 'download_feature_plan_feature_fk')->references('id')->on('download_experience_features')->cascadeOnDelete();
                $table->foreign('plan_id', 'download_feature_plan_plan_fk')->references('id')->on('plans')->cascadeOnDelete();
            });
        }

        $now = now();
        $features = [
            ['key' => 'format.mp4', 'name' => 'MP4 video', 'description' => 'Video output in the MP4 container.', 'kind' => 'format', 'target_value' => 'mp4', 'access_mode' => 'everyone', 'display_order' => 10],
            ['key' => 'format.mp3', 'name' => 'MP3 audio', 'description' => 'Audio-only MP3 output.', 'kind' => 'format', 'target_value' => 'mp3', 'access_mode' => 'everyone', 'display_order' => 20],
            ['key' => 'format.webm', 'name' => 'WebM video', 'description' => 'WebM video output when the engine provides it.', 'kind' => 'format', 'target_value' => 'webm', 'access_mode' => 'everyone', 'display_order' => 30],
            ['key' => 'resolution.360p', 'name' => '360p video', 'description' => 'Standard definition video.', 'kind' => 'resolution', 'target_value' => '360p', 'access_mode' => 'everyone', 'display_order' => 100],
            ['key' => 'resolution.480p', 'name' => '480p video', 'description' => 'Standard definition video.', 'kind' => 'resolution', 'target_value' => '480p', 'access_mode' => 'everyone', 'display_order' => 110],
            ['key' => 'resolution.720p', 'name' => '720p HD video', 'description' => 'High definition video.', 'kind' => 'resolution', 'target_value' => '720p', 'access_mode' => 'everyone', 'display_order' => 120],
            ['key' => 'resolution.1080p', 'name' => '1080p Full HD video', 'description' => 'Full HD video.', 'kind' => 'resolution', 'target_value' => '1080p', 'access_mode' => 'premium', 'display_order' => 130],
            ['key' => 'resolution.1440p', 'name' => '1440p 2K video', 'description' => '2K video.', 'kind' => 'resolution', 'target_value' => '1440p', 'access_mode' => 'premium', 'display_order' => 140],
            ['key' => 'resolution.2160p', 'name' => '2160p 4K video', 'description' => '4K video.', 'kind' => 'resolution', 'target_value' => '2160p', 'access_mode' => 'premium', 'display_order' => 150],
            ['key' => 'audio_bitrate.128k', 'name' => '128 kbps audio', 'description' => 'Standard audio bitrate.', 'kind' => 'audio_bitrate', 'target_value' => '128k', 'access_mode' => 'everyone', 'display_order' => 200],
            ['key' => 'audio_bitrate.320k', 'name' => '320 kbps audio', 'description' => 'High quality audio bitrate.', 'kind' => 'audio_bitrate', 'target_value' => '320k', 'access_mode' => 'premium', 'display_order' => 210],
            ['key' => 'preview.video', 'name' => 'Quick video preview', 'description' => 'Authorized playback preview for a completed file.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'everyone', 'display_order' => 300],
            ['key' => 'preview.audio', 'name' => 'Audio preview', 'description' => 'Authorized audio playback preview.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'everyone', 'display_order' => 310],
            ['key' => 'playback.fullscreen', 'name' => 'Fullscreen playback', 'description' => 'Fullscreen playback controls for available media.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'everyone', 'display_order' => 320],
            ['key' => 'download.reuse', 'name' => 'Download again', 'description' => 'Reuse an available authorized processed file.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'everyone', 'display_order' => 400],
            ['key' => 'download.history', 'name' => 'Download history', 'description' => 'View previously requested downloads.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'registered', 'display_order' => 410],
            ['key' => 'download.sharing', 'name' => 'Video sharing', 'description' => 'Share a source URL from the result card.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'registered', 'display_order' => 420],
            ['key' => 'processing.priority', 'name' => 'Priority processing', 'description' => 'Place eligible jobs in the priority queue.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'premium', 'display_order' => 500],
            ['key' => 'download.batch', 'name' => 'Batch downloads', 'description' => 'Process multiple authorized sources together.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'premium', 'display_order' => 510],
            ['key' => 'ads.free', 'name' => 'Ad-free experience', 'description' => 'Hide advertisements for eligible subscribers.', 'kind' => 'feature', 'target_value' => null, 'access_mode' => 'premium', 'display_order' => 520],
        ];

        if (DB::table('download_experience_features')->count() === 0) {
            DB::table('download_experience_features')->insert(array_map(function (array $feature) use ($now): array {
                return array_merge([
                    'display_label' => null,
                    'upgrade_message' => 'Upgrade your plan to unlock this feature.',
                    'show_lock_icon' => true,
                    'show_premium_icon' => in_array($feature['access_mode'], ['premium', 'plans'], true),
                    'is_enabled' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $feature);
            }, $features));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('download_experience_feature_plan');
        Schema::dropIfExists('download_experience_features');
    }
};
