<?php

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
                if (! Schema::hasColumn('download_experience_features', 'resolution_identifier')) {
                    $table->string('resolution_identifier', 80)->nullable()->index();
                }
                if (! Schema::hasColumn('download_experience_features', 'pixel_width')) {
                    $table->unsignedInteger('pixel_width')->nullable();
                }
                if (! Schema::hasColumn('download_experience_features', 'pixel_height')) {
                    $table->unsignedInteger('pixel_height')->nullable();
                }
                if (! Schema::hasColumn('download_experience_features', 'processing_mode')) {
                    $table->string('processing_mode', 32)->default('native_only');
                }
            });

            $dimensions = [
                360 => [640, 360],
                480 => [854, 480],
                720 => [1280, 720],
                1080 => [1920, 1080],
                1440 => [2560, 1440],
                2160 => [3840, 2160],
            ];

            DB::table('download_experience_features')
                ->where('kind', 'resolution')
                ->get(['id', 'target_value', 'resolution_identifier'])
                ->each(function (object $feature) use ($dimensions): void {
                    preg_match('/(\d{3,5})/', (string) $feature->target_value, $matches);
                    $height = isset($matches[1]) ? (int) $matches[1] : null;
                    $size = $height !== null ? ($dimensions[$height] ?? [null, $height]) : [null, null];

                    DB::table('download_experience_features')->where('id', $feature->id)->update([
                        'resolution_identifier' => $feature->resolution_identifier ?: ($height ? $height.'p' : null),
                        'pixel_width' => $size[0],
                        'pixel_height' => $size[1],
                        'processing_mode' => 'native_only',
                        'updated_at' => now(),
                    ]);
                });

            $now = now();
            foreach ([
                ['key' => 'resolution.2880p', 'name' => '2880p 5K video', 'description' => '5K video.', 'target_value' => '2880p', 'display_order' => 160, 'pixel_width' => 5120, 'pixel_height' => 2880],
                ['key' => 'resolution.3240p', 'name' => '3240p 6K video', 'description' => '6K video.', 'target_value' => '3240p', 'display_order' => 170, 'pixel_width' => 5760, 'pixel_height' => 3240],
                ['key' => 'resolution.4320p', 'name' => '4320p 8K video', 'description' => '8K video.', 'target_value' => '4320p', 'display_order' => 180, 'pixel_width' => 7680, 'pixel_height' => 4320],
            ] as $resolution) {
                DB::table('download_experience_features')->updateOrInsert(
                    ['key' => $resolution['key']],
                    array_merge($resolution, [
                        'kind' => 'resolution',
                        'resolution_identifier' => $resolution['target_value'],
                        'processing_mode' => 'native_only',
                        'is_enabled' => true,
                        'access_mode' => 'plans',
                        'display_label' => null,
                        'upgrade_message' => 'Upgrade your plan to unlock this resolution.',
                        'show_lock_icon' => true,
                        'show_premium_icon' => true,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])
                );
            }

            $businessPlanId = DB::table('plans')->where('slug', 'business')->value('id');
            if ($businessPlanId && Schema::hasTable('download_experience_feature_plan')) {
                $resolutionIds = DB::table('download_experience_features')->whereIn('key', ['resolution.2880p', 'resolution.3240p', 'resolution.4320p'])->pluck('id');
                foreach ($resolutionIds as $resolutionId) {
                    DB::table('download_experience_feature_plan')->updateOrInsert([
                        'download_experience_feature_id' => $resolutionId,
                        'plan_id' => $businessPlanId,
                    ], ['created_at' => $now, 'updated_at' => $now]);
                }
            }
        }

        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table): void {
                if (! Schema::hasColumn('plans', 'allow_upscaling')) {
                    $table->boolean('allow_upscaling')->default(false);
                }
                if (! Schema::hasColumn('plans', 'processing_timeout_seconds')) {
                    $table->unsignedInteger('processing_timeout_seconds')->nullable();
                }
                if (! Schema::hasColumn('plans', 'processing_memory_limit_mb')) {
                    $table->unsignedInteger('processing_memory_limit_mb')->nullable();
                }
                if (! Schema::hasColumn('plans', 'processing_cpu_limit_percent')) {
                    $table->unsignedTinyInteger('processing_cpu_limit_percent')->nullable();
                }
                if (! Schema::hasColumn('plans', 'queue_concurrency')) {
                    $table->unsignedSmallInteger('queue_concurrency')->nullable();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('download_experience_features')) {
            Schema::table('download_experience_features', function (Blueprint $table): void {
                foreach (['resolution_identifier', 'pixel_width', 'pixel_height', 'processing_mode'] as $column) {
                    if (Schema::hasColumn('download_experience_features', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }

        if (Schema::hasTable('plans')) {
            Schema::table('plans', function (Blueprint $table): void {
                foreach (['allow_upscaling', 'processing_timeout_seconds', 'processing_memory_limit_mb', 'processing_cpu_limit_percent', 'queue_concurrency'] as $column) {
                    if (Schema::hasColumn('plans', $column)) {
                        $table->dropColumn($column);
                    }
                }
            });
        }
    }
};
