<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('plans')) {
            return;
        }
        Schema::table('plans', function (Blueprint $table): void {
            if (! Schema::hasColumn('plans', 'icon')) {
                $table->string('icon', 40)->nullable()->after('name');
            }
        });
        DB::table('plans')->whereNull('icon')->update(['icon' => DB::raw("CASE WHEN is_free = 1 THEN 'zap' WHEN is_featured = 1 THEN 'crown' WHEN LOWER(name) LIKE '%business%' THEN 'briefcase-business' ELSE 'crown' END")]);
    }

    public function down(): void
    {
        if (Schema::hasTable('plans') && Schema::hasColumn('plans', 'icon')) {
            Schema::table('plans', function (Blueprint $table): void {
                $table->dropColumn('icon');
            });
        }
    }
};
