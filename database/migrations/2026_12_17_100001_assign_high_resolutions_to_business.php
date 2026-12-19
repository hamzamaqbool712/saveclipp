<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plans') || ! Schema::hasTable('download_experience_features') || ! Schema::hasTable('download_experience_feature_plan')) {
            return;
        }

        $businessPlanId = DB::table('plans')->where('slug', 'business')->value('id');
        if (! $businessPlanId) {
            return;
        }

        $now = now();
        DB::table('download_experience_features')
            ->whereIn('key', ['resolution.2880p', 'resolution.3240p', 'resolution.4320p'])
            ->pluck('id')
            ->each(fn (int $featureId) => DB::table('download_experience_feature_plan')->updateOrInsert([
                'download_experience_feature_id' => $featureId,
                'plan_id' => $businessPlanId,
            ], ['created_at' => $now, 'updated_at' => $now]));
    }

    public function down(): void
    {
        if (! Schema::hasTable('plans') || ! Schema::hasTable('download_experience_features') || ! Schema::hasTable('download_experience_feature_plan')) {
            return;
        }

        $businessPlanId = DB::table('plans')->where('slug', 'business')->value('id');
        if ($businessPlanId) {
            DB::table('download_experience_feature_plan')
                ->where('plan_id', $businessPlanId)
                ->whereIn('download_experience_feature_id', DB::table('download_experience_features')->whereIn('key', ['resolution.2880p', 'resolution.3240p', 'resolution.4320p'])->pluck('id'))
                ->delete();
        }
    }
};
