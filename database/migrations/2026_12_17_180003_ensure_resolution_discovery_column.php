<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('download_experience_features') || Schema::hasColumn('download_experience_features', 'is_discovered')) {
            return;
        }

        Schema::table('download_experience_features', function (Blueprint $table): void {
            $table->boolean('is_discovered')->default(false)->after('is_enabled');
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('download_experience_features') && Schema::hasColumn('download_experience_features', 'is_discovered')) {
            Schema::table('download_experience_features', function (Blueprint $table): void {
                $table->dropColumn('is_discovered');
            });
        }
    }
};
