<?php

namespace App\Services;

use App\Models\SiteSetting;
use App\Models\UserRating;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class RatingService
{
    public const SETTINGS_CACHE_KEY = 'ratings.settings';

    /** @var array<string, string> */
    private const DEFAULTS = [
        'ratings_enabled' => '1', 'ratings_homepage_link_visible' => '1', 'ratings_auto_popup_enabled' => '0',
        'ratings_guest_enabled' => '1', 'ratings_popup_delay_ms' => '0', 'ratings_cooldown_hours' => '720',
        'ratings_feedback_enabled' => '1', 'ratings_feedback_required' => '0',
        'ratings_popup_heading' => 'How was your experience?', 'ratings_popup_description' => "We'd love to hear your feedback!",
        'ratings_submit_label' => 'Submit Rating', 'ratings_not_now_label' => 'Not now',
        'ratings_thank_you_heading' => 'Thank you for your feedback!', 'ratings_thank_you_description' => 'Your feedback helps us improve SaveClipp.',
        'ratings_star_color' => '#8b5cf6', 'ratings_animation_duration' => '400',
    ];

    /** @return array<string, string> */
    public function settings(): array
    {
        return Cache::remember(self::SETTINGS_CACHE_KEY, 300, function (): array {
            if (! Schema::hasTable('site_settings')) {
                return self::DEFAULTS;
            }

            return [...self::DEFAULTS, ...SiteSetting::query()->whereIn('key', array_keys(self::DEFAULTS))->pluck('value', 'key')->all()];
        });
    }

    /** @return array<string, bool|int|string> */
    public function publicSettings(): array
    {
        $settings = $this->settings();

        return [
            'enabled' => $this->boolean($settings['ratings_enabled']), 'homepage_link_visible' => $this->boolean($settings['ratings_homepage_link_visible']),
            'auto_popup_enabled' => $this->boolean($settings['ratings_auto_popup_enabled']), 'guest_enabled' => $this->boolean($settings['ratings_guest_enabled']),
            'popup_delay_ms' => $this->integer($settings['ratings_popup_delay_ms'], 0, 60000), 'feedback_enabled' => $this->boolean($settings['ratings_feedback_enabled']),
            'feedback_required' => $this->boolean($settings['ratings_feedback_required']), 'popup_heading' => $settings['ratings_popup_heading'],
            'popup_description' => $settings['ratings_popup_description'], 'submit_label' => $settings['ratings_submit_label'],
            'not_now_label' => $settings['ratings_not_now_label'], 'thank_you_heading' => $settings['ratings_thank_you_heading'],
            'thank_you_description' => $settings['ratings_thank_you_description'],
            'star_color' => preg_match('/^#[0-9a-f]{6}$/i', $settings['ratings_star_color']) ? $settings['ratings_star_color'] : '#8b5cf6',
            'animation_duration' => $this->integer($settings['ratings_animation_duration'], 200, 1000),
        ];
    }

    public function forgetCache(): void
    {
        Cache::forget(self::SETTINGS_CACHE_KEY);
        Cache::forget(TrustedStatisticsService::CACHE_KEY);
    }

    public function average(): ?float
    {
        if (! Schema::hasTable('user_ratings')) {
            return null;
        }

        $average = UserRating::query()->where('is_published', true)->where(function ($query): void {
            $query->whereNull('moderation_status')->orWhere('moderation_status', 'approved');
        })->avg('rating');

        return $average === null ? null : round((float) $average, 1);
    }

    /** @return array{total:int, average:float|null, today:int, distribution:array<int,int>} */
    public function summary(): array
    {
        $query = UserRating::query()->where('is_published', true)->where(function ($builder): void {
            $builder->whereNull('moderation_status')->orWhere('moderation_status', 'approved');
        });
        $distribution = array_fill(1, 5, 0);
        foreach ((clone $query)->selectRaw('rating, COUNT(*) as total')->groupBy('rating')->pluck('total', 'rating') as $rating => $total) {
            $distribution[(int) $rating] = (int) $total;
        }

        return ['total' => (clone $query)->count(), 'average' => $this->average(), 'today' => (clone $query)->whereDate('created_at', today())->count(), 'distribution' => $distribution];
    }

    private function boolean(string $value): bool
    {
        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    private function integer(string $value, int $min, int $max): int
    {
        return max($min, min($max, (int) $value));
    }
}
