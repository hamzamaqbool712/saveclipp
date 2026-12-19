<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->string('size')->default('responsive')->after('position');
            $table->string('title')->nullable()->after('size');
            $table->text('description')->nullable()->after('title');
            $table->string('image_url')->nullable()->after('description');
            $table->unsignedInteger('display_order')->default(0)->after('image_url');
            $table->boolean('desktop_enabled')->default(true)->after('display_order');
            $table->boolean('tablet_enabled')->default(true)->after('desktop_enabled');
            $table->boolean('mobile_enabled')->default(true)->after('tablet_enabled');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('advertisements', function (Blueprint $table) {
            $table->dropColumn(['size', 'title', 'description', 'image_url', 'display_order', 'desktop_enabled', 'tablet_enabled', 'mobile_enabled']);
        });
    }
};
