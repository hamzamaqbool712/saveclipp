<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('supported_sites', function (Blueprint $table): void {
            if (! Schema::hasColumn('supported_sites', 'website_url')) {
                $table->string('website_url')->nullable()->after('domain');
            }
            if (! Schema::hasColumn('supported_sites', 'logo_path')) {
                $table->string('logo_path')->nullable()->after('icon');
            }
        });

        Schema::table('advertisements', function (Blueprint $table): void {
            if (! Schema::hasColumn('advertisements', 'provider')) {
                $table->string('provider')->default('custom')->after('placement');
            }
            if (! Schema::hasColumn('advertisements', 'target_pages')) {
                $table->json('target_pages')->nullable()->after('provider');
            }
            if (! Schema::hasColumn('advertisements', 'position')) {
                $table->string('position')->default('between_sections')->after('target_pages');
            }
            if (! Schema::hasColumn('advertisements', 'device_visibility')) {
                $table->string('device_visibility')->default('all')->after('position');
            }
        });
    }

    public function down(): void
    {
        Schema::table('advertisements', function (Blueprint $table): void {
            $table->dropColumn(['provider', 'target_pages', 'position', 'device_visibility']);
        });
        Schema::table('supported_sites', function (Blueprint $table): void {
            $table->dropColumn(['website_url', 'logo_path']);
        });
    }
};
