<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\SiteSetting;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Schema;

class AdvertisementService
{
    public const MODES = ['disabled', 'dummy', 'live', 'mixed'];

    public const SIZES = [
        'leaderboard' => 'Leaderboard · 728 × 90',
        'large_leaderboard' => 'Large leaderboard · 970 × 90',
        'billboard' => 'Billboard · 970 × 250',
        'medium_rectangle' => 'Medium rectangle · 300 × 250',
        'large_rectangle' => 'Large rectangle · 336 × 280',
        'wide_skyscraper' => 'Wide skyscraper · 160 × 600',
        'half_page' => 'Half page · 300 × 600',
        'mobile_banner' => 'Mobile banner · 320 × 50',
        'large_mobile_banner' => 'Large mobile banner · 320 × 100',
        'responsive' => 'Responsive in-feed',
    ];

    public const PLACEMENTS = [
        'header' => 'Below navbar',
        'top_banner' => 'Below hero',
        'below_input' => 'Below URL input',
        'below_results' => 'Below result card',
        'progress' => 'Between progress and next section',
        'between_sections' => 'Between content sections',
        'supported_heading' => 'Supported platforms · below heading',
        'supported_between' => 'Supported platforms · between rows',
        'supported_footer' => 'Supported platforms · below listing',
        'blog_heading' => 'Blog · below heading',
        'blog_between' => 'Blog · between rows',
        'blog_sidebar' => 'Blog article · sidebar',
        'in_article' => 'Blog article · between paragraphs',
        'below_article' => 'Blog article · below article',
        'footer' => 'Above footer',
        'page' => 'Page placement',
        'dashboard' => 'Customer dashboard',
        'history' => 'Download history',
    ];

    public function __construct(private readonly SubscriptionEntitlementResolver $subscriptionEntitlements) {}

    public function mode(): string
    {
        if (! Schema::hasTable('site_settings')) {
            return 'live';
        }

        $settings = SiteSetting::query()->whereIn('key', ['ads_enabled', 'dummy_ads_enabled', 'live_ads_enabled', 'ads_mode'])->pluck('value', 'key');
        $enabled = filter_var($settings['ads_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN);
        if (! $enabled) {
            return 'disabled';
        }

        $hasIndependentSettings = $settings->has('dummy_ads_enabled') || $settings->has('live_ads_enabled');
        if (! $hasIndependentSettings) {
            return match ($settings['ads_mode'] ?? 'live') {
                'dummy' => 'dummy',
                'disabled' => 'disabled',
                default => 'live',
            };
        }

        // Older installations stored the selected legacy mode before the independent controls existed.
        if (($settings['ads_mode'] ?? null) === 'dummy' && ! filter_var($settings['dummy_ads_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN) && filter_var($settings['live_ads_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN)) {
            return 'dummy';
        }

        $dummy = filter_var($settings['dummy_ads_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $live = filter_var($settings['live_ads_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN);

        return match (true) {
            $dummy && $live => 'mixed',
            $dummy => 'dummy',
            $live => 'live',
            default => 'disabled',
        };
    }

    /** @return array{enabled: bool, dummy: bool, live: bool} */
    public function settings(): array
    {
        $rows = SiteSetting::query()->whereIn('key', ['ads_enabled', 'dummy_ads_enabled', 'live_ads_enabled'])->pluck('value', 'key');
        $mode = $this->mode();
        $dummy = filter_var($rows['dummy_ads_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN);
        $live = filter_var($rows['live_ads_enabled'] ?? '0', FILTER_VALIDATE_BOOLEAN);

        $hasIndependentSettings = $rows->has('dummy_ads_enabled') || $rows->has('live_ads_enabled');
        if ($mode === 'dummy' && ! $dummy && $live) {
            $dummy = true;
            $live = false;
        } elseif (! $hasIndependentSettings && $mode === 'live') {
            $live = true;
        }

        return [
            'enabled' => filter_var($rows['ads_enabled'] ?? '1', FILTER_VALIDATE_BOOLEAN),
            'dummy' => $dummy,
            'live' => $live,
        ];
    }

    public function isVisible(?User $user = null, bool $adminPreview = false): bool
    {
        if ($adminPreview) {
            return true;
        }

        if (auth('admin')->check() || $this->mode() === 'disabled') {
            return false;
        }

        if ((bool) $this->subscriptionEntitlements->activeSubscription($user)?->plan?->ad_free) {
            return false;
        }

        return true;
    }

    /**
     * @return Collection<int, Advertisement>
     */
    public function forPlacement(string $placement, ?string $pageKey = null, bool $adminPreview = false): Collection
    {
        if (! Schema::hasTable('advertisements') || ! $this->isVisible(auth('web')->user(), $adminPreview)) {
            return new Collection;
        }

        $now = now();

        $advertisements = Advertisement::query()
            ->where('placement', $placement)
            ->when(! $adminPreview, fn ($query) => $query->where('is_enabled', true))
            ->where(fn ($query) => $query->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($query) => $query->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->orderBy('display_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (Advertisement $advertisement): bool => $adminPreview || ! $advertisement->target_pages || in_array('all', $advertisement->target_pages, true) || in_array($pageKey, $advertisement->target_pages, true))
            ->filter(fn (Advertisement $advertisement): bool => $adminPreview || $this->deviceIsEnabled($advertisement));

        if ($adminPreview) {
            return $advertisements;
        }

        $settings = $this->settings();
        $live = $settings['live'] ? $advertisements->filter(fn (Advertisement $advertisement): bool => $advertisement->isLiveProvider()) : new Collection;
        if ($live->isNotEmpty()) {
            return $live;
        }

        return $settings['dummy'] ? $advertisements->filter(fn (Advertisement $advertisement): bool => $advertisement->provider === 'dummy') : new Collection;
    }

    public function deviceIsEnabled(Advertisement $advertisement): bool
    {
        $visibility = $advertisement->device_visibility ?: 'all';

        return match ($visibility) {
            'desktop' => true,
            'mobile' => true,
            default => true,
        };
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function dummyDefaults(): array
    {
        return [
            ['name' => 'Aster · Navbar banner', 'placement' => 'header', 'target_pages' => ['all'], 'size' => 'leaderboard', 'title' => 'Small steps, beautifully made', 'description' => 'Aster keeps the tools you love close at hand.', 'display_order' => 5],
            ['name' => 'CloudCut · Homepage banner', 'placement' => 'top_banner', 'target_pages' => ['home'], 'size' => 'large_leaderboard', 'title' => 'Make every moment worth keeping', 'description' => 'CloudCut turns your favourite clips into polished memories.', 'display_order' => 10],
            ['name' => 'PixelForge · URL input', 'placement' => 'below_input', 'target_pages' => ['home'], 'size' => 'responsive', 'title' => 'Create more with PixelForge', 'description' => 'Simple creative tools for teams who move fast.', 'display_order' => 20],
            ['name' => 'Northstar · Result card', 'placement' => 'below_results', 'target_pages' => ['home'], 'size' => 'responsive', 'title' => 'A clearer path forward', 'description' => 'Northstar helps modern teams plan, focus and deliver.', 'display_order' => 30],
            ['name' => 'Luma · Progress', 'placement' => 'progress', 'target_pages' => ['home'], 'size' => 'medium_rectangle', 'title' => 'Bring your ideas into focus', 'description' => 'Luma gives your workflow a brighter, calmer home.', 'display_order' => 40],
            ['name' => 'Pico · Home sections', 'placement' => 'between_sections', 'target_pages' => ['home'], 'size' => 'responsive', 'title' => 'A little more clarity, every day', 'description' => 'Pico helps you keep the important things moving.', 'display_order' => 45],
            ['name' => 'Halo · Supported heading', 'placement' => 'supported_heading', 'target_pages' => ['supported-sites'], 'size' => 'responsive', 'title' => 'Tools that fit your flow', 'description' => 'Halo keeps your digital routine light and focused.', 'display_order' => 47],
            ['name' => 'Brightline · Platforms', 'placement' => 'supported_between', 'target_pages' => ['supported-sites'], 'size' => 'leaderboard', 'title' => 'Work beautifully with Brightline', 'description' => 'Thoughtful tools for your everyday digital life.', 'display_order' => 50],
            ['name' => 'Cedar · Supported footer', 'placement' => 'supported_footer', 'target_pages' => ['home', 'supported-sites'], 'size' => 'large_rectangle', 'title' => 'Make space for better work', 'description' => 'Cedar is a calmer place to plan your next move.', 'display_order' => 55],
            ['name' => 'Muse · Blog heading', 'placement' => 'blog_heading', 'target_pages' => ['blog'], 'size' => 'leaderboard', 'title' => 'Good ideas travel further', 'description' => 'Muse brings practical inspiration for modern creators.', 'display_order' => 57],
            ['name' => 'Fieldnote · Blog', 'placement' => 'blog_between', 'target_pages' => ['blog'], 'size' => 'responsive', 'title' => 'Ideas for a better digital day', 'description' => 'Fieldnote brings useful inspiration to your inbox.', 'display_order' => 60],
            ['name' => 'Orbit · Article sidebar', 'placement' => 'blog_sidebar', 'target_pages' => ['blog.detail'], 'size' => 'medium_rectangle', 'title' => 'Go further with Orbit', 'description' => 'A focused workspace for thoughtful teams.', 'display_order' => 70],
            ['name' => 'Vela · Article', 'placement' => 'in_article', 'target_pages' => ['blog.detail'], 'size' => 'responsive', 'title' => 'Make room for what matters', 'description' => 'Vela keeps your projects moving without the noise.', 'display_order' => 80],
            ['name' => 'Noma · Article footer', 'placement' => 'below_article', 'target_pages' => ['blog.detail'], 'size' => 'leaderboard', 'title' => 'A better way to begin', 'description' => 'Noma makes your next creative session feel effortless.', 'display_order' => 85],
            ['name' => 'Morrow · Public pages', 'placement' => 'page', 'target_pages' => ['features', 'how-it-works', 'faq', 'pricing', 'contact'], 'size' => 'responsive', 'title' => 'A smarter way to get things done', 'description' => 'Morrow makes the next step feel simple.', 'display_order' => 90],
            ['name' => 'Haven · Customer area', 'placement' => 'dashboard', 'target_pages' => ['dashboard', 'account.downloads'], 'size' => 'responsive', 'title' => 'Find your next favourite', 'description' => 'Haven brings calm, useful tools to busy days.', 'display_order' => 100],
            ['name' => 'Solace · Footer', 'placement' => 'footer', 'target_pages' => ['all'], 'size' => 'leaderboard', 'title' => 'Take a little more time for yourself', 'description' => 'Solace is made for quieter, better moments.', 'display_order' => 110],
        ];
    }
}
