<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $presets = [
            ['auto', 'Auto', 'settings', ['mode' => 'native'], 10],
            ['iphone', 'iPhone', 'smartphone', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 20],
            ['android', 'Android', 'smartphone', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 30],
            ['windows', 'Windows', 'monitor', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 40],
            ['mac', 'Mac', 'laptop', ['mode' => 'device', 'width' => 2560, 'height' => 1440, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 50],
            ['tablet', 'Tablet', 'tablet', ['mode' => 'device', 'width' => 1280, 'height' => 800, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 60],
            ['smart-tv', 'Smart TV', 'tv', ['mode' => 'device', 'width' => 1920, 'height' => 1080, 'video_codec' => 'libx264', 'audio_codec' => 'aac'], 70],
        ];

        foreach ($presets as [$slug, $name, $icon, $settings, $sortOrder]) {
            DB::table('advanced_media_device_presets')->updateOrInsert(
                ['slug' => $slug],
                ['name' => $name, 'icon' => $icon, 'settings' => json_encode($settings, JSON_THROW_ON_ERROR), 'is_enabled' => true, 'sort_order' => $sortOrder, 'updated_at' => now(), 'created_at' => now()]
            );
        }
    }

    public function down(): void
    {
        DB::table('advanced_media_device_presets')->whereIn('slug', ['auto', 'windows', 'mac', 'tablet', 'smart-tv'])->delete();
    }
};
