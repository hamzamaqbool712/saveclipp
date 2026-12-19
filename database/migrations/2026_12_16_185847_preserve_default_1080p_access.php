<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_experience_features')) {
            return;
        }

        DB::table('download_experience_features')
            ->where('key', 'resolution.1080p')
            ->where('access_mode', 'premium')
            ->update([
                'access_mode' => 'everyone',
                'show_premium_icon' => false,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('download_experience_features')) {
            return;
        }

        DB::table('download_experience_features')
            ->where('key', 'resolution.1080p')
            ->where('access_mode', 'everyone')
            ->update([
                'access_mode' => 'premium',
                'show_premium_icon' => true,
                'updated_at' => now(),
            ]);
    }
};
