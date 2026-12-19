<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('pages')) {
            Schema::table('pages', function (Blueprint $table): void {
                if (! Schema::hasColumn('pages', 'header_subtitle')) {
                    $table->string('header_subtitle')->nullable()->after('title');
                }
                if (! Schema::hasColumn('pages', 'description')) {
                    $table->text('description')->nullable()->after('header_subtitle');
                }
                if (! Schema::hasColumn('pages', 'effective_date')) {
                    $table->date('effective_date')->nullable()->after('meta_description');
                }
                if (! Schema::hasColumn('pages', 'last_updated_at')) {
                    $table->timestamp('last_updated_at')->nullable()->after('effective_date');
                }
                if (! Schema::hasColumn('pages', 'is_enabled')) {
                    $table->boolean('is_enabled')->default(true)->after('status');
                }
            });
        }

        if (Schema::hasTable('landing_statistics')) {
            Schema::table('landing_statistics', function (Blueprint $table): void {
                if (! Schema::hasColumn('landing_statistics', 'description')) {
                    $table->string('description')->nullable()->after('title');
                }
                if (! Schema::hasColumn('landing_statistics', 'real_time_metric')) {
                    $table->string('real_time_metric')->nullable()->after('description');
                }
                if (! Schema::hasColumn('landing_statistics', 'decimal_precision')) {
                    $table->unsignedTinyInteger('decimal_precision')->default(0)->after('suffix');
                }
                if (! Schema::hasColumn('landing_statistics', 'icon_color')) {
                    $table->string('icon_color')->nullable()->after('icon');
                }
                if (! Schema::hasColumn('landing_statistics', 'card_background')) {
                    $table->string('card_background')->nullable()->after('icon_color');
                }
                if (! Schema::hasColumn('landing_statistics', 'card_text_color')) {
                    $table->string('card_text_color')->nullable()->after('card_background');
                }
            });
        }

        if (Schema::hasTable('site_settings')) {
            $now = now();
            foreach ([
                ['dummy_ads_enabled', '0', 'boolean'],
                ['live_ads_enabled', '1', 'boolean'],
                ['trusted_stats_gradient', '0', 'boolean'],
                ['trusted_stats_icon_background', '#eee7ff', 'string'],
                ['trusted_stats_section_padding', '64', 'integer'],
                ['trusted_stats_card_padding', '24', 'integer'],
                ['trusted_stats_card_radius', '16', 'integer'],
                ['trusted_stats_columns', '4', 'integer'],
                ['trusted_stats_counter_duration', '900', 'integer'],
            ] as [$key, $value, $type]) {
                DB::table('site_settings')->updateOrInsert(
                    ['key' => $key],
                    ['value' => $value, 'type' => $type, 'is_public' => false, 'created_at' => $now, 'updated_at' => $now],
                );
            }

            foreach ([
                'privacy' => ['Privacy Policy', 'How VidDownloader handles information submitted through the product.', 'This draft policy describes the information the application may receive when you use VidDownloader. It should be reviewed and approved before publication.', '2026-12-17'],
                'terms' => ['Terms of Service', 'Rules for using VidDownloader responsibly.', 'VidDownloader is intended for content you own or are authorized to use. Do not use the service to bypass DRM, paywalls, authentication or access restrictions.', '2026-12-17'],
                'dmca' => ['DMCA Policy', 'A process for reporting copyright concerns.', 'If you believe material processed through VidDownloader infringes your rights, contact the site operator with enough detail to identify the work and the relevant source. This draft requires legal review before publication.', '2026-12-17'],
                'disclaimer' => ['Disclaimer', 'Important limits on the service and its availability.', 'Sources, formats and processing results depend on the originating platform and the configured download engine. VidDownloader does not promise that every source or option will remain available.', '2026-12-17'],
                'cookie-policy' => ['Cookie Policy', 'How the website may use browser storage and cookies.', 'The website may use necessary browser storage for authentication, preferences and security. Optional analytics or advertising technologies should only be enabled after the relevant configuration and review are complete.', '2026-12-17'],
                'refund-policy' => ['Refund Policy', 'Information about subscription and payment support.', 'Questions about a charge or subscription should be sent through the Contact page with the relevant account details. Refund decisions depend on the plan, payment provider and applicable terms and should be reviewed before publication.', '2026-12-17'],
            ] as $slug => [$title, $description, $content, $date]) {
                DB::table('pages')->updateOrInsert(
                    ['slug' => $slug],
                    ['title' => $title, 'header_subtitle' => 'VidDownloader policy', 'description' => $description, 'content' => '<h2>Draft policy</h2><p>'.e($content).'</p><h2>Contact</h2><p>Use the Contact page for questions about this draft.</p>', 'meta_title' => $title.' · VidDownloader', 'meta_description' => $description, 'effective_date' => $date, 'last_updated_at' => $now, 'status' => 'draft', 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now],
                );
            }
        }
    }

    public function down(): void
    {
        // Configuration data is intentionally preserved on rollback.
    }
};
