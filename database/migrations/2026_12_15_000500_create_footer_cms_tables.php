<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('footer_sections')) {
            Schema::create('footer_sections', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->boolean('is_enabled')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('footer_links')) {
            Schema::create('footer_links', function (Blueprint $table) {
                $table->id();
                $table->foreignId('footer_section_id')->constrained('footer_sections')->cascadeOnDelete();
                $table->string('label');
                $table->string('url', 2048);
                $table->string('link_type')->default('internal');
                $table->boolean('open_in_new_tab')->default(false);
                $table->boolean('is_enabled')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('footer_socials')) {
            Schema::create('footer_socials', function (Blueprint $table) {
                $table->id();
                $table->string('name');
                $table->string('icon', 40)->default('link');
                $table->string('url', 2048);
                $table->boolean('open_in_new_tab')->default(true);
                $table->boolean('is_enabled')->default(true)->index();
                $table->unsignedInteger('sort_order')->default(0)->index();
                $table->timestamps();
            });
        }

        $now = now();
        $settings = [
            ['footer_enabled', '1', 'boolean'],
            ['footer_logo', '', 'string'],
            ['footer_company_name', 'VidDownloader', 'string'],
            ['footer_description', 'The fast, focused way to save videos from supported websites.', 'string'],
            ['footer_copyright_text', 'All rights reserved.', 'string'],
            ['footer_copyright_year', '', 'string'],
            ['footer_background_color', '#101638', 'string'],
            ['footer_text_color', '#ffffff', 'string'],
            ['footer_newsletter_enabled', '1', 'boolean'],
            ['footer_newsletter_heading', 'Stay Updated', 'string'],
            ['footer_newsletter_description', 'Get the latest product notes and features.', 'string'],
            ['footer_newsletter_placeholder', 'Enter your email', 'string'],
            ['footer_newsletter_button', 'Subscribe', 'string'],
            ['footer_newsletter_success', 'You are on the list. We will only send useful product updates.', 'string'],
            ['footer_newsletter_error', 'We could not subscribe you right now. Please try again.', 'string'],
        ];

        foreach ($settings as [$key, $value, $type]) {
            DB::table('site_settings')->updateOrInsert(
                ['key' => $key],
                ['value' => $value, 'type' => $type, 'is_public' => true, 'created_at' => $now, 'updated_at' => $now],
            );
        }

        $sections = [
            ['name' => 'Quick Links', 'sort_order' => 1],
            ['name' => 'Resources', 'sort_order' => 2],
            ['name' => 'Legal', 'sort_order' => 3],
        ];

        $sectionIds = [];
        foreach ($sections as $index => $section) {
            $section['is_enabled'] = true;
            $section['created_at'] = $now;
            $section['updated_at'] = $now;
            $sectionIds[$index] = DB::table('footer_sections')->where('name', $section['name'])->value('id');
            if (! $sectionIds[$index]) {
                $sectionIds[$index] = DB::table('footer_sections')->insertGetId($section);
            }
        }

        $links = [
            [$sectionIds[0], 'Home', '/', 'internal', 1],
            [$sectionIds[0], 'Features', '/features', 'internal', 2],
            [$sectionIds[0], 'Pricing', '/pricing', 'internal', 3],
            [$sectionIds[0], 'Supported Sites', '/supported-sites', 'internal', 4],
            [$sectionIds[1], 'Blog', '/blog', 'internal', 1],
            [$sectionIds[1], 'Help Center', '/faq', 'internal', 2],
            [$sectionIds[1], 'Contact Us', '/contact', 'internal', 3],
            [$sectionIds[1], 'Terms of Service', '/terms', 'internal', 4],
            [$sectionIds[2], 'Privacy Policy', '/privacy', 'internal', 1],
            [$sectionIds[2], 'DMCA', '/dmca', 'internal', 2],
            [$sectionIds[2], 'Disclaimer', '/disclaimer', 'internal', 3],
        ];

        foreach ($links as $link) {
            DB::table('footer_links')->updateOrInsert(['footer_section_id' => $link[0], 'label' => $link[1]], ['url' => $link[2], 'link_type' => $link[3], 'sort_order' => $link[4], 'open_in_new_tab' => false, 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        foreach ([
            ['YouTube', 'youtube', 'https://youtube.com', 1],
            ['Instagram', 'instagram', 'https://instagram.com', 2],
            ['X', 'badge-x', 'https://x.com', 3],
            ['Facebook', 'facebook', 'https://facebook.com', 4],
            ['TikTok', 'music-2', 'https://tiktok.com', 5],
        ] as [$name, $icon, $url, $sortOrder]) {
            DB::table('footer_socials')->updateOrInsert(['name' => $name], ['icon' => $icon, 'url' => $url, 'sort_order' => $sortOrder, 'open_in_new_tab' => true, 'is_enabled' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('footer_links');
        Schema::dropIfExists('footer_socials');
        Schema::dropIfExists('footer_sections');
    }
};
