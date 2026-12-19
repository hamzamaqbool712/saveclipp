<?php

use App\Services\ResolutionLabelService;
use Database\Seeders\ResolutionLibrarySeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('download_experience_features')) {
            Schema::table('download_experience_features', function (Blueprint $table): void {
                if (! Schema::hasColumn('download_experience_features', 'quality_badge')) {
                    $table->string('quality_badge', 40)->nullable()->after('display_label');
                }
                if (! Schema::hasColumn('download_experience_features', 'badge_color')) {
                    $table->string('badge_color', 20)->nullable()->after('quality_badge');
                }
                if (! Schema::hasColumn('download_experience_features', 'is_discovered')) {
                    $table->boolean('is_discovered')->default(false)->after('is_enabled');
                }
            });
        }

        if (Schema::hasTable('site_settings')) {
            $settings = [
                ['key' => 'download_resolution_auto_discovery', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'download_resolution_show_discovered', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'download_resolution_new_access', 'value' => 'premium', 'type' => 'string'],
                ['key' => 'download_resolution_premium_threshold', 'value' => '1080', 'type' => 'integer'],
                ['key' => 'download_resolution_show_locked', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'download_resolution_hide_disabled', 'value' => '1', 'type' => 'boolean'],
                ['key' => 'download_resolution_premium_plan_ids', 'value' => '[]', 'type' => 'json'],
            ];

            foreach ($settings as $setting) {
                DB::table('site_settings')->updateOrInsert(['key' => $setting['key']], array_merge($setting, ['is_public' => false, 'created_at' => now(), 'updated_at' => now()]));
            }
        }

        if (Schema::hasTable('download_experience_features')) {
            DB::table('download_experience_features')->where('key', 'resolution.4320p')->update(['quality_badge' => '8K', 'name' => '4320p 8K video', 'updated_at' => now()]);
            app(ResolutionLibrarySeeder::class)->run();
            $labels = app(ResolutionLabelService::class);
            DB::table('download_experience_features')->where('kind', 'resolution')->get(['id', 'pixel_height', 'quality_badge', 'badge_color'])->each(function (object $feature) use ($labels): void {
                $updates = [];
                if (! $feature->quality_badge && $feature->pixel_height) {
                    $updates['quality_badge'] = $labels->badgeForHeight((int) $feature->pixel_height);
                }
                if (! $feature->badge_color) {
                    $updates['badge_color'] = (int) $feature->pixel_height >= 1440 ? '#8b5cf6' : '#64748b';
                }
                if ($updates !== []) {
                    $updates['updated_at'] = now();
                    DB::table('download_experience_features')->where('id', $feature->id)->update($updates);
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('download_experience_features')) {
            Schema::table('download_experience_features', function (Blueprint $table): void {
                foreach (['quality_badge', 'badge_color', 'is_discovered'] as $column) {
                    if (Schema::hasColumn('download_experience_features', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
