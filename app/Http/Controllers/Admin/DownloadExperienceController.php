<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DownloadFeature;
use App\Models\DownloadJob;
use App\Models\DownloadPerformanceEvent;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Services\DownloadEntitlementService;
use App\Services\DownloadErrorPresenter;
use App\Services\ResolutionLabelService;
use Database\Seeders\ResolutionLibrarySeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class DownloadExperienceController extends Controller
{
    public function index(Request $request, DownloadEntitlementService $entitlements): View|string
    {
        $tab = $this->tab($request->string('tab')->toString());
        $features = collect();
        $plans = collect();
        $settings = $this->settingsForTab($tab);
        $errorMessages = [];
        $reuseMetrics = $this->emptyReuseMetrics();

        if (in_array($tab, ['general', 'formats', 'access', 'plans', 'limits'], true)) {
            $features = $this->featuresForTab($tab);
        }

        if (in_array($tab, ['general', 'formats', 'access', 'plans', 'limits'], true)) {
            $plans = $this->activePlans();
        }

        if (in_array($tab, ['plans', 'limits'], true)) {
            $plans = $this->allPlans();
        }

        if ($tab === 'errors') {
            $errorDefaults = DownloadErrorPresenter::defaults();
            $storedErrorMessages = json_decode((string) ($settings['download_error_messages'] ?? '{}'), true) ?: [];
            $errorMessages = collect($errorDefaults)->mapWithKeys(fn (array $defaults, string $code): array => [$code => array_merge($defaults, is_array($storedErrorMessages[$code] ?? null) ? $storedErrorMessages[$code] : [])])->all();
        }

        if ($tab === 'reuse') {
            $reuseMetrics = $this->reuseMetrics();
        }

        $planFeatureAccess = [];
        if ($tab === 'plans') {
            foreach ($features as $feature) {
                foreach ($plans as $plan) {
                    $planFeatureAccess[$feature->id][$plan->id] = $entitlements->allowsPlan($feature, $plan);
                }
            }
        }

        return view('admin.download-experience.index', compact('features', 'plans', 'settings', 'tab', 'reuseMetrics', 'errorMessages', 'planFeatureAccess'))
            ->fragmentIf($request->boolean('fragment'), 'download-experience-content');
    }

    public function updateFeature(Request $request, DownloadFeature $feature): RedirectResponse
    {
        $data = $request->validate([
            'is_enabled' => ['sometimes', 'boolean'],
            'access_mode' => ['required', Rule::in(['everyone', 'registered', 'premium', 'plans', 'disabled'])],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
            'display_label' => ['nullable', 'string', 'max:80'],
            'quality_badge' => ['nullable', 'string', 'max:40'],
            'badge_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'display_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'upgrade_message' => ['nullable', 'string', 'max:255'],
            'show_lock_icon' => ['sometimes', 'boolean'],
            'show_premium_icon' => ['sometimes', 'boolean'],
            'name' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'resolution_identifier' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'pixel_width' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'pixel_height' => ['nullable', 'integer', 'min:1', 'max:50000'],
            'processing_mode' => ['nullable', Rule::in(['native_only', 'native_and_downscale', 'upscale'])],
        ]);

        if ($data['access_mode'] === 'plans' && empty($data['plan_ids'])) {
            return back()->withErrors(['plan_ids' => 'Select at least one subscription package for Specific plans access.'])->withInput();
        }

        DB::transaction(function () use ($feature, $data): void {
            $isEnabled = (bool) ($data['is_enabled'] ?? false);
            $feature->update([
                'is_enabled' => $isEnabled,
                'access_mode' => $data['access_mode'],
                'display_label' => $data['display_label'] ?? null,
                'quality_badge' => $feature->kind === 'resolution' ? ($data['quality_badge'] ?? $feature->quality_badge) : $feature->quality_badge,
                'badge_color' => $feature->kind === 'resolution' ? ($data['badge_color'] ?? $feature->badge_color) : $feature->badge_color,
                'name' => $data['name'] ?? $feature->name,
                'description' => $data['description'] ?? $feature->description,
                'display_order' => $data['display_order'],
                'upgrade_message' => $data['upgrade_message'] ?? null,
                'show_lock_icon' => (bool) ($data['show_lock_icon'] ?? false),
                'show_premium_icon' => (bool) ($data['show_premium_icon'] ?? false),
                'resolution_identifier' => $feature->kind === 'resolution' ? ($data['resolution_identifier'] ?? $feature->resolution_identifier ?? $feature->target_value) : $feature->resolution_identifier,
                'target_value' => $feature->kind === 'resolution' ? ($data['resolution_identifier'] ?? $feature->target_value) : $feature->target_value,
                'pixel_width' => $feature->kind === 'resolution' ? ($data['pixel_width'] ?? $feature->pixel_width) : $feature->pixel_width,
                'pixel_height' => $feature->kind === 'resolution' ? ($data['pixel_height'] ?? $feature->pixel_height) : $feature->pixel_height,
                'processing_mode' => $feature->kind === 'resolution' ? ($data['processing_mode'] ?? $feature->processing_mode ?? 'native_only') : $feature->processing_mode,
            ]);
            if ($data['access_mode'] === 'plans' && $isEnabled) {
                $feature->plans()->sync(collect($data['plan_ids'] ?? [])->mapWithKeys(fn (int $planId): array => [$planId => ['is_enabled' => true]])->all());
            }
        });

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', $feature->name.' access settings saved.');
    }

    public function updatePlanFeature(Request $request, Plan $plan, DownloadFeature $feature): RedirectResponse
    {
        $data = $request->validate(['is_enabled' => ['required', 'boolean']]);

        DB::table('download_experience_feature_plan')->updateOrInsert(
            ['download_experience_feature_id' => $feature->id, 'plan_id' => $plan->id],
            ['is_enabled' => $request->boolean('is_enabled'), 'created_at' => now(), 'updated_at' => now()],
        );

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', $feature->name.' access updated for '.$plan->name.'.');
    }

    public function bulkUpdatePlanFeatures(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'feature_ids' => ['required', 'array', 'min:1'],
            'feature_ids.*' => ['integer', 'distinct', 'exists:download_experience_features,id'],
            'bulk_action' => ['required', Rule::in(['enable', 'disable'])],
        ]);
        $enabled = $data['bulk_action'] === 'enable';

        DB::transaction(function () use ($data, $enabled): void {
            foreach ($data['feature_ids'] as $featureId) {
                DB::table('download_experience_feature_plan')->updateOrInsert(
                    ['download_experience_feature_id' => $featureId, 'plan_id' => $data['plan_id']],
                    ['is_enabled' => $enabled, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        });

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', count($data['feature_ids']).' package permissions updated.');
    }

    public function storeResolution(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:255'],
            'resolution_identifier' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'pixel_width' => ['required', 'integer', 'min:1', 'max:50000'],
            'pixel_height' => ['required', 'integer', 'min:1', 'max:50000'],
            'processing_mode' => ['required', Rule::in(['native_only', 'native_and_downscale', 'upscale'])],
            'is_enabled' => ['sometimes', 'boolean'],
            'access_mode' => ['required', Rule::in(DownloadEntitlementService::ACCESS_MODES)],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
            'display_order' => ['required', 'integer', 'min:0', 'max:100000'],
            'quality_badge' => ['nullable', 'string', 'max:40'],
            'badge_color' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        if ($data['access_mode'] === 'plans' && empty($data['plan_ids'])) {
            return back()->withErrors(['plan_ids' => 'Select at least one subscription package for this resolution.'])->withInput();
        }

        $identifier = strtolower(trim($data['resolution_identifier']));
        $feature = DB::transaction(function () use ($data, $identifier): DownloadFeature {
            $feature = DownloadFeature::create([
                'key' => 'resolution.'.strtolower($identifier),
                'name' => $data['name'],
                'description' => $data['description'] ?? null,
                'kind' => 'resolution',
                'target_value' => $identifier,
                'resolution_identifier' => $identifier,
                'pixel_width' => $data['pixel_width'],
                'pixel_height' => $data['pixel_height'],
                'processing_mode' => $data['processing_mode'],
                'is_enabled' => (bool) ($data['is_enabled'] ?? false),
                'access_mode' => $data['access_mode'],
                'display_order' => $data['display_order'],
                'upgrade_message' => 'Upgrade your plan to unlock this resolution.',
                'show_lock_icon' => true,
                'show_premium_icon' => $data['access_mode'] !== 'everyone',
            ]);
            $feature->plans()->sync($data['access_mode'] === 'plans' ? ($data['plan_ids'] ?? []) : []);

            return $feature;
        });

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', $feature->name.' resolution was added.');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'stripe_monthly_price_id' => ['nullable', 'string', 'max:255'],
            'stripe_annual_price_id' => ['nullable', 'string', 'max:255'],
            'is_free' => ['sometimes', 'boolean'],
            'premium_eligible' => ['sometimes', 'boolean'],
            'download_limit' => ['nullable', 'integer', 'min:0'],
            'max_video_duration' => ['nullable', 'integer', 'min:0'],
            'max_file_size' => ['nullable', 'integer', 'min:0'],
            'concurrent_downloads' => ['nullable', 'integer', 'min:0'],
            'batch_download_limit' => ['nullable', 'integer', 'min:0'],
            'preview_duration' => ['nullable', 'integer', 'min:0'],
            'file_retention_minutes' => ['nullable', 'integer', 'min:0'],
            'processing_priority' => ['nullable', 'integer', 'min:0', 'max:100'],
            'max_quality' => ['nullable', 'string', 'max:30'],
            'formats' => ['nullable', 'array'],
            'formats.*' => ['string', 'in:mp4,mp3,webm'],
            'formats_present' => ['sometimes', 'boolean'],
            'ad_free' => ['sometimes', 'boolean'],
            'priority_processing' => ['sometimes', 'boolean'],
            'bulk_downloads' => ['sometimes', 'boolean'],
            'allow_upscaling' => ['sometimes', 'boolean'],
            'processing_timeout_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'processing_memory_limit_mb' => ['nullable', 'integer', 'min:128', 'max:1048576'],
            'processing_cpu_limit_percent' => ['nullable', 'integer', 'min:1', 'max:100'],
            'queue_concurrency' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'include_lower_package_features' => ['sometimes', 'boolean'],
        ]);

        $data['currency'] = strtoupper($data['currency'] ?? $plan->currency ?? 'USD');
        $data['is_free'] = array_key_exists('is_free', $data) ? (bool) $data['is_free'] : (bool) ($plan->is_free ?? false);
        $data['premium_eligible'] = array_key_exists('premium_eligible', $data) ? (bool) $data['premium_eligible'] : (bool) ($plan->premium_eligible ?? false);
        if ($data['is_free']) {
            $data['premium_eligible'] = false;
        }
        foreach (['ad_free', 'priority_processing', 'bulk_downloads', 'allow_upscaling'] as $key) {
            $data[$key] = array_key_exists($key, $data)
                ? $request->boolean($key)
                : (bool) ($plan->{$key} ?? false);
        }
        $data['include_lower_package_features'] = array_key_exists('include_lower_package_features', $data)
            ? $request->boolean('include_lower_package_features')
            : (bool) $plan->include_lower_package_features;
        $data['formats'] = ($request->boolean('formats_present') || array_key_exists('formats', $data))
            ? array_values($data['formats'] ?? [])
            : ($plan->formats ?? []);
        $plan->update($data);

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', $plan->name.' package permissions and limits saved.');
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'download_card_heading' => ['required', 'string', 'max:120'],
            'download_card_description' => ['required', 'string', 'max:255'],
            'download_card_button_label' => ['required', 'string', 'max:60'],
            'download_card_preview_label' => ['required', 'string', 'max:60'],
            'download_card_border_radius' => ['required', 'integer', 'min:0', 'max:40'],
            'download_card_primary_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'download_card_show_share' => ['sometimes', 'boolean'],
            'download_card_show_file_size' => ['sometimes', 'boolean'],
            'download_card_show_creator' => ['sometimes', 'boolean'],
            'download_reuse_enabled' => ['sometimes', 'boolean'],
            'download_preview_enabled' => ['sometimes', 'boolean'],
            'download_priority_queue_enabled' => ['sometimes', 'boolean'],
            'download_metadata_cache_enabled' => ['sometimes', 'boolean'],
            'download_duplicate_processing_enabled' => ['sometimes', 'boolean'],
            'download_shared_reuse_enabled' => ['sometimes', 'boolean'],
            'download_metadata_cache_lifetime' => ['nullable', 'integer', 'min:1', 'max:10080'],
            'download_processed_file_retention' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'download_max_cache_storage' => ['nullable', 'integer', 'min:0'],
            'download_auto_cleanup_enabled' => ['sometimes', 'boolean'],
            'download_cache_validate_files' => ['sometimes', 'boolean'],
            'download_reuse_url_variations' => ['sometimes', 'boolean'],
            'download_resolution_auto_discovery' => ['sometimes', 'boolean'],
            'download_resolution_show_discovered' => ['sometimes', 'boolean'],
            'download_resolution_new_access' => ['sometimes', Rule::in(['everyone', 'premium', 'plans', 'disabled'])],
            'download_resolution_premium_threshold' => ['sometimes', 'integer', 'min:1', 'max:100000'],
            'download_resolution_show_locked' => ['sometimes', 'boolean'],
            'download_resolution_hide_disabled' => ['sometimes', 'boolean'],
            'download_resolution_premium_plan_ids' => ['nullable', 'array'],
            'download_resolution_premium_plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
            'download_error_messages' => ['nullable', 'array'],
            'download_error_messages.*' => ['array'],
            'download_error_messages.*.title' => ['nullable', 'string', 'max:120'],
            'download_error_messages.*.description' => ['nullable', 'string', 'max:255'],
            'download_error_messages.*.icon' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'download_error_messages.*.badge' => ['nullable', 'string', 'max:60'],
            'download_error_messages.*.action_label' => ['nullable', 'string', 'max:60'],
            'download_error_messages.*.help_message' => ['nullable', 'string', 'max:255'],
            'download_error_messages.*.contact_support' => ['sometimes', 'boolean'],
            'download_error_messages.*.retryable' => ['sometimes', 'boolean'],
        ]);

        $booleanKeys = ['download_card_show_share', 'download_card_show_file_size', 'download_card_show_creator', 'download_reuse_enabled', 'download_preview_enabled', 'download_priority_queue_enabled', 'download_metadata_cache_enabled', 'download_duplicate_processing_enabled', 'download_shared_reuse_enabled', 'download_auto_cleanup_enabled', 'download_cache_validate_files', 'download_reuse_url_variations', 'download_resolution_auto_discovery', 'download_resolution_show_discovered', 'download_resolution_show_locked', 'download_resolution_hide_disabled'];
        $integerKeys = ['download_card_border_radius', 'download_metadata_cache_lifetime', 'download_processed_file_retention', 'download_max_cache_storage'];
        $integerKeys[] = 'download_resolution_premium_threshold';
        foreach ($booleanKeys as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = $request->boolean($key);
            }
        }
        foreach ($data as $key => $value) {
            $isJson = in_array($key, ['download_resolution_premium_plan_ids', 'download_error_messages'], true);
            if ($key === 'download_error_messages') {
                $value = collect($value ?: [])->map(fn (array $message): array => [
                    'title' => trim((string) ($message['title'] ?? '')),
                    'description' => trim((string) ($message['description'] ?? '')),
                    'icon' => trim((string) ($message['icon'] ?? 'triangle-alert')),
                    'badge' => trim((string) ($message['badge'] ?? 'Error')),
                    'action_label' => trim((string) ($message['action_label'] ?? 'Try Again')),
                    'help_message' => trim((string) ($message['help_message'] ?? 'Please try again shortly.')),
                    'contact_support' => (bool) ($message['contact_support'] ?? false),
                    'retryable' => (bool) ($message['retryable'] ?? false),
                ])->all();
            }
            $jsonValue = $key === 'download_error_messages' ? $value : (is_array($value) ? array_values($value) : []);
            SiteSetting::updateOrCreate(['key' => $key], ['value' => $isJson ? json_encode($jsonValue, JSON_THROW_ON_ERROR) : (is_bool($value) ? ($value ? '1' : '0') : (string) $value), 'type' => $isJson ? 'json' : (is_bool($value) ? 'boolean' : (in_array($key, $integerKeys, true) ? 'integer' : 'string')), 'is_public' => str_starts_with($key, 'download_card_')]);
        }

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', 'Download Experience settings saved.');
    }

    public function resetDefaults(): RedirectResponse
    {
        app(ResolutionLibrarySeeder::class)->run();
        SiteSetting::updateOrCreate(['key' => 'download_error_messages'], ['value' => json_encode(DownloadErrorPresenter::defaults(), JSON_THROW_ON_ERROR), 'type' => 'json', 'is_public' => false]);
        $labels = app(ResolutionLabelService::class);
        $heights = [144, 240, 360, 480, 540, 720, 1080, 1440, 2160, 2880, 3240, 3780, 4320, 4860, 5400, 6480, 7560, 8640, 9720, 10800, 12960, 17280];

        DownloadFeature::query()->where('kind', 'resolution')->whereIn('pixel_height', $heights)->get()->each(function (DownloadFeature $feature) use ($labels, $heights): void {
            $height = (int) $feature->pixel_height;
            $badge = $labels->badgeForHeight($height);
            $feature->update([
                'name' => $height.'p'.($badge ? ' '.$badge : '').' video',
                'resolution_identifier' => $height.'p',
                'target_value' => $height.'p',
                'processing_mode' => 'native_only',
                'is_enabled' => true,
                'access_mode' => $height <= 1080 ? 'everyone' : 'premium',
                'display_label' => null,
                'badge_color' => '#8b5cf6',
                'quality_badge' => $badge,
                'show_lock_icon' => true,
                'show_premium_icon' => $height > 1080,
                'display_order' => 100 + (array_search($height, $heights, true) * 10),
            ]);
            $feature->plans()->sync([]);
        });

        $this->invalidateDownloadExperienceCache();

        return back()->with('notice', 'The resolution library has been restored to its defaults.');
    }

    private function tab(string $tab): string
    {
        return in_array($tab, ['general', 'formats', 'errors', 'access', 'plans', 'preview', 'appearance', 'reuse', 'limits'], true) ? $tab : 'general';
    }

    /** @return Collection<int, DownloadFeature> */
    private function featuresForTab(string $tab): Collection
    {
        $query = DownloadFeature::query()->orderBy('display_order')->orderBy('id');

        if ($tab === 'general') {
            return $query->select(['id', 'access_mode'])->get();
        }

        return $query->with('plans')->get();
    }

    /** @return Collection<int, Plan> */
    private function activePlans(): Collection
    {
        return Plan::query()
            ->select(['id', 'name', 'is_active', 'archived_at'])
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, Plan> */
    private function allPlans(): Collection
    {
        return Plan::query()
            ->with('downloadFeatures')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<string, string> */
    private function settingsForTab(string $tab): Collection
    {
        $appearanceKeys = [
            'download_card_heading', 'download_card_description', 'download_card_button_label',
            'download_card_preview_label', 'download_card_show_share', 'download_card_show_file_size',
            'download_card_show_creator', 'download_card_border_radius', 'download_card_primary_color',
        ];
        $tabKeys = [
            'general' => ['download_reuse_enabled', 'download_preview_enabled', 'download_priority_queue_enabled'],
            'formats' => ['download_resolution_auto_discovery', 'download_resolution_show_discovered', 'download_resolution_new_access', 'download_resolution_premium_threshold', 'download_resolution_show_locked', 'download_resolution_hide_disabled', 'download_resolution_premium_plan_ids'],
            'errors' => ['download_error_messages'],
            'preview' => ['download_preview_enabled'],
            'reuse' => ['download_reuse_enabled', 'download_metadata_cache_enabled', 'download_duplicate_processing_enabled', 'download_shared_reuse_enabled', 'download_metadata_cache_lifetime', 'download_processed_file_retention', 'download_max_cache_storage', 'download_auto_cleanup_enabled', 'download_cache_validate_files', 'download_reuse_url_variations'],
        ];
        $keys = array_values(array_unique(array_merge($appearanceKeys, $tabKeys[$tab] ?? [])));

        return collect(Cache::remember($this->cacheKey('settings-'.$tab), now()->addMinutes(5), fn (): array => SiteSetting::query()
            ->whereIn('key', $keys)
            ->pluck('value', 'key')
            ->all()));
    }

    private function cacheKey(string $suffix): string
    {
        return 'admin.download-experience.v3.'.Cache::get('admin.download-experience.version.v3', 1).'.'.$suffix;
    }

    private function invalidateDownloadExperienceCache(): void
    {
        Cache::forever('admin.download-experience.version.v3', (int) Cache::get('admin.download-experience.version.v3', 1) + 1);
    }

    /** @return array<string, int|float> */
    private function emptyReuseMetrics(): array
    {
        return ['cache_hits' => 0, 'cache_misses' => 0, 'reused_downloads' => 0, 'new_downloads' => 0, 'jobs_avoided' => 0, 'cache_hit_percentage' => 0.0, 'storage_bytes' => 0, 'average_processing_ms' => 0, 'average_cached_response_ms' => 0];
    }

    /** @return array<string, int|float> */
    private function reuseMetrics(): array
    {
        return Cache::remember($this->cacheKey('reuse-metrics'), now()->addSeconds(10), function (): array {
            $metrics = $this->emptyReuseMetrics();
            if (! Schema::hasTable('download_performance_events')) {
                return $metrics;
            }

            $events = DownloadPerformanceEvent::query();
            $metrics['cache_hits'] = (int) (clone $events)->where('event_type', 'metadata_hit')->count();
            $metrics['cache_misses'] = (int) (clone $events)->where('event_type', 'metadata_miss')->count();
            $metrics['reused_downloads'] = (int) (clone $events)->where('event_type', 'reuse_hit')->count();
            $metrics['new_downloads'] = (int) (clone $events)->where('event_type', 'new_processing')->count();
            $metrics['jobs_avoided'] = $metrics['reused_downloads'] + (int) (clone $events)->where('event_type', 'duplicate_wait')->count();
            $metadataRequests = $metrics['cache_hits'] + $metrics['cache_misses'];
            $metrics['cache_hit_percentage'] = $metadataRequests > 0 ? round($metrics['cache_hits'] / $metadataRequests * 100, 1) : 0.0;
            $metrics['average_cached_response_ms'] = (int) round((float) (clone $events)->whereIn('event_type', ['metadata_hit', 'reuse_hit'])->avg('response_time_ms'));
            if (Schema::hasTable('download_jobs')) {
                $metrics['storage_bytes'] = (int) DownloadJob::query()->where('status', 'completed')->sum('file_size');
                $metrics['average_processing_ms'] = (int) round((float) DownloadJob::query()->where('status', 'completed')->whereNotNull('processing_duration_ms')->avg('processing_duration_ms'));
            }

            return $metrics;
        });
    }
}
