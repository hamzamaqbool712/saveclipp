<?php

namespace App\Providers;

use App\Contracts\VideoAnalyzer;
use App\Models\AdminNotification;
use App\Models\ContactMessage;
use App\Models\FooterSection;
use App\Models\FooterSocial;
use App\Models\SiteSetting;
use App\Services\AdvancedMediaToolService;
use App\Services\CurrencyService;
use App\Services\EmailConfigurationService;
use App\Services\SiteBrandingService;
use App\Services\YtDlpVideoAnalyzer;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VideoAnalyzer::class, YtDlpVideoAnalyzer::class);
        $this->app->scoped(SiteBrandingService::class);
        $this->app->scoped(CurrencyService::class);
        $this->app->scoped(AdvancedMediaToolService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $fallbackSiteBranding = [
            'name' => config('app.name', 'VidDownloader'),
            'logo_url' => '',
            'favicon_url' => '',
            'website_name_configured' => false,
            'website_logo_configured' => false,
        ];

        try {
            if (Schema::hasTable('site_settings')) {
                app(EmailConfigurationService::class)->apply();
                $sessionLifetime = (int) (SiteSetting::query()->where('key', 'session_lifetime')->value('value') ?? 120);
                config(['session.lifetime' => max(5, min(43200, $sessionLifetime))]);
            }
        } catch (\Throwable) {
            // Mail configuration should never prevent the application from booting during migrations or recovery.
        }

        View::composer('layouts.marketing', function ($view) use ($fallbackSiteBranding): void {
            try {
                $siteBranding = app(SiteBrandingService::class)->settings();
            } catch (\Throwable) {
                $siteBranding = $fallbackSiteBranding;
            }

            $currencyService = app(CurrencyService::class);
            $layoutData = $view->getData();

            if (! array_key_exists('advancedTools', $layoutData)) {
                $view->with('advancedTools', app(AdvancedMediaToolService::class)->publicTools());
            }

            if (! Schema::hasTable('footer_sections')) {
                $view->with([
                    'siteBranding' => $siteBranding,
                    'footerSettings' => collect(),
                    'footerSections' => collect(),
                    'footerSocials' => collect(),
                    'brandingSettings' => Schema::hasTable('site_settings') ? SiteSetting::query()->whereIn('key', ['website_name', 'website_logo_url', 'favicon_url', 'hero_image_url', 'hero_demo_video_url', 'hero_animation_enabled', 'hero_illustration_enabled', 'hero_illustration_animation_enabled', 'hero_illustration_animation_speed', 'hero_illustration_orbits_enabled', 'hero_illustration_platforms', 'hero_illustration_primary_color', 'hero_illustration_secondary_color', 'primary_color', 'secondary_color', 'accent_color'])->pluck('value', 'key') : collect(),
                    'seoSettings' => Schema::hasTable('site_settings') ? SiteSetting::query()->whereIn('key', ['seo_site_title', 'seo_meta_description', 'seo_robots', 'seo_canonical_url', 'seo_og_title', 'seo_og_description', 'seo_twitter_card', 'seo_social_image_url', 'seo_analytics_enabled', 'google_analytics_id', 'google_tag_manager_id'])->pluck('value', 'key') : collect(),
                    'availableCurrencies' => $currencyService->enabled(), 'currentCurrency' => $currencyService->current(), 'availableLocales' => config('locales.available', []), 'currentLocale' => app()->getLocale(), 'textDirection' => in_array(app()->getLocale(), config('locales.rtl', []), true) ? 'rtl' : 'ltr',
                ]);

                return;
            }

            $view->with([
                'footerSettings' => SiteSetting::query()->whereIn('key', ['footer_enabled', 'footer_logo', 'footer_company_name', 'footer_description', 'footer_copyright_text', 'footer_copyright_year', 'footer_background_color', 'footer_text_color', 'footer_newsletter_enabled', 'footer_newsletter_heading', 'footer_newsletter_description', 'footer_newsletter_placeholder', 'footer_newsletter_button', 'footer_newsletter_success', 'footer_newsletter_error'])->pluck('value', 'key'),
                'siteBranding' => $siteBranding,
                'footerSections' => FooterSection::query()->where('is_enabled', true)->with(['links' => fn ($query) => $query->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')])->orderBy('sort_order')->orderBy('id')->get(),
                'footerSocials' => FooterSocial::query()->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')->get(),
                'brandingSettings' => SiteSetting::query()->whereIn('key', ['website_name', 'website_logo_url', 'favicon_url', 'hero_image_url', 'hero_demo_video_url', 'hero_animation_enabled', 'hero_illustration_enabled', 'hero_illustration_animation_enabled', 'hero_illustration_animation_speed', 'hero_illustration_orbits_enabled', 'hero_illustration_platforms', 'hero_illustration_primary_color', 'hero_illustration_secondary_color', 'primary_color', 'secondary_color', 'accent_color'])->pluck('value', 'key'),
                'seoSettings' => SiteSetting::query()->whereIn('key', ['seo_site_title', 'seo_meta_description', 'seo_robots', 'seo_canonical_url', 'seo_og_title', 'seo_og_description', 'seo_twitter_card', 'seo_social_image_url', 'seo_analytics_enabled', 'google_analytics_id', 'google_tag_manager_id'])->pluck('value', 'key'),
                'availableCurrencies' => $currencyService->enabled(), 'currentCurrency' => $currencyService->current(), 'availableLocales' => config('locales.available', []), 'currentLocale' => app()->getLocale(), 'textDirection' => in_array(app()->getLocale(), config('locales.rtl', []), true) ? 'rtl' : 'ltr',
            ]);
        });

        View::composer(['layouts.auth', 'admin.auth.login', 'admin.auth.password'], function ($view) use ($fallbackSiteBranding): void {
            try {
                $siteBranding = app(SiteBrandingService::class)->settings();
            } catch (\Throwable) {
                $siteBranding = $fallbackSiteBranding;
            }

            $view->with('siteBranding', $siteBranding);
        });

        View::composer('layouts.admin', function ($view) use ($fallbackSiteBranding): void {
            try {
                $siteBranding = app(SiteBrandingService::class)->settings();
            } catch (\Throwable) {
                $siteBranding = $fallbackSiteBranding;
            }

            $view->with([
                'siteBranding' => $siteBranding,
                'unreadContactMessages' => ContactMessage::query()
                    ->whereNull('read_at')
                    ->whereNotIn('status', ['spam', 'trash'])
                    ->count(),
                'unreadAdminNotifications' => AdminNotification::query()
                    ->where('user_id', auth('admin')->id())
                    ->whereNull('read_at')
                    ->latest()
                    ->limit(8)
                    ->get(),
            ]);
        });

    }
}
