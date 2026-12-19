<?php

namespace App\Http\Controllers;

use App\Models\AdvancedMediaDevicePreset;
use App\Models\AdvancedMediaTool;
use App\Models\BlogArticle;
use App\Models\BlogArticleView;
use App\Models\Coupon;
use App\Models\Faq;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Services\AdvancedMediaToolService;
use App\Services\ContactSecurityService;
use App\Services\ContactVerificationService;
use App\Services\CurrencyService;
use App\Services\CustomerSubscriptionService;
use App\Services\DownloadEntitlementService;
use App\Services\PlatformLogoService;
use App\Services\RatingService;
use App\Services\SiteBrandingService;
use App\Services\TrustedStatisticsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MarketingController extends Controller
{
    public function __construct(private readonly TrustedStatisticsService $trustedStatistics, private readonly DownloadEntitlementService $entitlements, private readonly SiteBrandingService $branding, private readonly RatingService $ratings, private readonly PlatformLogoService $platformLogos, private readonly CurrencyService $currencies, private readonly AdvancedMediaToolService $mediaTools, private readonly CustomerSubscriptionService $subscriptions) {}

    public function home(): View
    {
        return view('marketing.home', [...$this->sharedMarketingData(), 'downloadEntitlements' => $this->entitlements->publicConfiguration(auth('web')->user()), 'downloadFormats' => $this->entitlements->publicFormatOptions(auth('web')->user())]);
    }

    public function features(): View
    {
        return $this->page('features', 'Built for a better workflow', 'Everything You Need to Download with Confidence', 'Fast processing, clear format choices and secure handling for content you own or are authorized to use.');
    }

    public function pricing(): View
    {
        return view('marketing.pricing', [...$this->sharedMarketingData(), 'section' => 'pricing', 'eyebrow' => 'Simple, transparent plans', 'title' => 'Simple Plans. More Possibilities.', 'intro' => 'Choose the plan that works for you.']);
    }

    public function supportedSites(): View
    {
        return $this->page('sites', 'Supported platforms', 'Supported Platforms', 'Find your favourite platform.');
    }

    public function faq(): View
    {
        return $this->page('faq', 'Help Center', 'Questions, answered', 'Find clear answers about quality, supported platforms, privacy and plans.');
    }

    public function contact(): View
    {
        return $this->page('contact', 'Support from a real team', 'Contact Us', 'Have a question, need technical assistance, or want to learn more about '.$this->branding->name().'? Our team is here to help.');
    }

    public function legalPage(string $slug): View
    {
        abort_unless(in_array($slug, ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'], true), 404);
        $page = Schema::hasTable('pages') ? Page::query()->where('slug', $slug)->where('status', 'published')->where('is_enabled', true)->first() : null;
        abort_unless($page, 404);

        $page->setAttribute('content', $this->sanitizeLegalHtml((string) $page->content));
        $page->setAttribute('header_subtitle', $this->branding->replaceLegacyBrandName((string) $page->header_subtitle));
        $page->setAttribute('title', $this->branding->replaceLegacyBrandName((string) $page->title));
        $page->setAttribute('description', $this->branding->replaceLegacyBrandName((string) $page->description));
        $page->setAttribute('meta_title', $this->branding->replaceLegacyBrandName((string) $page->meta_title));

        return view('marketing.legal', [...$this->sharedMarketingData(), 'page' => $page, 'title' => $page->meta_title ?: $page->title, 'seoMetaDescription' => $page->meta_description ?: $page->description, 'canonicalUrl' => $page->canonical_url ?: route($page->slug), 'seoRobots' => $page->robots_index ? 'index,follow' : 'noindex,nofollow', 'ogTitle' => $page->meta_title ?: $page->title, 'ogDescription' => $page->meta_description ?: $page->description]);
    }

    public function contactSubmit(Request $request, ContactSecurityService $security, ContactVerificationService $verification): RedirectResponse|JsonResponse
    {
        $settings = $security->settings();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            'subject' => ['required', 'string', 'max:'.$settings['contact_max_subject_length']],
            'message' => ['required', 'string', 'max:'.$settings['contact_max_message_length']],
            'website' => ['nullable', 'string', 'max:0'],
            'captcha_token' => ['nullable', 'string', 'max:4096'],
        ]);
        if (filled($data['website'] ?? null)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'We could not accept this request.'], 422)
                : back()->withErrors(['message' => 'We could not accept this request.']);
        }

        if (! $settings['contact_require_email_verification']) {
            $message = $verification->acceptWithoutVerification($request, $data);

            return $request->expectsJson()
                ? response()->json(['message' => 'Your message has been received.', 'reference' => $message->reference])
                : redirect()->route('contact')->with('contact_notice', 'Thanks — your message has been received. Reference: '.$message->reference);
        }
        $result = $verification->start($request, $data);
        if ($request->expectsJson()) {
            return response()->json(['verification_required' => true, 'token' => $result['token'], 'expires_at' => $result['expires_at'], 'message' => 'Check your email for a verification code.']);
        }

        return back()->with('contact_verification', $result)->with('contact_notice', 'Check your email for a verification code to finish sending your message.');
    }

    public function contactVerify(Request $request, ContactVerificationService $verification): RedirectResponse|JsonResponse
    {
        $data = $request->validate(['token' => ['required', 'uuid'], 'code' => ['required', 'digits:6']]);
        $message = $verification->verify($request, $data['token'], $data['code']);
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Your message has been received.', 'reference' => $message->reference]);
        }

        return redirect()->route('contact')->with('contact_notice', 'Thanks — your message has been received. Reference: '.$message->reference);
    }

    public function contactResend(Request $request, ContactVerificationService $verification): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255'], 'subject' => ['required', 'string', 'max:180'], 'message' => ['required', 'string', 'max:4000'], 'website' => ['nullable', 'string', 'max:0'], 'captcha_token' => ['nullable', 'string', 'max:4096']]);
        if (filled($data['website'] ?? null)) {
            throw ValidationException::withMessages(['message' => 'We could not accept this request.']);
        }
        $result = $verification->start($request, $data);

        return response()->json(['verification_required' => true, 'token' => $result['token'], 'expires_at' => $result['expires_at'], 'message' => 'A new verification code has been sent.']);
    }

    public function newsletter(Request $request): RedirectResponse
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:255']]);
        if (Schema::hasTable('newsletter_subscribers')) {
            NewsletterSubscriber::updateOrCreate(['email' => $data['email']], ['status' => 'active', 'subscribed_at' => now(), 'unsubscribed_at' => null]);
        }

        $message = Schema::hasTable('site_settings')
            ? SiteSetting::where('key', 'footer_newsletter_success')->value('value')
            : null;

        return back()->with('newsletter_notice', $message ?: 'You are on the list. We will only send useful product updates.');
    }

    public function blog(Request $request): View
    {
        $search = Str::of($request->string('q')->trim())->limit(100)->toString();
        $category = $request->string('category')->trim()->toString();
        $articles = collect($this->articles())
            ->when($search !== '', fn ($collection) => $collection->filter(fn (array $article) => Str::contains(Str::lower($article['title'].' '.$article['excerpt'].' '.$article['category']), Str::lower($search))))
            ->when($category !== '' && $category !== 'All', fn ($collection) => $collection->where('category', $category))
            ->values();
        $page = max(1, $request->integer('page', 1));
        $paginator = new LengthAwarePaginator($articles->forPage($page, 6)->values(), $articles->count(), 6, $page, ['path' => route('blog'), 'query' => $request->query()]);

        return view('marketing.blog', [...$this->sharedMarketingData(), 'articles' => $paginator, 'categories' => collect($this->articles())->pluck('category')->unique()->values(), 'search' => $search, 'category' => $category]);
    }

    public function blogDetail(string $slug): View
    {
        $article = collect($this->articles())->firstWhere('slug', $slug);
        abort_unless($article, 404);

        if (! empty($article['id']) && request()->session()->get('viewed_blog_'.$article['id']) !== true) {
            BlogArticle::query()->whereKey($article['id'])->increment('views_count');
            BlogArticleView::create(['blog_article_id' => $article['id'], 'visitor_hash' => hash('sha256', request()->ip().'|'.request()->userAgent().'|'.now()->toDateString()), 'referrer' => Str::limit((string) request()->headers->get('referer'), 500, ''), 'user_agent' => Str::limit((string) request()->userAgent(), 500, '')]);
            request()->session()->put('viewed_blog_'.$article['id'], true);
        }

        return view('marketing.blog-detail', [...$this->sharedMarketingData(), 'article' => $article, 'title' => ($article['meta_title'] ?? null) ?: $article['title'], 'seoMetaDescription' => ($article['meta_description'] ?? null) ?: $article['excerpt'], 'canonicalUrl' => ($article['canonical_url'] ?? null) ?: route('blog.detail', $article['slug']), 'ogTitle' => ($article['og_title'] ?? null) ?: $article['title'], 'ogDescription' => ($article['og_description'] ?? null) ?: $article['excerpt'], 'ogImage' => $article['og_image'] ?? ($article['featured_image'] ?? null), 'seoRobots' => (($article['robots_index'] ?? true) ? 'index' : 'noindex').','.((($article['robots_follow'] ?? true)) ? 'follow' : 'nofollow')]);
    }

    public function sitemap(): Response
    {
        $articles = Schema::hasTable('blog_articles') ? BlogArticle::query()->whereIn('status', ['published', 'scheduled'])->where('robots_index', true)->whereNotNull('published_at')->where('published_at', '<=', now())->get(['slug', 'updated_at']) : collect();

        return response()->view('marketing.sitemap', ['articles' => $articles])->header('Content-Type', 'application/xml');
    }

    private function page(string $section, string $eyebrow, string $title, string $intro): View
    {
        return view('marketing.page', [...$this->sharedMarketingData(), 'section' => $section, 'eyebrow' => $eyebrow, 'title' => $title, 'intro' => $intro]);
    }

    private function sharedMarketingData(): array
    {
        $displayCurrency = $this->currencies->current();
        $plans = Schema::hasTable('plans') ? Plan::with('downloadFeatures')->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->get()->map(fn (Plan $plan) => ['slug' => $plan->slug, 'name' => $plan->name, 'icon' => $plan->icon ?: ($plan->is_free ? 'zap' : ($plan->is_featured ? 'crown' : 'briefcase-business')), 'description' => $plan->description, 'price' => (string) $plan->monthly_price, 'monthly_price' => (string) $plan->monthly_price, 'annual_price' => (string) $plan->annual_price, 'currency' => $plan->currency ?: 'USD', 'is_free' => (bool) $plan->is_free, 'period' => $plan->is_free ? 'forever' : 'month', 'featured' => $plan->is_featured, 'savings_percent' => $plan->monthly_price > 0 ? max(0, round((1 - ((float) $plan->annual_price / ((float) $plan->monthly_price * 12))) * 100)) : 0, 'features' => $this->planFeatures($plan), 'limits' => ['download_limit' => $plan->download_limit, 'max_quality' => $plan->max_quality, 'formats' => is_array($plan->formats) ? implode(', ', $plan->formats) : $plan->formats, 'bulk_downloads' => (bool) $plan->bulk_downloads, 'ad_free' => (bool) $plan->ad_free, 'priority_processing' => (bool) $plan->priority_processing, 'team_access' => $plan->team_access ? ($plan->max_team_members ?: true) : false]])->all() : collect(config('viddownloader.plans'))->map(fn (array $plan) => [...$plan, 'slug' => Str::slug($plan['name']), 'currency' => $plan['currency'] ?? 'USD', 'is_free' => $plan['is_free'] ?? ($plan['name'] === 'Free'), 'icon' => $plan['icon'] ?? (($plan['name'] ?? '') === 'Free' ? 'zap' : 'crown'), 'savings_percent' => 0, 'limits' => []])->all();
        if (Schema::hasTable('supported_sites')) {
            $platforms = fn () => SupportedSite::query()
                ->where('is_enabled', true)
                ->where('is_verified', true)
                ->where('public_visible', true)
                ->whereNull('archived_at');

            $supportedSites = $platforms()
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->toArray();
            $homepageSites = $platforms()
                ->where('is_featured', true)
                ->orderBy('sort_order')
                ->orderBy('id')
                ->get()
                ->toArray();

            // Keep the section useful for existing installations where the
            // older platform records were never assigned a homepage flag.
            // This does not expose disabled, unverified or private records.
            if ($homepageSites === []) {
                $homepageSites = $platforms()
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->limit(14)
                    ->get()
                    ->toArray();
            }

        } else {
            $supportedSites = collect(config('viddownloader.supported_sites'))
                ->map(fn (array $site): array => [...$site, 'logo_path' => $site['logo_path'] ?? $this->platformLogos->resolve($site)])
                ->all();
            $homepageSites = array_slice($supportedSites, 0, 8);
        }
        $catalogSites = collect(config('viddownloader.supported_sites'))
            ->map(fn (array $site): array => [...$site, 'logo_path' => $site['logo_path'] ?? $this->platformLogos->resolve($site)])
            ->all();
        $supportedSites = collect($supportedSites)
            ->concat($catalogSites)
            ->unique(fn (array $site): string => strtolower((string) ($site['domain'] ?? $site['name'] ?? '')))
            ->values()
            ->all();
        $plans = collect($plans)->map(function (array $plan) use ($displayCurrency): array {
            $sourceCurrency = (string) ($plan['currency'] ?? 'USD');
            $plan['price'] = number_format($this->currencies->convert($plan['monthly_price'] ?? 0, $sourceCurrency, $displayCurrency), 2);
            $plan['monthly_price'] = $this->currencies->convert($plan['monthly_price'] ?? 0, $sourceCurrency, $displayCurrency);
            $plan['annual_price'] = $this->currencies->convert($plan['annual_price'] ?? 0, $sourceCurrency, $displayCurrency);
            $plan['currency'] = $displayCurrency;

            return $plan;
        })->all();
        $activePlan = null;
        if (auth('web')->check() && Schema::hasTable('subscriptions')) {
            $activePlan = $this->subscriptions->activeSubscription(auth('web')->user())?->plan;
        }
        $activePlanIdentifier = Str::lower((string) ($activePlan?->slug ?: $activePlan?->name ?: 'free'));
        $navCta = match (true) {
            Str::contains($activePlanIdentifier, 'business') => ['label' => 'Manage Subscription', 'url' => route('account.subscription')],
            Str::contains($activePlanIdentifier, 'pro') => ['label' => 'Upgrade Plan', 'url' => route('pricing')],
            default => ['label' => 'Get Premium', 'url' => route('pricing')],
        };
        $promotion = null;
        if (Schema::hasTable('coupons')) {
            $coupon = Coupon::query()
                ->where('is_active', true)
                ->where(function ($query): void {
                    $query->whereNull('starts_at')->orWhere('starts_at', '<=', now());
                })
                ->where(function ($query): void {
                    $query->whereNull('ends_at')->orWhere('ends_at', '>=', now());
                })
                ->where(function ($query): void {
                    $query->whereNull('max_redemptions')->orWhereColumn('redemptions', '<', 'max_redemptions');
                })
                ->latest('id')
                ->first(['code', 'discount_type', 'discount_value']);

            if ($coupon) {
                $promotion = [
                    'code' => $coupon->code,
                    'label' => $coupon->discount_type === 'percentage'
                        ? 'Save '.rtrim(rtrim(number_format((float) $coupon->discount_value, 2), '0'), '.').'%'
                        : 'Special offer',
                ];
            }
        }
        $faqs = Schema::hasTable('faqs') ? Faq::where('status', 'published')->orderBy('sort_order')->get(['question', 'answer', 'category'])->toArray() : config('viddownloader.faqs');
        $faqs = collect($faqs)->map(fn (array $faq): array => [
            ...$faq,
            'question' => $this->branding->replaceLegacyBrandName((string) ($faq['question'] ?? '')),
            'answer' => $this->branding->replaceLegacyBrandName((string) ($faq['answer'] ?? '')),
        ])->all();
        $downloadCardSettings = Schema::hasTable('site_settings')
            ? SiteSetting::query()->whereIn('key', [
                'download_card_heading', 'download_card_description', 'download_card_button_label',
                'download_card_preview_label', 'download_card_show_share', 'download_card_show_file_size',
                'download_card_show_creator', 'download_card_border_radius', 'download_card_primary_color',
                'download_reuse_enabled', 'download_preview_enabled',
            ])->pluck('value', 'key')->all()
            : [];
        $contactSettings = Schema::hasTable('site_settings')
            ? SiteSetting::query()->whereIn('key', ['contact_support_email', 'contact_business_email', 'contact_support_hours', 'contact_response_time', 'contact_captcha_provider', 'contact_captcha_site_key'])->pluck('value', 'key')->all()
            : [];
        $advancedTools = Schema::hasTable('advanced_media_tools')
            ? AdvancedMediaTool::query()->where('is_enabled', true)->where('show_on_landing', true)->orderBy('sort_order')->orderBy('id')->limit(30)->get(['slug', 'name', 'icon', 'category', 'allowed_formats'])
            : collect();
        $playlistBatchTool = Schema::hasTable('advanced_media_tools')
            ? AdvancedMediaTool::query()->with('plans:id,name')->where('is_enabled', true)->where('operation', 'batch')->orderBy('sort_order')->orderBy('id')->first()
            : null;
        $playlistBatch = $playlistBatchTool ? [
            'canUse' => $this->mediaTools->canUse($playlistBatchTool, request()->user('web')),
            'requiredPlan' => $this->mediaTools->requiredPlan($playlistBatchTool)?->name,
            'analyzeUrl' => route('advanced-media.batch.analyze', $playlistBatchTool),
            'startUrl' => route('advanced-media.batch.start'),
            'statusTemplate' => route('advanced-media.batch.status', ['batch' => '__BATCH__']),
            'cancelTemplate' => route('advanced-media.batch.item.cancel', ['batch' => '__BATCH__', 'item' => '__ITEM__']),
            'retryTemplate' => route('advanced-media.batch.item.retry', ['batch' => '__BATCH__', 'item' => '__ITEM__']),
            'fileTemplate' => route('advanced-media.batch.item.file', ['batch' => '__BATCH__', 'item' => '__ITEM__']),
            'zipTemplate' => route('advanced-media.batch.zip', ['batch' => '__BATCH__']),
        ] : null;
        $playlistDevicePresets = Schema::hasTable('advanced_media_device_presets')
            ? $this->mediaTools->presets(request()->user('web'))->map(fn (AdvancedMediaDevicePreset $preset): array => ['slug' => $preset->slug, 'name' => $preset->name, 'icon' => $preset->icon, 'settings' => $preset->settings])->values()->all()
            : [];

        return ['plans' => $plans, 'supportedSites' => $supportedSites, 'homepageSites' => $homepageSites, 'promotion' => $promotion, 'faqs' => $faqs, 'trustedStatistics' => $this->trustedStatistics->publicData(), 'ratingSettings' => $this->ratings->publicSettings(), 'downloadCardSettings' => $downloadCardSettings, 'contactSettings' => $contactSettings, 'advancedTools' => $advancedTools, 'playlistBatch' => $playlistBatch, 'playlistDevicePresets' => $playlistDevicePresets, 'currentCurrency' => $displayCurrency, 'navCta' => $navCta];
    }

    private function planFeatures(Plan $plan): array
    {
        $downloadFeatures = $plan->downloadFeatures
            ->filter(function ($feature) use ($plan): bool {
                if (! $feature->is_enabled || $feature->access_mode === 'disabled') {
                    return false;
                }

                return $feature->access_mode === 'everyone'
                    || ($feature->access_mode === 'premium' && $plan->premium_eligible && ! $plan->is_free)
                    || $feature->access_mode === 'plans';
            })
            ->map(fn ($feature): string => $feature->display_label ?: $feature->name)
            ->all();

        return array_values(array_unique(array_filter([
            $plan->download_limit ? "{$plan->download_limit} downloads per day" : 'Unlimited downloads',
            $plan->max_quality ? "Quality up to {$plan->max_quality}" : null,
            $plan->ad_free ? 'Ad-free experience' : 'With advertisements',
            $plan->priority_processing ? 'Priority processing' : null,
            $plan->bulk_downloads ? 'Bulk downloads' : null,
            $plan->team_access ? "Team access up to {$plan->max_team_members} users" : null,
            ...$downloadFeatures,
        ])));
    }

    /**
     * @return array<int, array{slug: string, category: string, title: string, date: string, excerpt: string, body: string}>
     */
    private function articles(): array
    {
        $managed = Schema::hasTable('blog_articles') ? BlogArticle::query()->with('author:id,name')->whereIn('status', ['published', 'scheduled'])->whereNotNull('published_at')->where('published_at', '<=', now())->where('robots_index', true)->latest('published_at')->get() : collect();
        if ($managed->isNotEmpty()) {
            return $managed->map(fn (BlogArticle $article) => [
                'id' => $article->id,
                'slug' => $article->slug,
                'category' => $article->category ?: 'General',
                'title' => $this->branding->replaceLegacyBrandName($article->title),
                'date' => $article->published_at->format('F j, Y'),
                'excerpt' => $this->branding->replaceLegacyBrandName($article->excerpt),
                'body' => $this->branding->replaceLegacyBrandName($article->body),
                'meta_title' => $this->branding->replaceLegacyBrandName($article->meta_title ?: $article->title),
                'meta_description' => $this->branding->replaceLegacyBrandName($article->meta_description ?: $article->excerpt),
                'canonical_url' => $article->canonical_url,
                'og_image' => $article->og_image ?: $article->featured_image,
                'robots_index' => $article->robots_index,
                'robots_follow' => $article->robots_follow,
                'featured_image' => $article->featured_image,
                'author' => $article->author?->name ?: $this->branding->name().' Team',
                'published_at' => $article->published_at,
                'updated_at' => $article->updated_at,
            ])->all();
        }

        return [
            ['slug' => 'quality-guide', 'category' => 'Product guide', 'title' => 'How to choose the right format and quality', 'date' => 'December 10, 2026', 'excerpt' => 'A practical way to think about file type, resolution and where the finished video will be used.', 'body' => 'Start with the purpose of the file, not the largest number in the menu. MP4 is the practical choice for broad compatibility, while higher resolutions make the most sense when the original source and your final destination support them.'],
            ['slug' => 'responsible-downloading', 'category' => 'Trust & safety', 'title' => 'A responsible approach to downloading video', 'date' => 'December 4, 2026', 'excerpt' => 'Why clear source validation and respect for access controls belong in the product experience.', 'body' => $this->branding->name().' is designed for content you own or are authorized to use. We validate sources, avoid access restrictions and keep the product clear about what it can and cannot process.'],
        ];
    }

    private function sanitizeLegalHtml(string $html): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/\s(on\w+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/javascript\s*:/i', '', $html) ?? $html;

        return strip_tags($html, '<h2><h3><h4><h5><h6><p><ul><ol><li><a><strong><em><u><s><blockquote><table><thead><tbody><tr><th><td><br><hr>');
    }
}
