<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasTable('download_experience_features')) {
            return;
        }

        $now = now();
        $features = [
            ['key' => 'audio_bitrate.64k', 'name' => '64 kbps audio', 'target_value' => '64k', 'access_mode' => 'everyone', 'display_order' => 190],
            ['key' => 'audio_bitrate.96k', 'name' => '96 kbps audio', 'target_value' => '96k', 'access_mode' => 'everyone', 'display_order' => 195],
            ['key' => 'audio_bitrate.192k', 'name' => '192 kbps audio', 'target_value' => '192k', 'access_mode' => 'premium', 'display_order' => 205],
            ['key' => 'audio_bitrate.256k', 'name' => '256 kbps audio', 'target_value' => '256k', 'access_mode' => 'premium', 'display_order' => 208],
        ];

        foreach ($features as $feature) {
            DB::table('download_experience_features')->insertOrIgnore(array_merge([
                'description' => 'MP3 output at the configured bitrate.',
                'kind' => 'audio_bitrate',
                'is_enabled' => true,
                'display_label' => null,
                'upgrade_message' => 'Upgrade your plan to unlock this bitrate.',
                'show_lock_icon' => true,
                'show_premium_icon' => $feature['access_mode'] === 'premium',
                'created_at' => $now,
                'updated_at' => $now,
            ], $feature));
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasTable('download_experience_features')) {
            DB::table('download_experience_features')
                ->whereIn('key', ['audio_bitrate.64k', 'audio_bitrate.96k', 'audio_bitrate.192k', 'audio_bitrate.256k'])
                ->delete();
        }
    }
};
