<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('site_settings')) {
            return;
        }

        $now = now();

        foreach ([
            ['hero_image_url', '/images/hero/hero-landscape.webp', 'string'],
            ['hero_demo_video_url', '', 'string'],
            ['hero_animation_enabled', '1', 'boolean'],
        ] as [$key, $value, $type]) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'type' => $type, 'is_public' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('site_settings')) {
            DB::table('site_settings')->whereIn('key', ['hero_image_url', 'hero_demo_video_url', 'hero_animation_enabled'])->delete();
        }
    }
};
