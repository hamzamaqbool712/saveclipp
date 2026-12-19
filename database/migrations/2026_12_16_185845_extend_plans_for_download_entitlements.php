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

        Schema::table('plans', function (Blueprint $table) {
            if (! Schema::hasColumn('plans', 'currency')) {
                $table->string('currency', 3)->default('USD')->after('annual_price');
            }
            if (! Schema::hasColumn('plans', 'stripe_monthly_price_id')) {
                $table->string('stripe_monthly_price_id')->nullable()->after('currency');
            }
            if (! Schema::hasColumn('plans', 'stripe_annual_price_id')) {
                $table->string('stripe_annual_price_id')->nullable()->after('stripe_monthly_price_id');
            }
            if (! Schema::hasColumn('plans', 'is_free')) {
                $table->boolean('is_free')->default(false)->after('stripe_annual_price_id');
            }
            if (! Schema::hasColumn('plans', 'premium_eligible')) {
                $table->boolean('premium_eligible')->default(false)->after('is_free');
            }
            if (! Schema::hasColumn('plans', 'archived_at')) {
                $table->timestamp('archived_at')->nullable()->after('is_active');
            }
            if (! Schema::hasColumn('plans', 'max_video_duration')) {
                $table->unsignedInteger('max_video_duration')->nullable()->after('download_limit');
            }
            if (! Schema::hasColumn('plans', 'max_file_size')) {
                $table->unsignedBigInteger('max_file_size')->nullable()->after('max_video_duration');
            }
            if (! Schema::hasColumn('plans', 'concurrent_downloads')) {
                $table->unsignedSmallInteger('concurrent_downloads')->nullable()->after('max_file_size');
            }
            if (! Schema::hasColumn('plans', 'batch_download_limit')) {
                $table->unsignedSmallInteger('batch_download_limit')->nullable()->after('concurrent_downloads');
            }
            if (! Schema::hasColumn('plans', 'preview_duration')) {
                $table->unsignedInteger('preview_duration')->nullable()->after('batch_download_limit');
            }
            if (! Schema::hasColumn('plans', 'file_retention_minutes')) {
                $table->unsignedInteger('file_retention_minutes')->nullable()->after('preview_duration');
            }
            if (! Schema::hasColumn('plans', 'processing_priority')) {
                $table->unsignedSmallInteger('processing_priority')->nullable()->after('file_retention_minutes');
            }
        });

        DB::table('plans')->update([
            'is_free' => DB::raw('CASE WHEN monthly_price = 0 AND annual_price = 0 THEN 1 ELSE 0 END'),
            'premium_eligible' => DB::raw('CASE WHEN monthly_price > 0 OR annual_price > 0 THEN 1 ELSE 0 END'),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('plans')) {
            return;
        }

        Schema::table('plans', function (Blueprint $table) {
            foreach (['currency', 'stripe_monthly_price_id', 'stripe_annual_price_id', 'is_free', 'premium_eligible', 'archived_at', 'max_video_duration', 'max_file_size', 'concurrent_downloads', 'batch_download_limit', 'preview_duration', 'file_retention_minutes', 'processing_priority'] as $column) {
                if (Schema::hasColumn('plans', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
