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
        $createPresets = function (Blueprint $table): void {
            $table->id();
            $table->string('type', 40);
            $table->string('slug', 120);
            $table->string('name', 120);
            $table->string('value', 120)->nullable();
            $table->string('icon', 40)->nullable();
            $table->text('description')->nullable();
            $table->json('settings')->nullable();
            $table->enum('access_mode', ['everyone', 'registered', 'premium', 'plans', 'disabled'])->default('everyone');
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
            $table->unique(['type', 'slug'], 'amp_type_slug_unique');
            $table->index(['type', 'is_enabled', 'sort_order'], 'amp_type_enabled_order_index');
        };
        if (! Schema::hasTable('advanced_media_presets')) {
            Schema::create('advanced_media_presets', $createPresets);
        } else {
            Schema::table('advanced_media_presets', function (Blueprint $table): void {
                if (! Schema::hasColumn('advanced_media_presets', 'type')) {
                    $table->string('type', 40)->after('id');
                    $table->string('slug', 120)->after('type');
                    $table->string('name', 120)->after('slug');
                    $table->string('value', 120)->nullable()->after('name');
                    $table->string('icon', 40)->nullable()->after('value');
                    $table->text('description')->nullable()->after('icon');
                    $table->json('settings')->nullable()->after('description');
                    $table->enum('access_mode', ['everyone', 'registered', 'premium', 'plans', 'disabled'])->default('everyone')->after('settings');
                    $table->boolean('is_enabled')->default(true)->after('access_mode');
                    $table->unsignedInteger('sort_order')->default(0)->after('is_enabled');
                    $table->unique(['type', 'slug'], 'amp_type_slug_unique');
                    $table->index(['type', 'is_enabled', 'sort_order'], 'amp_type_enabled_order_index');
                }
            });
        }

        Schema::create('advanced_media_generic_preset_plan', function (Blueprint $table) {
            $table->foreignId('advanced_media_preset_id')->constrained('advanced_media_presets', 'id', 'amp_generic_preset_plan_preset_fk')->cascadeOnDelete();
            $table->foreignId('plan_id')->constrained('plans', 'id', 'amp_generic_preset_plan_plan_fk')->cascadeOnDelete();
            $table->primary(['advanced_media_preset_id', 'plan_id'], 'amp_generic_preset_plan_primary');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('advanced_media_generic_preset_plan');
        Schema::dropIfExists('advanced_media_presets');
    }
};
