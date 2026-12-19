<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plans') || ! Schema::hasColumn('plans', 'include_lower_package_features')) {
            return;
        }

        DB::table('plans')
            ->whereIn('slug', ['pro', 'business'])
            ->where('is_active', true)
            ->update(['include_lower_package_features' => true, 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('plans') || ! Schema::hasColumn('plans', 'include_lower_package_features')) {
            return;
        }

        DB::table('plans')
            ->whereIn('slug', ['pro', 'business'])
            ->update(['include_lower_package_features' => false, 'updated_at' => now()]);
    }
};
