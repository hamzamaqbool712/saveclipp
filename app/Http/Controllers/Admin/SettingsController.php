<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContentRestrictionSetting;
use App\Models\DownloadJob;
use App\Models\EngineProvider;
use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Services\DownloadEngineClient;
use App\Services\DownloadEngineConfigurationService;
use App\Services\DownloadProviderManager;
use App\Services\EmailConfigurationService;
use App\Services\PlatformLogoService;
use App\Services\PlatformSpreadsheetService;
use App\Services\StripeService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SettingsController extends Controller
{
    /** @var array<string, string> */
    private const SECTIONS = [
        'general' => 'General',
        'branding' => 'Website & Branding',
        'downloader' => 'Downloader',
        'engine' => 'Download Engine',
        'providers' => 'API Providers',
        'platforms' => 'Supported Platforms',
        'restrictions' => 'Content Restrictions',
        'monetization' => 'Monetization',
        'stripe' => 'Stripe Payments',
        'invoices' => 'Invoice Settings',
        'email' => 'Email & SMTP',
        'seo' => 'SEO & Analytics',
        'authentication' => 'Authentication',
        'localization' => 'Languages & Currency',
        'security' => 'Security',
        'contact-security' => 'Contact & Email Security',
        'maintenance' => 'Maintenance',
    ];

    /** @var array<string, string> */
    private const SECTION_ICONS = [
        'general' => 'settings', 'branding' => 'palette', 'downloader' => 'download-cloud', 'engine' => 'cpu',
        'providers' => 'plug', 'platforms' => 'globe-2', 'restrictions' => 'shield-alert', 'monetization' => 'circle-dollar-sign',
        'stripe' => 'credit-card', 'invoices' => 'file-text', 'email' => 'mail', 'seo' => 'chart-no-axes-combined',
        'authentication' => 'key-round', 'localization' => 'languages', 'security' => 'shield-check', 'contact-security' => 'mail-check', 'maintenance' => 'wrench',
    ];

    public function index(Request $request, StripeService $stripe, DownloadEngineConfigurationService $engineConfiguration, DownloadEngineClient $engine, EmailConfigurationService $emailConfiguration): View
    {
        $section = $this->normalizeSection($request->string('section')->toString());
        $settings = SiteSetting::query()->pluck('value', 'key');
        $siteSearch = trim($request->string('site_q')->toString());
        $siteCategory = trim($request->string('site_category')->toString());
        $siteEngine = trim($request->string('site_engine')->toString());
        $siteProvider = $request->integer('site_provider');
        $siteStatus = trim($request->string('site_status')->toString());
        $siteVerification = trim($request->string('site_verification')->toString());
        $sites = SupportedSite::query()
            ->with(['engineProvider:id,name', 'fallbackProvider:id,name'])
            ->whereNull('archived_at')
            ->when($siteSearch !== '', fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$siteSearch}%")->orWhere('domain', 'like', "%{$siteSearch}%")->orWhere('extractor_key', 'like', "%{$siteSearch}%")))
            ->when($siteCategory !== '', fn ($query) => $query->where('category', $siteCategory))
            ->when($siteEngine !== '', fn ($query) => $query->where('engine_mode', $siteEngine))
            ->when($siteProvider > 0, fn ($query) => $query->where('engine_provider_id', $siteProvider))
            ->when($siteStatus === 'enabled', fn ($query) => $query->where('is_enabled', true))
            ->when($siteStatus === 'disabled', fn ($query) => $query->where('is_enabled', false))
            ->when($siteVerification === 'verified', fn ($query) => $query->where('is_verified', true))
            ->when($siteVerification === 'unverified', fn ($query) => $query->where('is_verified', false))
            ->orderBy('sort_order')->orderBy('id')->paginate(15)->withQueryString();

        $engineHealth = null;
        if ($engine->isConfigured()) {
            try {
                $engineHealth = $engine->health();
            } catch (\Throwable) {
                $engineHealth = ['status' => 'unreachable'];
            }
        }
        if ($engineHealth && Schema::hasTable('download_jobs')) {
            $engineHealth['queued_downloads'] = DownloadJob::query()->whereIn('status', ['pending', 'analyzing', 'queued'])->count();
            $engineHealth['active_downloads'] = DownloadJob::query()->whereIn('status', ['downloading', 'processing'])->count();
            $engineHealth['failed_downloads'] = DownloadJob::query()->where('status', 'failed')->count();
        }

        $providers = EngineProvider::query()->orderBy('priority')->orderBy('name')->get();
        $providerUsage = $providers->mapWithKeys(function (EngineProvider $provider): array {
            $query = $provider->usage()->where('created_at', '>=', now()->startOfMonth());

            return [$provider->id => ['requests' => $query->count(), 'successful' => (clone $query)->where('status', 'success')->count(), 'estimated_cost' => (float) (clone $query)->sum('estimated_cost')]];
        });

        return view('admin.settings.index', [
            'section' => $section,
            'sections' => self::SECTIONS,
            'sectionIcons' => self::SECTION_ICONS,
            'settings' => $settings,
            'sites' => $sites,
            'providers' => $providers,
            'providerUsage' => $providerUsage,
            'stripe' => $stripe->settings(),
            'engine' => $engineConfiguration->current(),
            'engineHealth' => $engineHealth,
            'emailSettings' => $emailConfiguration->settings(),
            'emailReady' => $emailConfiguration->isReady(),
            'restrictionSettings' => ContentRestrictionSetting::query()->firstOrCreate(['id' => 1]),
            'siteSearch' => $siteSearch,
            'siteCategory' => $siteCategory,
            'siteEngine' => $siteEngine,
            'siteProvider' => $siteProvider,
            'siteStatus' => $siteStatus,
            'siteVerification' => $siteVerification,
            'siteCategories' => SupportedSite::query()->whereNull('archived_at')->whereNotNull('category')->distinct()->orderBy('category')->pluck('category'),
            'siteEngineModes' => SupportedSite::query()->whereNull('archived_at')->whereNotNull('engine_mode')->distinct()->orderBy('engine_mode')->pluck('engine_mode'),
        ]);
    }

    public function previewMaintenance(): View
    {
        $settings = SiteSetting::query()->pluck('value', 'key');
        $completionAt = null;
        if (! empty($settings['maintenance_completion_at'])) {
            try {
                $completionAt = CarbonImmutable::parse($settings['maintenance_completion_at'], (string) ($settings['maintenance_timezone'] ?? config('app.timezone')))->utc();
            } catch (\Throwable) {
                $completionAt = null;
            }
        }

        return view('errors.maintenance', compact('settings', 'completionAt'));
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'website_name' => ['required', 'string', 'max:100'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'maintenance_mode' => ['sometimes', 'boolean'],
            'ads_enabled' => ['sometimes', 'boolean'],
            'default_format' => ['required', 'in:mp4,mp3'],
            'free_download_limit' => ['required', 'integer', 'min:0', 'max:100000'],
            'processing_timeout' => ['required', 'integer', 'min:1', 'max:3600'],
        ]);

        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : 'string', 'is_public' => in_array($key, ['website_name', 'website_url', 'contact_email'], true)]);
        }

        $this->forgetSettingsCaches();

        return $this->settingsRedirect('general', 'Settings saved.');
    }

    public function updateSection(Request $request, string $section): RedirectResponse
    {
        $section = $this->normalizeSection($section);

        return match ($section) {
            'general' => $this->saveGeneral($request),
            'branding' => $this->saveBranding($request),
            'downloader' => $this->saveDownloader($request),
            'monetization' => $this->saveMonetization($request),
            'seo' => $this->saveSeo($request),
            'authentication' => $this->saveAuthentication($request),
            'localization' => $this->saveLocalization($request),
            'security' => $this->saveSecurity($request),
            'contact-security' => $this->saveContactSecurity($request),
            'maintenance' => $this->saveMaintenance($request),
            default => abort(404),
        };
    }

    public function updateInvoiceSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_auto_generate' => ['sometimes', 'boolean'], 'invoice_auto_email' => ['sometimes', 'boolean'],
            'invoice_number_prefix' => ['required', 'string', 'max:20'], 'invoice_next_number' => ['required', 'integer', 'min:1', 'max:999999999'],
            'invoice_company_legal_name' => ['nullable', 'string', 'max:160'], 'invoice_company_address' => ['nullable', 'string', 'max:1000'],
            'invoice_registration_number' => ['nullable', 'string', 'max:160'], 'invoice_tax_registration_number' => ['nullable', 'string', 'max:160'],
            'invoice_billing_email' => ['nullable', 'email', 'max:255'], 'invoice_default_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'invoice_default_tax_rate' => ['required', 'numeric', 'min:0', 'max:100'], 'invoice_default_payment_terms' => ['required', 'string', 'max:120'],
            'invoice_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'invoice_footer_notes' => ['nullable', 'string', 'max:2000'], 'invoice_payment_instructions' => ['nullable', 'string', 'max:2000'],
            'invoice_company_trading_name' => ['nullable', 'string', 'max:160'], 'invoice_company_telephone' => ['nullable', 'string', 'max:60'], 'invoice_company_website' => ['nullable', 'url', 'max:255'],
            'invoice_date_format' => ['required', 'in:Y-m-d,d/m/Y,m/d/Y,M j, Y'],
            'invoice_company_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'invoice_signature_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'invoice_company_stamp' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
            'invoice_pdf_template' => ['nullable', 'file', 'mimes:pdf', 'max:10240'],
        ]);
        $data['invoice_auto_generate'] = $request->boolean('invoice_auto_generate');
        $data['invoice_auto_email'] = $request->boolean('invoice_auto_email');
        foreach (['invoice_company_logo', 'invoice_signature_image', 'invoice_company_stamp', 'invoice_pdf_template'] as $upload) {
            if ($request->hasFile($upload)) {
                $data[$upload.'_path'] = $this->storePrivateInvoiceFile($request->file($upload));
            }
            unset($data[$upload]);
        }
        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? ''), 'type' => is_bool($value) ? 'boolean' : 'string']);
        }

        $this->forgetSettingsCaches();

        return back()->with('notice', 'Invoice settings saved.');
    }

    public function updateStripe(Request $request): RedirectResponse
    {
        $data = $request->validate(['stripe_enabled' => ['sometimes', 'boolean'], 'stripe_mode' => ['required', 'in:test,live'], 'stripe_publishable_key' => ['nullable', 'string', 'max:255'], 'stripe_secret_key' => ['nullable', 'string', 'max:255'], 'stripe_webhook_secret' => ['nullable', 'string', 'max:255'], 'stripe_currency' => ['required', 'string', 'size:3', 'regex:/^[a-zA-Z]{3}$/']]);
        if ($request->boolean('stripe_enabled') && (! $request->filled('stripe_publishable_key') || (! $request->filled('stripe_secret_key') && ! $request->session()->has('stripe_secret_saved')) || (! $request->filled('stripe_webhook_secret') && ! $request->session()->has('stripe_webhook_saved')))) {
            return back()->withErrors(['stripe' => 'Stripe cannot be enabled until all keys are configured.']);
        }
        foreach (['stripe_enabled' => $request->boolean('stripe_enabled'), 'stripe_mode' => $data['stripe_mode'], 'stripe_publishable_key' => $data['stripe_publishable_key'] ?? '', 'stripe_currency' => strtolower($data['stripe_currency'])] as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : 'string']);
        }
        foreach (['stripe_secret_key' => 'stripe_secret_saved', 'stripe_webhook_secret' => 'stripe_webhook_saved'] as $key => $sessionKey) {
            if ($request->filled($key)) {
                SiteSetting::updateOrCreate(['key' => $key], ['value' => Crypt::encryptString($request->string($key)->toString()), 'type' => 'encrypted']);
                $request->session()->put($sessionKey, true);
            }
        }

        $this->forgetSettingsCaches();

        return back()->with('notice', 'Stripe configuration saved.');
    }

    public function testStripe(StripeService $stripe): RedirectResponse
    {
        try {
            $connection = $stripe->testConnection();

            return back()->with('notice', 'Stripe connection verified: '.$connection['id'].'.');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['stripe' => 'Stripe connection failed: '.$exception->getMessage()]);
        }
    }

    public function updateEngine(Request $request, DownloadEngineConfigurationService $engineConfiguration, DownloadEngineClient $engine): RedirectResponse
    {
        $data = $request->validate([
            'engine_enabled' => ['sometimes', 'boolean'],
            'engine_url' => ['required_if:engine_enabled,1', 'nullable', 'url', 'max:255'],
            'engine_secret' => ['nullable', 'string', 'min:24', 'max:255'],
            'engine_max_file_size' => ['required', 'integer', 'min:1', 'max:10240'],
            'engine_max_duration' => ['required', 'integer', 'min:1', 'max:86400'],
            'engine_timeout' => ['required', 'integer', 'min:30', 'max:86400'],
            'engine_workers' => ['required', 'integer', 'min:1', 'max:32'],
            'engine_retry_limit' => ['required', 'integer', 'min:0', 'max:10'],
            'engine_file_expiration' => ['required', 'integer', 'min:5', 'max:10080'],
            'engine_cleanup_interval' => ['required', 'integer', 'min:5', 'max:1440'],
            'engine_mode' => ['required', 'in:free,paid,hybrid'],
            'engine_execution_method' => ['required', 'in:local,fastapi'],
            'engine_default_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
            'engine_hybrid_fallback_enabled' => ['sometimes', 'boolean'],
        ]);
        $current = $engineConfiguration->current();
        if ($request->boolean('engine_enabled') && ! $request->filled('engine_secret') && $current['secret'] === '') {
            return back()->withErrors(['engine_secret' => 'Enter an engine secret before enabling SaveClipp Engine.']);
        }
        $engineConfiguration->save([
            'enabled' => $request->boolean('engine_enabled'),
            'url' => $data['engine_url'] ?? '',
            'max_file_size' => $data['engine_max_file_size'],
            'max_duration' => $data['engine_max_duration'],
            'timeout' => $data['engine_timeout'],
            'workers' => $data['engine_workers'],
            'retry_limit' => $data['engine_retry_limit'],
            'file_expiration' => $data['engine_file_expiration'],
            'cleanup_interval' => $data['engine_cleanup_interval'],
            'mode' => $data['engine_mode'],
            'execution_method' => $data['engine_execution_method'],
            'default_provider_id' => $data['engine_default_provider_id'] ?? null,
            'hybrid_fallback_enabled' => $request->boolean('engine_hybrid_fallback_enabled'),
        ], $request->filled('engine_secret') ? $data['engine_secret'] : null);

        try {
            if ($engine->isConfigured()) {
                $engine->configure([
                    'max_file_size_bytes' => $data['engine_max_file_size'] * 1024 * 1024,
                    'max_duration_seconds' => $data['engine_max_duration'],
                    'download_timeout_seconds' => $data['engine_timeout'],
                    'max_concurrent_downloads' => $data['engine_workers'],
                    'file_ttl_seconds' => $data['engine_file_expiration'] * 60,
                ]);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        $this->forgetSettingsCaches();

        return back()->with('notice', 'Download engine settings saved.');
    }

    public function testEngine(DownloadEngineClient $engine): RedirectResponse
    {
        try {
            $health = $engine->health();

            return back()->with('notice', 'SaveClipp Engine connection verified ('.($health['version'] ?? 'unknown').').');
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['engine' => 'SaveClipp Engine connection failed. Check the URL, secret and service status.']);
        }
    }

    public function storeEngineProvider(Request $request): RedirectResponse
    {
        $data = $this->validatedProvider($request, true);
        EngineProvider::create($this->providerAttributes($data));

        return back()->with('notice', 'API provider added. It remains disabled until you enable and test it.');
    }

    public function updateEngineProvider(Request $request, EngineProvider $provider): RedirectResponse
    {
        $data = $this->validatedProvider($request, false);
        $attributes = $this->providerAttributes($data);
        foreach (['api_key', 'api_secret', 'request_headers'] as $secret) {
            if (! $request->filled($secret)) {
                unset($attributes[$secret]);
            }
        }
        $attributes['is_enabled'] = $provider->is_enabled;
        $attributes['health_status'] = $provider->health_status;
        $attributes['last_health_check_at'] = $provider->last_health_check_at;
        $provider->update($attributes);

        return back()->with('notice', 'API provider updated.');
    }

    public function toggleEngineProvider(EngineProvider $provider): RedirectResponse
    {
        $provider->update(['is_enabled' => ! $provider->is_enabled]);

        return back()->with('notice', "{$provider->name} availability updated.");
    }

    public function destroyEngineProvider(EngineProvider $provider): RedirectResponse
    {
        $provider->delete();

        return back()->with('notice', 'API provider removed.');
    }

    public function testEngineProvider(EngineProvider $provider, DownloadProviderManager $manager): RedirectResponse
    {
        try {
            $manager->test($provider);

            return back()->with('notice', "{$provider->name} connection verified.");
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['provider' => "{$provider->name} connection failed. Check the base URL and credentials."]);
        }
    }

    public function toggleSite(SupportedSite $site): RedirectResponse
    {
        $site->update(['is_enabled' => ! $site->is_enabled]);
        $this->forgetSettingsCaches();

        return back()->with('notice', "{$site->name} availability updated.");
    }

    public function toggleSiteFlag(Request $request, SupportedSite $site): RedirectResponse
    {
        $data = $request->validate(['flag' => ['required', Rule::in(['is_enabled', 'is_verified', 'public_visible', 'is_featured'])]]);
        $flag = $data['flag'];
        $nextValue = ! (bool) $site->{$flag};

        if ($flag === 'public_visible' && $nextValue && ! $site->is_verified) {
            return back()->withErrors(['site' => 'A platform must be verified before it can be shown publicly.']);
        }

        if ($flag === 'is_featured' && $nextValue && (! $site->is_verified || ! $site->public_visible || ! $site->is_enabled)) {
            return back()->withErrors(['site' => 'Only enabled, verified and public platforms can appear on the homepage.']);
        }

        $site->update([$flag => $nextValue]);
        $this->forgetSettingsCaches();

        return back()->with('notice', "{$site->name} {$flag} updated.");
    }

    public function storeSite(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'domain' => ['required', 'string', 'max:255', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', 'unique:supported_sites,domain'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'icon' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'category' => ['required', 'string', 'max:60'],
            'backend_key' => ['nullable', 'string', 'max:100'],
            'extractor_key' => ['nullable', 'string', 'max:120'],
            'domain_aliases' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'engine_mode' => ['sometimes', 'in:global,free,paid,hybrid,disabled'],
            'engine_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
            'fallback_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
        ]);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['is_verified'] = $request->boolean('is_verified');
        $data['public_visible'] = $request->boolean('public_visible') && $data['is_verified'];
        $data['is_featured'] = $request->boolean('is_featured');
        $data['domain_aliases'] = $this->aliases($data['domain_aliases'] ?? null);
        if ($request->hasFile('logo')) {
            $data['logo_path'] = $this->storePlatformIcon($request->file('logo'));
        }
        unset($data['logo']);
        SupportedSite::create($data);
        $this->forgetSettingsCaches();

        return back()->with('notice', 'Supported site added.');
    }

    public function updateSite(Request $request, SupportedSite $site): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'domain' => ['required', 'string', 'max:255', 'regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', Rule::unique('supported_sites', 'domain')->ignore($site->id)],
            'website_url' => ['nullable', 'url', 'max:255'],
            'icon' => ['nullable', 'string', 'max:20'],
            'logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'clear_logo' => ['sometimes', 'boolean'],
            'category' => ['required', 'string', 'max:60'],
            'backend_key' => ['nullable', 'string', 'max:100'],
            'extractor_key' => ['nullable', 'string', 'max:120'],
            'domain_aliases' => ['nullable', 'string', 'max:1000'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'engine_mode' => ['sometimes', 'in:global,free,paid,hybrid,disabled'],
            'engine_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
            'fallback_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
        ]);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['engine_mode'] = $data['engine_mode'] ?? ($site->engine_mode ?: 'global');
        $data['fallback_enabled'] = $request->boolean('fallback_enabled');
        if ($request->hasAny(['is_verified', 'public_visible', 'is_featured', 'domain_aliases'])) {
            $data['is_verified'] = $request->has('is_verified') ? $request->boolean('is_verified') : $site->is_verified;
            $data['public_visible'] = $request->has('public_visible') ? ($request->boolean('public_visible') && $data['is_verified']) : $site->public_visible;
            $data['is_featured'] = $request->has('is_featured')
                ? ($request->boolean('is_featured') && $data['is_enabled'] && $data['is_verified'] && $data['public_visible'])
                : $site->is_featured;
            $data['domain_aliases'] = $this->aliases($data['domain_aliases'] ?? null);
        }
        if ($request->boolean('clear_logo')) {
            $data['logo_path'] = null;
        } elseif ($request->hasFile('logo')) {
            $data['logo_path'] = $this->storePlatformIcon($request->file('logo'));
        }
        unset($data['logo']);
        $site->update($data);
        $this->forgetSettingsCaches();

        return back()->with('notice', 'Supported site updated.');
    }

    public function destroySite(SupportedSite $site): RedirectResponse
    {
        $site->delete();
        $this->forgetSettingsCaches();

        return back()->with('notice', 'Supported site removed.');
    }

    public function bulkSites(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'site_ids' => ['required', 'array', 'min:1'],
            'site_ids.*' => ['integer', 'exists:supported_sites,id'],
            'action' => ['required', Rule::in(['enable', 'disable', 'verify', 'unverify', 'publish', 'unpublish', 'homepage', 'hide_homepage', 'restore_logo', 'set_engine', 'set_provider', 'set_fallback_provider', 'archive', 'delete'])],
            'engine_mode' => ['nullable', 'in:global,free,paid,hybrid,disabled'],
            'engine_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
            'fallback_provider_id' => ['nullable', 'integer', 'exists:engine_providers,id'],
        ]);
        $sites = SupportedSite::query()->whereIn('id', $data['site_ids'])->get();
        foreach ($sites as $site) {
            match ($data['action']) {
                'enable' => $site->update(['is_enabled' => true]),
                'disable' => $site->update(['is_enabled' => false]),
                'verify' => $site->update(['is_verified' => true, 'verified_at' => now()]),
                'unverify' => $site->update(['is_verified' => false, 'public_visible' => false, 'verified_at' => null]),
                'publish' => $site->update(['public_visible' => $site->is_verified]),
                'unpublish' => $site->update(['public_visible' => false]),
                'homepage' => $site->update(['is_featured' => $site->is_enabled && $site->is_verified && $site->public_visible]),
                'hide_homepage' => $site->update(['is_featured' => false]),
                'restore_logo' => $site->update(['logo_path' => null]),
                'set_engine' => $site->update(['engine_mode' => $data['engine_mode'] ?: 'global']),
                'set_provider' => $site->update(['engine_provider_id' => $data['engine_provider_id'] ?: null]),
                'set_fallback_provider' => $site->update(['fallback_provider_id' => $data['fallback_provider_id'] ?: null, 'fallback_enabled' => filled($data['fallback_provider_id'] ?? null)]),
                'archive' => $site->update(['is_enabled' => false, 'public_visible' => false, 'archived_at' => now()]),
                'delete' => $site->delete(),
            };
        }
        $this->forgetSettingsCaches();

        return back()->with('notice', 'Selected platform records updated.');
    }

    public function importSites(Request $request, PlatformSpreadsheetService $spreadsheet, PlatformLogoService $logos): RedirectResponse
    {
        $data = $request->validate(['platform_file' => ['required', 'file', 'max:5120', 'mimes:csv,txt,xlsx'], 'duplicate_mode' => ['required', Rule::in(['skip', 'update', 'insert'])]]);
        $parsed = $spreadsheet->read($data['platform_file']);
        $missing = array_diff(['name', 'domain'], $parsed['headers']);
        if ($missing !== []) {
            return back()->withErrors(['platform_file' => 'Missing required columns: '.implode(', ', $missing)]);
        }
        $created = $updated = $skipped = $invalid = 0;
        foreach ($parsed['rows'] as $row) {
            $domain = $this->normalizeSiteDomain((string) ($row['domain'] ?? ''));
            if (trim((string) ($row['name'] ?? '')) === '' || ! preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/i', $domain)) {
                $invalid++;

                continue;
            }
            $site = SupportedSite::query()->where('domain', $domain)->first();
            if ($site && $data['duplicate_mode'] === 'skip') {
                $skipped++;

                continue;
            }
            $values = [
                'name' => trim((string) $row['name']),
                'domain' => $domain,
                'website_url' => trim((string) ($row['website_url'] ?? '')) ?: null,
                'category' => trim((string) ($row['category'] ?? 'Other')) ?: 'Other',
                'extractor_key' => trim((string) ($row['extractor_key'] ?? '')) ?: null,
                'domain_aliases' => $this->aliases((string) ($row['domain_aliases'] ?? '')),
                'sort_order' => is_numeric($row['display_order'] ?? null) ? (int) $row['display_order'] : 999,
                'description' => trim((string) ($row['description'] ?? '')) ?: null,
                'is_enabled' => false,
                'is_verified' => false,
                'public_visible' => false,
                'is_featured' => false,
            ];
            $importedLogo = trim((string) ($row['logo_asset'] ?? ''));
            $defaultLogo = $logos->resolve($values);
            if ($importedLogo !== '' && str_starts_with($importedLogo, '/')) {
                $values['logo_path'] = $importedLogo;
            } elseif (! $site || trim((string) $site->getRawOriginal('logo_path')) === '') {
                $values['logo_path'] = $defaultLogo;
            }
            if (! $site) {
                SupportedSite::create($values);
                $created++;
            } elseif ($data['duplicate_mode'] === 'update') {
                $site->update($values);
                $updated++;
            } else {
                $skipped++;
            }
        }
        $this->forgetSettingsCaches();

        return back()->with('notice', "Platform import complete: {$created} added, {$updated} updated, {$skipped} skipped, {$invalid} invalid.");
    }

    public function exportSites(PlatformSpreadsheetService $spreadsheet): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            echo $spreadsheet->csv(SupportedSite::query()->orderBy('sort_order')->cursor()->map(fn (SupportedSite $site): array => [
                'name' => $site->name,
                'domain' => $site->domain,
                'website_url' => $site->website_url,
                'category' => $site->category,
                'extractor_key' => $site->extractor_key,
                'domain_aliases' => implode('|', $site->domain_aliases ?: []),
                'logo_asset' => $site->logo_path,
                'enabled' => $site->is_enabled ? 1 : 0,
                'public_visible' => $site->public_visible ? 1 : 0,
                'featured' => $site->is_featured ? 1 : 0,
                'display_order' => $site->sort_order,
                'description' => $site->description,
            ]));
        }, 'supported-platforms.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function exportSitesXlsx(PlatformSpreadsheetService $spreadsheet): Response
    {
        return response($spreadsheet->xlsx($this->platformExportRows()))
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="supported-platforms.xlsx"');
    }

    public function platformTemplate(PlatformSpreadsheetService $spreadsheet): StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet): void {
            echo $spreadsheet->csv([]);
        }, 'supported-platform-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function platformTemplateXlsx(PlatformSpreadsheetService $spreadsheet): Response
    {
        return response($spreadsheet->xlsx([]))
            ->header('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->header('Content-Disposition', 'attachment; filename="supported-platform-template.xlsx"');
    }

    /** @return iterable<array<string, mixed>> */
    private function platformExportRows(): iterable
    {
        return SupportedSite::query()->orderBy('sort_order')->cursor()->map(fn (SupportedSite $site): array => [
            'name' => $site->name,
            'domain' => $site->domain,
            'website_url' => $site->website_url,
            'category' => $site->category,
            'extractor_key' => $site->extractor_key,
            'domain_aliases' => implode('|', $site->domain_aliases ?: []),
            'logo_asset' => $site->logo_path,
            'enabled' => $site->is_enabled ? 1 : 0,
            'public_visible' => $site->public_visible ? 1 : 0,
            'featured' => $site->is_featured ? 1 : 0,
            'display_order' => $site->sort_order,
            'description' => $site->description,
        ]);
    }

    private function saveGeneral(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'website_name' => ['required', 'string', 'max:100'],
            'brand_tagline' => ['nullable', 'string', 'max:160'],
            'website_slug' => ['nullable', 'alpha_dash', 'max:120'],
            'marketing_headline' => ['nullable', 'string', 'max:180'],
            'brand_description' => ['nullable', 'string', 'max:1000'],
            'website_url' => ['nullable', 'url', 'max:255'],
            'contact_email' => ['nullable', 'email', 'max:255'],
            'locale_default' => ['nullable', 'in:'.implode(',', array_keys(config('locales.available', [])))],
            'currency_default' => ['nullable', 'in:'.implode(',', array_column(config('currencies.available', []), 'code'))],
            'timezone' => ['required', 'timezone'],
        ]);

        $data['locale_default'] ??= (string) SiteSetting::query()->where('key', 'locale_default')->value('value') ?: config('locales.default', 'en');
        $data['currency_default'] ??= (string) SiteSetting::query()->where('key', 'currency_default')->value('value') ?: 'USD';

        $this->persistSettings($data, ['website_name', 'website_url', 'contact_email', 'brand_tagline', 'website_slug', 'marketing_headline', 'brand_description', 'locale_default', 'currency_default']);

        return $this->settingsRedirect('general', 'General settings saved.');
    }

    private function saveLocalization(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency_default' => ['required', 'in:'.implode(',', array_column(config('currencies.available', []), 'code'))],
            'currency_enabled' => ['required', 'string', 'max:2000'],
            'currency_rates' => ['nullable', 'json', 'max:10000'],
            'locale_default' => ['required', 'in:'.implode(',', array_keys(config('locales.available', [])))],
            'locale_enabled' => ['required', 'string', 'max:1000'],
        ]);
        $enabledCurrencies = array_values(array_intersect(array_column(config('currencies.available', []), 'code'), array_map('strtoupper', preg_split('/[,\s]+/', $data['currency_enabled']) ?: [])));
        $enabledLocales = array_values(array_intersect(array_keys(config('locales.available', [])), preg_split('/[,\s]+/', $data['locale_enabled']) ?: []));
        abort_if(! in_array($data['currency_default'], $enabledCurrencies, true) || ! in_array($data['locale_default'], $enabledLocales, true), 422, 'Default currency and language must be enabled.');
        $data['currency_enabled'] = implode(',', $enabledCurrencies);
        $data['locale_enabled'] = implode(',', $enabledLocales);
        $this->persistSettings($data);

        return $this->settingsRedirect('localization', 'Language and currency settings saved.');
    }

    private function saveBranding(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'website_logo_url' => ['nullable', 'string', 'max:2048', 'regex:/^(?:https?:\\/\\/|\\/)/'],
            'favicon_url' => ['nullable', 'string', 'max:2048', 'regex:/^(?:https?:\\/\\/|\\/)/'],
            'primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'website_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,svg', 'max:2048'],
            'favicon' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp,ico,svg', 'max:1024'],
        ]);

        if ($request->hasFile('website_logo')) {
            $data['website_logo_url'] = $this->storeBrandingFile($request->file('website_logo'));
        }
        if ($request->hasFile('favicon')) {
            $data['favicon_url'] = $this->storeBrandingFile($request->file('favicon'));
        }
        unset($data['website_logo'], $data['favicon']);
        $this->persistSettings($data, ['website_logo_url', 'favicon_url', 'primary_color', 'secondary_color', 'accent_color']);

        return $this->settingsRedirect('branding', 'Website branding saved.');
    }

    private function saveDownloader(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'default_format' => ['required', 'in:mp4,mp3,webm'],
            'free_download_limit' => ['required', 'integer', 'min:0', 'max:100000'],
            'processing_timeout' => ['required', 'integer', 'min:1', 'max:3600'],
            'max_concurrent_downloads' => ['required', 'integer', 'min:1', 'max:100'],
        ]);
        $data['allow_guest_downloads'] = $request->boolean('allow_guest_downloads');

        $this->persistSettings($data);

        return $this->settingsRedirect('downloader', 'Downloader settings saved.');
    }

    private function saveMonetization(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ad_network' => ['nullable', 'string', 'max:80'],
            'ad_header_code' => ['nullable', 'string', 'max:20000'],
            'ad_footer_code' => ['nullable', 'string', 'max:20000'],
            'ads_mode' => ['required', 'in:disabled,dummy,live'],
            'dummy_ads_enabled' => ['sometimes', 'boolean'],
            'live_ads_enabled' => ['sometimes', 'boolean'],
        ]);
        $data['ads_enabled'] = $request->boolean('ads_enabled');
        $data['dummy_ads_enabled'] = $request->has('dummy_ads_enabled') ? $request->boolean('dummy_ads_enabled') : $data['ads_mode'] === 'dummy';
        $data['live_ads_enabled'] = $request->has('live_ads_enabled') ? $request->boolean('live_ads_enabled') : $data['ads_mode'] === 'live';
        if ($data['ads_mode'] === 'disabled') {
            $data['ads_enabled'] = false;
        }

        $this->persistSettings($data);

        return $this->settingsRedirect('monetization', 'Monetization settings saved.');
    }

    private function saveSeo(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'seo_site_title' => ['required', 'string', 'max:160'],
            'seo_meta_description' => ['required', 'string', 'max:320'],
            'seo_keywords' => ['nullable', 'string', 'max:500'],
            'seo_robots' => ['required', Rule::in(['index,follow', 'noindex,follow', 'noindex,nofollow'])],
            'seo_canonical_url' => ['nullable', 'url', 'max:255'],
            'google_analytics_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'google_tag_manager_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_-]+$/'],
            'seo_og_title' => ['nullable', 'string', 'max:160'], 'seo_og_description' => ['nullable', 'string', 'max:320'],
            'seo_twitter_card' => ['required', 'in:summary,summary_large_image'],
            'seo_sitemap_enabled' => ['sometimes', 'boolean'], 'seo_analytics_enabled' => ['sometimes', 'boolean'],
            'seo_index_enabled' => ['sometimes', 'boolean'], 'seo_follow_enabled' => ['sometimes', 'boolean'],
            'seo_robots_txt' => ['nullable', 'string', 'max:10000'], 'seo_social_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:4096'],
        ]);

        $data['seo_analytics_enabled'] = $request->boolean('seo_analytics_enabled');
        $data['seo_sitemap_enabled'] = $request->boolean('seo_sitemap_enabled');
        $data['seo_index_enabled'] = $request->boolean('seo_index_enabled');
        $data['seo_follow_enabled'] = $request->boolean('seo_follow_enabled');
        if ($request->hasFile('seo_social_image')) {
            $data['seo_social_image_url'] = $this->storeBrandingFile($request->file('seo_social_image'));
        }
        unset($data['seo_social_image']);
        $data['seo_robots'] = ($data['seo_index_enabled'] ? 'index' : 'noindex').','.($data['seo_follow_enabled'] ? 'follow' : 'nofollow');

        $this->persistSettings($data);

        return $this->settingsRedirect('seo', 'SEO and analytics settings saved.');
    }

    private function saveAuthentication(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'session_lifetime' => ['required', 'integer', 'min:5', 'max:43200'],
            'password_min_length' => ['required', 'integer', 'min:8', 'max:128'],
            'social_login_providers' => ['nullable', 'string', 'max:500'],
            'auth_sidebar_logo_url' => ['nullable', 'string', 'max:2048', 'regex:/^(?:https?:\/\/|\/)/'],
            'auth_brand_subtitle' => ['required', 'string', 'max:100'],
            'auth_sidebar_heading' => ['required', 'string', 'max:120'],
            'auth_sidebar_highlight' => ['required', 'string', 'max:40'],
            'auth_sidebar_description' => ['required', 'string', 'max:300'],
            'auth_login_heading' => ['required', 'string', 'max:120'],
            'auth_login_description' => ['required', 'string', 'max:240'],
            'auth_register_heading' => ['required', 'string', 'max:120'],
            'auth_register_description' => ['required', 'string', 'max:240'],
            'auth_button_label' => ['required', 'string', 'max:60'],
        ]);
        $data['allow_registration'] = $request->boolean('allow_registration');
        $data['require_email_verification'] = $request->boolean('require_email_verification');
        $data['social_login_enabled'] = $request->boolean('social_login_enabled');
        $data['auth_animation_enabled'] = $request->boolean('auth_animation_enabled');
        $data['auth_illustration_enabled'] = $request->boolean('auth_illustration_enabled');
        $data['auth_platform_logos_enabled'] = $request->boolean('auth_platform_logos_enabled');

        $this->persistSettings($data);

        return $this->settingsRedirect('authentication', 'Authentication settings saved.');
    }

    private function saveSecurity(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'max_login_attempts' => ['required', 'integer', 'min:1', 'max:20'],
            'lockout_minutes' => ['required', 'integer', 'min:1', 'max:1440'],
            'admin_session_timeout' => ['required', 'integer', 'min:5', 'max:43200'],
            'audit_log_retention_days' => ['required', 'integer', 'min:1', 'max:3650'],
        ]);
        $data['require_strong_passwords'] = $request->boolean('require_strong_passwords');
        $data['force_https'] = $request->boolean('force_https');
        $data['security_headers_enabled'] = $request->boolean('security_headers_enabled');

        $this->persistSettings($data);

        return $this->settingsRedirect('security', 'Security settings saved.');
    }

    private function saveContactSecurity(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'contact_captcha_provider' => ['required', 'in:none,turnstile,recaptcha'],
            'contact_captcha_site_key' => ['nullable', 'string', 'max:500'],
            'contact_otp_expiration' => ['required', 'integer', 'min:2', 'max:60'],
            'contact_otp_resend_cooldown' => ['required', 'integer', 'min:15', 'max:3600'],
            'contact_otp_max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'contact_max_submissions_ip' => ['required', 'integer', 'min:1', 'max:100'],
            'contact_max_submissions_email' => ['required', 'integer', 'min:1', 'max:50'],
            'contact_max_subject_length' => ['required', 'integer', 'min:20', 'max:500'],
            'contact_max_message_length' => ['required', 'integer', 'min:100', 'max:20000'],
            'contact_email_blacklist' => ['nullable', 'string', 'max:20000'],
            'contact_domain_blacklist' => ['nullable', 'string', 'max:20000'],
            'contact_ip_blacklist' => ['nullable', 'string', 'max:20000'],
            'contact_email_allowlist' => ['nullable', 'string', 'max:20000'],
            'contact_captcha_secret' => ['nullable', 'string', 'max:500'],
        ]);
        foreach (['contact_require_email_verification', 'contact_block_disposable_emails', 'contact_validate_email_domain', 'contact_spam_protection', 'contact_duplicate_detection', 'contact_suspicious_url_filtering', 'contact_spam_keyword_filtering', 'contact_spam_quarantine'] as $key) {
            $data[$key] = $request->boolean($key);
        }
        if (! $request->filled('contact_captcha_secret')) {
            unset($data['contact_captcha_secret']);
        } else {
            $data['contact_captcha_secret'] = Crypt::encryptString($data['contact_captcha_secret']);
        }
        $this->persistSettings($data);

        return $this->settingsRedirect('contact-security', 'Contact and email security settings saved.');
    }

    public function resetContactSecurity(): RedirectResponse
    {
        $defaults = [
            'contact_captcha_site_key' => '',
            'contact_require_email_verification' => '1', 'contact_block_disposable_emails' => '1', 'contact_validate_email_domain' => '1', 'contact_spam_protection' => '1', 'contact_captcha_provider' => 'none', 'contact_otp_expiration' => '10', 'contact_otp_resend_cooldown' => '60', 'contact_otp_max_attempts' => '5', 'contact_max_submissions_ip' => '5', 'contact_max_submissions_email' => '3', 'contact_duplicate_detection' => '1', 'contact_suspicious_url_filtering' => '1', 'contact_spam_keyword_filtering' => '1', 'contact_email_blacklist' => '', 'contact_domain_blacklist' => "mailinator.com\ntemp-mail.org\n10minutemail.com\nguerrillamail.com", 'contact_ip_blacklist' => '', 'contact_email_allowlist' => '', 'contact_spam_quarantine' => '1', 'contact_max_subject_length' => '180', 'contact_max_message_length' => '4000', 'contact_data_retention_days' => '365',
        ];
        foreach ($defaults as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $value, 'type' => is_numeric($value) ? 'integer' : 'string', 'is_public' => false]);
        }
        SiteSetting::updateOrCreate(['key' => 'contact_captcha_secret'], ['value' => Crypt::encryptString(''), 'type' => 'encrypted', 'is_public' => false]);

        return $this->settingsRedirect('contact-security', 'Contact security defaults restored.');
    }

    private function saveMaintenance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'maintenance_heading' => ['required', 'string', 'max:160'],
            'maintenance_message' => ['required', 'string', 'max:500'],
            'maintenance_allowed_ips' => ['nullable', 'string', 'max:2000'],
            'maintenance_completion_at' => ['nullable', 'date'], 'maintenance_timezone' => ['required', 'timezone'],
            'maintenance_support_email' => ['nullable', 'email', 'max:255'],
            'maintenance_background_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'], 'maintenance_accent_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'maintenance_logo_url' => ['nullable', 'string', 'max:2048'], 'maintenance_icon' => ['required', 'string', 'max:40'],
            'maintenance_retry_after' => ['required', 'integer', 'min:60', 'max:86400'],
            'maintenance_background_image' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:5120'],
        ]);
        $data['maintenance_mode'] = $request->boolean('maintenance_mode');
        $data['maintenance_show_admin_link'] = $request->boolean('maintenance_show_admin_link');
        $data['maintenance_auto_reopen'] = $request->boolean('maintenance_auto_reopen');
        $data['maintenance_countdown_enabled'] = $request->boolean('maintenance_countdown_enabled');
        $data['maintenance_social_links'] = $request->boolean('maintenance_social_links');
        $data['maintenance_footer_enabled'] = $request->boolean('maintenance_footer_enabled');
        if ($request->hasFile('maintenance_background_image')) {
            $data['maintenance_background_image_url'] = $this->storeBrandingFile($request->file('maintenance_background_image'));
        }
        unset($data['maintenance_background_image']);
        if (! empty($data['maintenance_completion_at'])) {
            $data['maintenance_completion_at'] = CarbonImmutable::parse($data['maintenance_completion_at'], $data['maintenance_timezone'])->toIso8601String();
        }

        $this->persistSettings($data);

        return $this->settingsRedirect('maintenance', 'Maintenance settings saved.');
    }

    private function storeBrandingFile(UploadedFile $file): string
    {
        $path = $file->store('branding', 'public');

        return Storage::disk('public')->url($path);
    }

    private function storePrivateInvoiceFile(UploadedFile $file): string
    {
        return $file->store('invoices/settings', 'local');
    }

    private function storePlatformIcon(UploadedFile $file): string
    {
        $contents = $file->get();
        if (strtolower($file->getClientOriginalExtension()) === 'svg') {
            $contents = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $contents) ?? $contents;
            $contents = preg_replace('/\s(on\w+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $contents) ?? $contents;
            $contents = preg_replace('/javascript\s*:/i', '', $contents) ?? $contents;
        }
        $path = 'platforms/'.str()->uuid().'.'.strtolower($file->getClientOriginalExtension());
        Storage::disk('public')->put($path, $contents);

        return Storage::disk('public')->url($path);
    }

    /** @param array<string, mixed> $values */
    private function persistSettings(array $values, array $publicKeys = []): void
    {
        foreach ($values as $key => $value) {
            $type = match (true) {
                is_bool($value) => 'boolean',
                is_int($value) => 'integer',
                is_float($value) => 'decimal',
                default => 'string',
            };

            SiteSetting::updateOrCreate(
                ['key' => $key],
                ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) ($value ?? ''), 'type' => $type, 'is_public' => in_array($key, $publicKeys, true)],
            );
        }

        $this->forgetSettingsCaches();
    }

    private function settingsRedirect(string $section, string $message): RedirectResponse
    {
        return redirect()->route('admin.settings.index', ['section' => $section])->with('notice', $message);
    }

    private function normalizeSection(string $section): string
    {
        return array_key_exists($section, self::SECTIONS) ? $section : 'general';
    }

    /** @return list<string> */
    private function aliases(?string $value): array
    {
        return array_values(array_unique(array_filter(array_map(fn (string $alias): string => $this->normalizeSiteDomain($alias), preg_split('/[|,\s]+/', trim((string) $value)) ?: []))));
    }

    private function normalizeSiteDomain(string $value): string
    {
        $value = trim(strtolower($value));
        if (! str_starts_with($value, 'http://') && ! str_starts_with($value, 'https://')) {
            $value = 'https://'.$value;
        }

        return preg_replace('/^www\./', '', (string) parse_url($value, PHP_URL_HOST)) ?: '';
    }

    private function forgetSettingsCaches(): void
    {
        Cache::forget('email.settings');
        Cache::forget('marketing.settings');
        Cache::forget('trusted.statistics.public');
    }

    /** @return array<string, mixed> */
    private function validatedProvider(Request $request, bool $creating): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'provider_type' => ['required', 'in:custom_rest,rapidapi_compatible'],
            'base_url' => ['required', 'url', 'max:255', 'starts_with:https://'],
            'api_key' => [$creating ? 'required_if:auth_method,bearer,api_key_header,rapidapi' : 'nullable', 'string', 'max:1000'],
            'api_secret' => ['nullable', 'string', 'max:1000'],
            'api_host' => ['nullable', 'string', 'max:255'],
            'auth_method' => ['required', 'in:none,bearer,api_key_header,rapidapi'],
            'request_headers' => ['nullable', 'json', 'max:10000'],
            'analysis_endpoint' => ['nullable', 'string', 'max:255'],
            'download_endpoint' => ['nullable', 'string', 'max:255'],
            'http_method' => ['required', 'in:GET,POST'],
            'timeout_seconds' => ['required', 'integer', 'min:5', 'max:300'],
            'retry_limit' => ['required', 'integer', 'min:0', 'max:5'],
            'daily_request_limit' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'monthly_request_limit' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'estimated_cost_per_request' => ['required', 'numeric', 'min:0', 'max:1000'],
            'monthly_spending_limit' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'request_mapping' => ['nullable', 'json', 'max:10000'],
            'response_mapping' => ['nullable', 'json', 'max:10000'],
            'supported_platforms' => ['nullable', 'string', 'max:1000'],
            'priority' => ['required', 'integer', 'min:0', 'max:10000'],
        ]);
    }

    /** @param array<string, mixed> $data @return array<string, mixed> */
    private function providerAttributes(array $data): array
    {
        return ['name' => $data['name'], 'provider_type' => $data['provider_type'], 'base_url' => rtrim($data['base_url'], '/'), 'api_key' => $data['api_key'] ?? null, 'api_secret' => $data['api_secret'] ?? null, 'api_host' => $data['api_host'] ?? null, 'auth_method' => $data['auth_method'], 'request_headers' => ! empty($data['request_headers']) ? json_decode($data['request_headers'], true, 512, JSON_THROW_ON_ERROR) : [], 'analysis_endpoint' => $data['analysis_endpoint'] ?? null, 'download_endpoint' => $data['download_endpoint'] ?? null, 'http_method' => $data['http_method'], 'timeout_seconds' => $data['timeout_seconds'], 'retry_limit' => $data['retry_limit'], 'daily_request_limit' => $data['daily_request_limit'] ?? null, 'monthly_request_limit' => $data['monthly_request_limit'] ?? null, 'estimated_cost_per_request' => $data['estimated_cost_per_request'], 'monthly_spending_limit' => $data['monthly_spending_limit'] ?? null, 'request_mapping' => ! empty($data['request_mapping']) ? json_decode($data['request_mapping'], true, 512, JSON_THROW_ON_ERROR) : [], 'response_mapping' => ! empty($data['response_mapping']) ? json_decode($data['response_mapping'], true, 512, JSON_THROW_ON_ERROR) : [], 'supported_platforms' => array_values(array_filter(array_map('trim', explode(',', (string) ($data['supported_platforms'] ?? ''))))), 'priority' => $data['priority'], 'is_enabled' => false];
    }
}
