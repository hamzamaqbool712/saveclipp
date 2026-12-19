<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('engine_providers', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('provider_type', 40)->default('custom_rest');
            $table->text('base_url');
            $table->text('api_key')->nullable();
            $table->text('api_secret')->nullable();
            $table->string('api_host')->nullable();
            $table->string('auth_method', 30)->default('bearer');
            $table->text('request_headers')->nullable();
            $table->string('analysis_endpoint')->nullable();
            $table->string('download_endpoint')->nullable();
            $table->string('http_method', 10)->default('POST');
            $table->unsignedSmallInteger('timeout_seconds')->default(60);
            $table->unsignedTinyInteger('retry_limit')->default(1);
            $table->unsignedInteger('daily_request_limit')->nullable();
            $table->unsignedInteger('monthly_request_limit')->nullable();
            $table->decimal('estimated_cost_per_request', 12, 6)->default(0);
            $table->decimal('monthly_spending_limit', 12, 2)->nullable();
            $table->json('request_mapping')->nullable();
            $table->json('response_mapping')->nullable();
            $table->json('supported_platforms')->nullable();
            $table->boolean('is_enabled')->default(false);
            $table->unsignedInteger('priority')->default(100);
            $table->string('health_status', 30)->default('not_configured');
            $table->timestamp('last_health_check_at')->nullable();
            $table->timestamps();
            $table->index(['is_enabled', 'priority']);
        });

        Schema::create('engine_provider_usage', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('engine_provider_id')->constrained('engine_providers')->cascadeOnDelete();
            $table->string('operation', 30);
            $table->string('status', 30);
            $table->unsignedInteger('response_time_ms')->nullable();
            $table->decimal('estimated_cost', 12, 6)->default(0);
            $table->string('error_code')->nullable();
            $table->timestamps();
            $table->index(['engine_provider_id', 'operation', 'created_at'], 'engine_usage_operation_idx');
            $table->index(['engine_provider_id', 'status', 'created_at'], 'engine_usage_status_idx');
        });

        Schema::table('supported_sites', function (Blueprint $table): void {
            $table->string('engine_mode', 20)->default('global')->after('is_enabled');
            $table->foreignId('engine_provider_id')->nullable()->after('engine_mode')->constrained('engine_providers')->nullOnDelete();
            $table->foreignId('fallback_provider_id')->nullable()->after('engine_provider_id')->constrained('engine_providers')->nullOnDelete();
            $table->boolean('fallback_enabled')->default(false)->after('fallback_provider_id');
        });
        Schema::table('download_jobs', function (Blueprint $table): void {
            $table->foreignId('engine_provider_id')->nullable()->after('user_id')->constrained('engine_providers')->nullOnDelete();
        });

        foreach ([
            'download_engine_mode' => ['free', 'string'],
            'download_engine_execution_method' => ['fastapi', 'string'],
            'download_engine_default_provider_id' => ['', 'string'],
            'download_engine_hybrid_fallback_enabled' => ['0', 'boolean'],
        ] as $key => [$value, $type]) {
            if (Schema::hasTable('site_settings') && DB::table('site_settings')->where('key', $key)->doesntExist()) {
                DB::table('site_settings')->insert(['key' => $key, 'value' => $value, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('supported_sites')) {
            Schema::table('supported_sites', function (Blueprint $table): void {
                $table->dropForeign(['engine_provider_id']);
                $table->dropForeign(['fallback_provider_id']);
                $table->dropColumn(['engine_mode', 'engine_provider_id', 'fallback_provider_id', 'fallback_enabled']);
            });
        }
        if (Schema::hasTable('download_jobs')) {
            Schema::table('download_jobs', function (Blueprint $table): void {
                $table->dropForeign(['engine_provider_id']);
                $table->dropColumn('engine_provider_id');
            });
        }
        if (Schema::hasTable('site_settings')) {
            DB::table('site_settings')->whereIn('key', ['download_engine_mode', 'download_engine_execution_method', 'download_engine_default_provider_id', 'download_engine_hybrid_fallback_enabled'])->delete();
        }
        Schema::dropIfExists('engine_provider_usage');
        Schema::dropIfExists('engine_providers');
    }
};
