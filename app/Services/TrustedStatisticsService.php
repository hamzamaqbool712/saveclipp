<?php

namespace App\Services;

use App\Models\DownloadJob;
use App\Models\LandingStatistic;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\SupportedSite;
use App\Models\User;
use App\Models\UserRating;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class TrustedStatisticsService
{
    public const CACHE_KEY = 'landing.trusted-statistics';

    /** @return array<string, string> */
    public function settings(): array
    {
        if (! Schema::hasTable('site_settings')) {
            return [];
        }

        return SiteSetting::query()->whereIn('key', $this->settingKeys())->pluck('value', 'key')->all();
    }

    /** @return array<string, mixed> */
    public function publicData(): array
    {
        $settings = $this->settings();
        if (! Schema::hasTable('landing_statistics') || ! filter_var($settings['trusted_stats_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN)) {
            return ['enabled' => false, 'cards' => []];
        }

        $refresh = max(10, min(3600, (int) ($settings['trusted_stats_refresh_interval'] ?? 60)));
        $data = Cache::remember(self::CACHE_KEY, $refresh, fn () => $this->buildData($settings));

        return $data;
    }

    public function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @param array<string, string> $settings */
    private function buildData(array $settings): array
    {
        $globalMode = in_array($settings['trusted_stats_mode'] ?? 'realtime', ['realtime', 'manual'], true) ? $settings['trusted_stats_mode'] : 'realtime';
        $values = $globalMode === 'realtime' ? $this->realTimeValues($settings) : [];
        $cards = [];

        foreach (LandingStatistic::query()->where('is_enabled', true)->orderBy('sort_order')->orderBy('id')->get() as $stat) {
            $mode = $globalMode;
            $metric = $stat->real_time_metric ?: $stat->stat_key;
            $value = $mode === 'realtime' ? ($values[$metric] ?? null) : null;
            $manualNumeric = is_numeric($stat->manual_value) ? (float) $stat->manual_value : null;
            $display = $mode === 'realtime'
                ? $this->displayValue($value, $metric, (int) $stat->decimal_precision)
                : trim(($stat->prefix ?? '').$stat->manual_value.($stat->suffix ?? ''));
            $isUnavailable = $mode === 'realtime' && $value === null;

            $cards[] = [
                'key' => $stat->stat_key,
                'title' => app(SiteBrandingService::class)->replaceLegacyBrandName($stat->title),
                'description' => app(SiteBrandingService::class)->replaceLegacyBrandName($stat->description),
                'icon' => $stat->icon,
                'icon_color' => $this->color($stat->icon_color ?: ($settings['trusted_stats_number_color'] ?? '#5b21d6')),
                'card_background' => $this->color($stat->card_background ?: ($settings['trusted_stats_card_background'] ?? '#ffffff')),
                'card_text_color' => $this->color($stat->card_text_color ?: ($settings['trusted_stats_heading_color'] ?? '#111936')),
                'metric' => $metric,
                'value' => $isUnavailable ? 'Unavailable' : $display,
                'numeric_value' => $mode === 'realtime' ? (is_numeric($value) ? (float) $value : null) : $manualNumeric,
                'prefix' => $mode === 'realtime' ? null : $stat->prefix,
                'suffix' => $mode === 'realtime' ? null : $stat->suffix,
                'animate' => (bool) ($stat->animate && filter_var($settings['trusted_stats_counter_animation'] ?? '1', FILTER_VALIDATE_BOOLEAN) && ! $isUnavailable),
                'illustrative' => $mode === 'manual',
            ];
        }

        $downloadCount = (int) ($values['videos_downloaded'] ?? 0);
        $activeUsers = (int) ($values['active_users'] ?? 0);
        $branding = app(SiteBrandingService::class);
        $heading = $branding->replaceLegacyBrandName($settings['trusted_stats_heading'] ?? 'Trusted by millions worldwide');
        if ($globalMode === 'realtime' && ($downloadCount < 1_000_000 || $activeUsers < 1_000_000)) {
            $heading = $branding->replaceLegacyBrandName($settings['trusted_stats_neutral_heading'] ?? $branding->name().' in numbers');
        }

        return [
            'enabled' => true,
            'heading' => $heading,
            'description' => $branding->replaceLegacyBrandName($settings['trusted_stats_description'] ?? 'Join users worldwide who trust '.$branding->name().' for fast, reliable video downloads.'),
            'mode' => $globalMode,
            'illustrative' => $globalMode === 'manual' || collect($cards)->contains('illustrative', true),
            'display_order' => (int) ($settings['trusted_stats_display_order'] ?? 1),
            'colors' => [
                'background' => $this->color($settings['trusted_stats_background'] ?? '#f7f5ff'),
                'heading' => $this->color($settings['trusted_stats_heading_color'] ?? '#111936'),
                'description' => $this->color($settings['trusted_stats_description_color'] ?? '#68728f'),
                'card' => $this->color($settings['trusted_stats_card_background'] ?? '#ffffff'),
                'number' => $this->color($settings['trusted_stats_number_color'] ?? '#5b21d6'),
                'border' => $this->color($settings['trusted_stats_card_border_color'] ?? '#e5e7f1'),
                'icon_background' => $this->color($settings['trusted_stats_icon_background'] ?? '#eee7ff'),
            ],
            'appearance' => [
                'gradient' => filter_var($settings['trusted_stats_gradient'] ?? '0', FILTER_VALIDATE_BOOLEAN),
                'section_padding' => max(24, min(160, (int) ($settings['trusted_stats_section_padding'] ?? 64))),
                'card_padding' => max(12, min(64, (int) ($settings['trusted_stats_card_padding'] ?? 24))),
                'card_radius' => max(8, min(40, (int) ($settings['trusted_stats_card_radius'] ?? 16))),
                'columns' => max(1, min(6, (int) ($settings['trusted_stats_columns'] ?? 4))),
                'counter_duration' => max(300, min(5000, (int) ($settings['trusted_stats_counter_duration'] ?? 900))),
            ],
            'refresh_interval' => max(10, (int) ($settings['trusted_stats_refresh_interval'] ?? 60)),
            'cards' => $cards,
        ];
    }

    /** @return array<string, int|float|null> */
    private function realTimeValues(array $settings): array
    {
        $withoutDemo = fn ($query) => $query->where(fn ($inner) => $inner->whereNull('metadata')->orWhere('metadata', 'not like', '%"fixture":true%'));
        $completed = Schema::hasTable('download_jobs') ? (clone $withoutDemo(DownloadJob::query()))->where('status', 'completed')->count() : 0;
        $failed = Schema::hasTable('download_jobs') ? (clone $withoutDemo(DownloadJob::query()))->where('status', 'failed')->count() : 0;
        $period = max(1, min(3650, (int) ($settings['trusted_stats_activity_period_days'] ?? 30)));

        return [
            'videos_downloaded' => $completed,
            'active_users' => Schema::hasTable('users') ? User::query()->where('is_admin', false)->where('updated_at', '>=', now()->subDays($period))->count() : 0,
            'success_rate' => ($completed + $failed) > 0 ? round(($completed / ($completed + $failed)) * 100, 1) : 0,
            'user_rating' => Schema::hasTable('user_ratings') ? UserRating::query()->where('is_published', true)->where(function ($query): void {
                $query->whereNull('moderation_status')->orWhere('moderation_status', 'approved');
            })->avg('rating') : null,
            'supported_platforms' => Schema::hasTable('supported_sites') ? SupportedSite::query()->where('is_enabled', true)->where('is_verified', true)->where('public_visible', true)->whereNull('archived_at')->count() : 0,
            'premium_subscribers' => Schema::hasTable('subscriptions') ? Subscription::query()->where('status', 'active')->whereHas('plan', fn ($query) => $query->where('is_free', false))->count() : 0,
        ];
    }

    private function displayValue(mixed $value, string $key, int $precision = 0): string
    {
        if ($value === null) {
            return 'No ratings yet';
        }

        if ($key === 'success_rate') {
            return number_format((float) $value, max(0, min(4, $precision ?: 1))).'%';
        }

        if ($key === 'user_rating') {
            return number_format((float) $value, 1).'/5';
        }

        return $this->compact((float) $value, $precision);
    }

    private function compact(float $value, int $precision = 0): string
    {
        if ($value >= 1_000_000) {
            return rtrim(rtrim(number_format($value / 1_000_000, 1), '0'), '.').'M+';
        }
        if ($value >= 1_000) {
            return rtrim(rtrim(number_format($value / 1_000, 1), '0'), '.').'K+';
        }

        return number_format($value, max(0, min(4, $precision)));
    }

    private function color(string $value): string
    {
        return preg_match('/^#[0-9a-f]{6}$/i', $value) ? $value : '#ffffff';
    }

    /** @return array<int, string> */
    private function settingKeys(): array
    {
        return ['trusted_stats_enabled', 'trusted_stats_heading', 'trusted_stats_description', 'trusted_stats_mode', 'trusted_stats_display_order', 'trusted_stats_background', 'trusted_stats_heading_color', 'trusted_stats_description_color', 'trusted_stats_card_background', 'trusted_stats_number_color', 'trusted_stats_card_border_color', 'trusted_stats_counter_animation', 'trusted_stats_refresh_interval', 'trusted_stats_activity_period_days', 'trusted_stats_neutral_heading', 'trusted_stats_gradient', 'trusted_stats_icon_background', 'trusted_stats_section_padding', 'trusted_stats_card_padding', 'trusted_stats_card_radius', 'trusted_stats_columns', 'trusted_stats_counter_duration'];
    }
}
