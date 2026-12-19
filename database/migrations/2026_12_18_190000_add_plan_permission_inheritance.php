<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('plans') && ! Schema::hasColumn('plans', 'include_lower_package_features')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->boolean('include_lower_package_features')->default(false)->after('sort_order');
            });
        }

        if (Schema::hasTable('download_experience_feature_plan') && ! Schema::hasColumn('download_experience_feature_plan', 'is_enabled')) {
            Schema::table('download_experience_feature_plan', function (Blueprint $table): void {
                $table->boolean('is_enabled')->default(true)->after('plan_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('download_experience_feature_plan') && Schema::hasColumn('download_experience_feature_plan', 'is_enabled')) {
            Schema::table('download_experience_feature_plan', function (Blueprint $table): void {
                $table->dropColumn('is_enabled');
            });
        }

        if (Schema::hasTable('plans') && Schema::hasColumn('plans', 'include_lower_package_features')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->dropColumn('include_lower_package_features');
            });
        }
    }
};
