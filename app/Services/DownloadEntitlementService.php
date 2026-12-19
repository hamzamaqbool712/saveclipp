<?php

namespace App\Services;

use App\Models\DownloadFeature;
use App\Models\DownloadJob;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class DownloadEntitlementService
{
    public const ACCESS_MODES = ['everyone', 'registered', 'premium', 'plans', 'disabled'];

    /** @var Collection<int, Plan>|null */
    private ?Collection $permissionPlans = null;

    /**
     * Resolve one feature for the current viewer.
     *
     * @return array<string, mixed>
     */
    public function resolve(string $key, ?User $user = null): array
    {
        $feature = $this->features()->firstWhere('key', $key);
        if (! $feature) {
            return $this->fallbackDecision($key, $user);
        }

        $plans = $feature->relationLoaded('plans') ? $feature->plans : $feature->plans()->where('is_active', true)->whereNull('archived_at')->get();
        $activePlans = $this->activePlans($user);
        $allowed = false;

        if (! $feature->is_enabled || $feature->access_mode === 'disabled') {
            $allowed = false;
        } elseif ($feature->access_mode === 'everyone') {
            $allowed = ! $user || $activePlans->isEmpty() || $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $plans));
        } elseif ($feature->access_mode === 'registered') {
            $allowed = $user !== null && ($activePlans->isEmpty() || $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $plans)));
        } elseif ($feature->access_mode === 'premium') {
            $allowed = $activePlans->contains(fn (Plan $plan): bool => $plan->premium_eligible && ! $plan->is_free && $this->planAllowsFeature($feature, $plan, $plans));
        } elseif ($feature->access_mode === 'plans') {
            $allowed = $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $plans));
        }

        if ($allowed && $feature->kind === 'resolution' && $user && ! $this->planAllowsResolution($feature, $activePlans)) {
            $allowed = false;
        }

        return [
            'key' => $feature->key,
            'name' => $feature->name,
            'description' => $feature->description,
            'kind' => $feature->kind,
            'target_value' => $feature->target_value,
            'enabled' => (bool) $feature->is_enabled,
            'allowed' => $allowed,
            'access_mode' => $feature->access_mode,
            'label' => $this->accessLabel($feature, $plans),
            'display_label' => $feature->display_label ?: $this->accessLabel($feature, $plans),
            'upgrade_message' => $feature->upgrade_message ?: 'Upgrade your plan to unlock this feature.',
            'show_lock_icon' => (bool) $feature->show_lock_icon,
            'show_premium_icon' => (bool) $feature->show_premium_icon,
            'eligible_plans' => $this->planPayload($this->eligiblePlans($feature, $plans)),
        ];
    }

    /**
     * Return feature access data safe for the public download UI.
     *
     * @return array<string, array<string, mixed>>
     */
    public function publicConfiguration(?User $user = null): array
    {
        return $this->features()->mapWithKeys(fn (DownloadFeature $feature): array => [$feature->key => $this->resolve($feature->key, $user)])->all();
    }

    /**
     * Return the formats enabled by the administrator for the public downloader.
     * Source availability is evaluated after analysis; this list only describes
     * the formats the engine is configured to offer.
     *
     * @return list<array<string, mixed>>
     */
    public function publicFormatOptions(?User $user = null): array
    {
        $fallbacks = [
            ['value' => 'mp4', 'label' => 'MP4', 'detail' => 'Video', 'icon' => 'video'],
            ['value' => 'mp3', 'label' => 'MP3', 'detail' => 'Audio', 'icon' => 'music-2'],
        ];
        if (! Schema::hasTable('download_experience_features')) {
            return $fallbacks;
        }

        return $this->features()
            ->filter(fn (DownloadFeature $feature): bool => $feature->kind === 'format' && $feature->is_enabled && $feature->access_mode !== 'disabled')
            ->map(function (DownloadFeature $feature) use ($user): array {
                $value = strtolower((string) $feature->target_value);
                $defaults = match ($value) {
                    'mp3' => ['label' => 'MP3', 'detail' => 'Audio', 'icon' => 'music-2'],
                    'webm' => ['label' => 'WebM', 'detail' => 'Video', 'icon' => 'video'],
                    default => ['label' => strtoupper($value), 'detail' => 'Video', 'icon' => 'video'],
                };

                return [
                    'value' => $value,
                    'label' => $feature->display_label ?: $defaults['label'],
                    'detail' => $defaults['detail'],
                    'icon' => $defaults['icon'],
                    'access' => $this->resolve($feature->key, $user),
                ];
            })
            ->filter(fn (array $option): bool => in_array($option['value'], ['mp4', 'mp3', 'webm'], true))
            ->unique('value')
            ->values()
            ->all();
    }

    public function can(string $key, ?User $user = null): bool
    {
        return (bool) $this->resolve($key, $user)['allowed'];
    }

    public function allowsPlan(DownloadFeature $feature, Plan $plan): bool
    {
        $plans = $feature->relationLoaded('plans') ? $feature->plans : $feature->plans()->where('is_active', true)->whereNull('archived_at')->get();

        return $feature->is_enabled && $feature->access_mode !== 'disabled' && $this->planAllowsFeature($feature, $plan, $plans);
    }

    /**
     * Validate package-specific processing limits before a job is queued.
     * A zero or null value means unlimited for the optional limits.
     *
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $option
     */
    public function downloadLimitError(User $user, array $metadata, array $option, int $activeDownloads): ?string
    {
        $plans = $this->activePlans($user);
        if ($plans->isEmpty()) {
            return null;
        }

        $limit = function (string $column) use ($plans): int {
            if ($plans->contains(fn (Plan $plan): bool => (int) ($plan->{$column} ?? 0) === 0)) {
                return 0;
            }

            return (int) $plans->max(fn (Plan $plan): int => (int) ($plan->{$column} ?? 0));
        };

        $dailyLimit = $limit('download_limit');
        if ($dailyLimit > 0 && Schema::hasTable('download_jobs')) {
            $usedToday = DownloadJob::query()
                ->where('user_id', $user->id)
                ->where('created_at', '>=', today())
                ->where('created_at', '<', today()->copy()->addDay())
                ->whereNotIn('status', ['failed', 'cancelled'])
                ->count();
            if ($usedToday >= $dailyLimit) {
                return 'Your daily download limit has been reached. Upgrade your plan or try again tomorrow.';
            }
        }

        $concurrentLimit = $limit('concurrent_downloads');
        if ($concurrentLimit > 0 && $activeDownloads >= $concurrentLimit) {
            return 'Your subscription has reached its concurrent download limit.';
        }

        $queueLimit = $limit('queue_concurrency');
        if ($queueLimit > 0 && $activeDownloads >= $queueLimit) {
            return 'Your subscription queue is currently at capacity. Please try again shortly.';
        }

        $durationLimit = $limit('max_video_duration');
        if ($durationLimit > 0 && (int) ($metadata['duration'] ?? 0) > $durationLimit) {
            return 'This video is longer than your subscription allows.';
        }

        $fileSizeLimit = $limit('max_file_size');
        if ($fileSizeLimit > 0 && (int) ($option['filesize'] ?? $option['filesize_approx'] ?? 0) > $fileSizeLimit) {
            return 'This file is larger than your subscription allows.';
        }

        return null;
    }

    public function fileRetentionMinutes(?User $user): ?int
    {
        $plans = $this->activePlans($user);
        if ($plans->isEmpty() || $plans->contains(fn (Plan $plan): bool => ! $plan->file_retention_minutes)) {
            return null;
        }

        return (int) $plans->max(fn (Plan $plan): int => (int) $plan->file_retention_minutes);
    }

    public function optionFeatureKey(string $format, array $option): ?string
    {
        if ($format === 'mp3' && Schema::hasTable('download_experience_features')) {
            $bitrate = (int) ($option['bitrate'] ?? 0);
            if ($bitrate > 0) {
                $feature = DownloadFeature::query()->where('kind', 'audio_bitrate')->whereIn('target_value', [$bitrate.'k', $bitrate.' kbps', (string) $bitrate])->first();
                if ($feature) {
                    return $feature->key;
                }
            }
        }

        $resolutionIdentifier = (string) ($option['resolution_identifier'] ?? '');
        $optionHeight = (int) ($option['height'] ?? 0);
        $optionWidth = (int) ($option['width'] ?? 0);
        if ($format !== 'mp3' && ($resolutionIdentifier !== '' || $optionHeight > 0) && Schema::hasTable('download_experience_features') && Schema::hasColumn('download_experience_features', 'pixel_height')) {
            return $this->ensureResolutionFeature($resolutionIdentifier, $optionWidth, $optionHeight)?->key;
        }

        $label = Str::lower((string) ($option['label'] ?? ''));
        $height = (int) ($option['height'] ?? 0);
        if ($format === 'mp3') {
            preg_match('/(\d{2,3})\s*(?:kbps|k)/', $label.' '.Str::lower((string) ($option['abr'] ?? '')), $matches);

            return isset($matches[1]) ? 'audio_bitrate.'.((int) $matches[1]).'k' : null;
        }

        if ($height <= 0 && preg_match('/(\d{3,4})\s*p/', $label, $matches)) {
            $height = (int) $matches[1];
        }
        if ($height <= 0) {
            return null;
        }

        return $this->ensureResolutionFeature(null, (int) ($option['width'] ?? 0), $height)?->key;
    }

    /**
     * Match analyzed source streams to administrator-configured resolutions.
     * Synthetic downscale/upscale choices retain the real source format id and
     * carry the requested target separately so a client cannot invent a stream.
     *
     * @param  list<array<string, mixed>>  $sourceOptions
     * @return list<array<string, mixed>>
     */
    public function decorateVideoOptions(array $sourceOptions, ?User $user = null): array
    {
        if (! Schema::hasTable('download_experience_features') || ! Schema::hasColumn('download_experience_features', 'pixel_height')) {
            return array_values($sourceOptions);
        }

        foreach ($sourceOptions as $sourceOption) {
            if (is_array($sourceOption) && (int) ($sourceOption['height'] ?? 0) > 0) {
                $this->ensureResolutionFeature(
                    (string) ($sourceOption['resolution_identifier'] ?? ''),
                    (int) ($sourceOption['width'] ?? 0),
                    (int) $sourceOption['height'],
                );
            }
        }

        $features = DownloadFeature::query()
            ->where('kind', 'resolution')
            ->where('is_enabled', true)
            ->when($this->setting('download_resolution_hide_disabled', true), fn ($query) => $query->where('is_enabled', true))
            ->when(! $this->setting('download_resolution_show_discovered', true), fn ($query) => $query->where('is_discovered', false))
            ->whereNotNull('pixel_height')
            ->orderBy('pixel_height')
            ->orderBy('pixel_width')
            ->get();
        if ($features->isEmpty()) {
            return array_values($sourceOptions);
        }

        $sources = collect($sourceOptions)
            ->filter(fn (mixed $option): bool => is_array($option) && (int) ($option['height'] ?? 0) > 0 && (string) ($option['value'] ?? '') !== '')
            ->sortBy(fn (array $option): int => (int) ($option['height'] ?? 0))
            ->values();
        if ($sources->isEmpty()) {
            return array_values($sourceOptions);
        }

        $decorated = [];
        foreach ($features as $feature) {
            $targetHeight = (int) $feature->pixel_height;
            $access = $this->resolve($feature->key, $user);
            $native = $sources->first(fn (array $option): bool => (int) ($option['height'] ?? 0) === $targetHeight && ((int) ($option['width'] ?? 0) === 0 || (int) ($feature->pixel_width ?? 0) === 0 || (int) ($option['width'] ?? 0) === (int) $feature->pixel_width));
            $native ??= $sources->first(fn (array $option): bool => (int) ($option['height'] ?? 0) === $targetHeight);
            if ($native) {
                $decorated[] = $this->resolutionOption($native, $feature, $access, 'native');

                continue;
            }

            $source = $sources->first(fn (array $option): bool => (int) ($option['height'] ?? 0) > $targetHeight);
            if ($source && $feature->processing_mode === 'native_and_downscale') {
                $decorated[] = $this->resolutionOption($source, $feature, $access, 'downscale');

                continue;
            }

            $source = $sources->last();
            if ($source && $feature->processing_mode === 'upscale' && $targetHeight > (int) ($source['height'] ?? 0) && $this->canUpscale($user)) {
                $decorated[] = $this->resolutionOption($source, $feature, $access, 'upscale');
            }
        }

        $decorated = collect($decorated)->sortBy(fn (array $option): array => [(int) ($option['target_height'] ?? $option['height'] ?? 0), (int) ($option['target_width'] ?? $option['width'] ?? 0)]);
        if (! $this->setting('download_resolution_show_locked', true)) {
            $decorated = $decorated->filter(fn (array $option): bool => (bool) data_get($option, 'access.allowed', true));
        }

        return $decorated->values()->all();
    }

    /**
     * Expose administrator-configured MP3 output bitrates when the source has
     * an audio-bearing stream. FFmpeg performs the authorized conversion.
     *
     * @param  list<array<string, mixed>>  $sourceOptions
     * @return list<array<string, mixed>>
     */
    public function decorateAudioOptions(array $sourceOptions, ?User $user = null): array
    {
        if (! Schema::hasTable('download_experience_features')) {
            return array_values($sourceOptions);
        }

        $features = DownloadFeature::query()
            ->where('kind', 'audio_bitrate')
            ->where('is_enabled', true)
            ->orderBy('display_order')
            ->orderBy('id')
            ->get();
        if ($features->isEmpty()) {
            return array_values($sourceOptions);
        }

        $source = collect($sourceOptions)->filter(function (mixed $option): bool {
            if (! is_array($option) || (string) ($option['value'] ?? '') === '') {
                return false;
            }

            $codec = collect([$option['audio_codec'] ?? null, $option['acodec'] ?? null])
                ->map(fn (mixed $value): string => strtolower(trim((string) $value)))
                ->first(fn (string $value): bool => $value !== '' && $value !== 'none')
                ?: '';
            $hasAudio = in_array($option['has_audio'] ?? false, [true, 1, '1', 'true'], true);

            return $hasAudio || ($codec !== '' && $codec !== 'none');
        })->sortByDesc(function (array $option): array {
            $codec = collect([$option['audio_codec'] ?? null, $option['acodec'] ?? null])
                ->map(fn (mixed $value): string => strtolower(trim((string) $value)))
                ->first(fn (string $value): bool => $value !== '' && $value !== 'none')
                ?: '';

            return [
                $codec !== '' && $codec !== 'none' ? 1 : 0,
                (int) ($option['bitrate'] ?? 0),
                (int) ($option['filesize'] ?? $option['filesize_approx'] ?? 0),
            ];
        })->first();
        if (! $source) {
            return [];
        }

        return $features->map(function (DownloadFeature $feature) use ($source, $user): array {
            $bitrate = $this->featureBitrate($feature);
            $option = $source;
            $option['source_format_id'] = (string) ($source['source_format_id'] ?? $source['value']);
            $option['value'] = $option['source_format_id'].'::audio::'.$feature->id;
            $option['processing_mode'] = 'extract_audio';
            $option['has_audio'] = true;
            $option['bitrate'] = $bitrate > 0 ? $bitrate : ($source['bitrate'] ?? null);
            $option['audio_codec'] = $source['audio_codec'] ?? $source['acodec'] ?? null;
            $option['source_format'] = $source['source_format'] ?? strtoupper((string) ($source['container'] ?? $source['extension'] ?? ''));
            $option['source_filesize'] = (int) ($source['source_filesize'] ?? $source['filesize'] ?? $source['filesize_approx'] ?? 0) ?: null;
            $option['source_filesize_approx'] = (int) ($source['source_filesize_approx'] ?? $source['filesize_approx'] ?? $source['filesize'] ?? 0) ?: null;
            $option['label'] = $feature->display_label ?: ($bitrate > 0 ? $bitrate.' kbps' : $feature->name);
            $option['feature_key'] = $feature->key;
            $option['access'] = $this->resolve($feature->key, $user);

            return $option;
        })->values()->all();
    }

    public function canUpscale(?User $user): bool
    {
        return $this->activePlans($user)->contains(fn (Plan $plan): bool => (bool) $plan->allow_upscaling);
    }

    public function processingTimeoutSeconds(?User $user): ?int
    {
        $limits = $this->activePlans($user)->pluck('processing_timeout_seconds')->filter(fn (mixed $value): bool => (int) $value > 0);

        return $limits->isEmpty() ? null : (int) $limits->max();
    }

    public function outputSizeLimit(?User $user): ?int
    {
        $limits = $this->activePlans($user)->pluck('max_file_size')->filter(fn (mixed $value): bool => (int) $value > 0);

        return $limits->isEmpty() ? null : (int) $limits->min();
    }

    /** @return array{memory_mb: ?int, cpu_percent: ?int} */
    public function processingResourceLimits(?User $user): array
    {
        $plans = $this->activePlans($user);
        $memory = $plans->pluck('processing_memory_limit_mb')->filter(fn (mixed $value): bool => (int) $value > 0);
        $cpu = $plans->pluck('processing_cpu_limit_percent')->filter(fn (mixed $value): bool => (int) $value > 0);

        return [
            'memory_mb' => $memory->isEmpty() ? null : (int) $memory->min(),
            'cpu_percent' => $cpu->isEmpty() ? null : (int) $cpu->min(),
        ];
    }

    /** @return array<string, mixed> */
    private function resolutionOption(array $source, DownloadFeature $feature, array $access, string $mode): array
    {
        $option = $source;
        $option['source_format_id'] = (string) ($source['value'] ?? '');
        $option['source_height'] = (int) ($source['height'] ?? 0);
        $option['source_width'] = (int) ($source['width'] ?? 0);
        $option['resolution_identifier'] = $feature->resolution_identifier ?: $feature->target_value;
        $option['processing_mode'] = $mode;
        $option['target_width'] = (int) $feature->pixel_width;
        $option['target_height'] = (int) $feature->pixel_height;
        $option['feature_key'] = $feature->key;
        $option['access'] = $access;
        $option['label'] = $feature->resolution_identifier ?: $feature->target_value ?: $feature->name;
        $option['badge'] = app(ResolutionLabelService::class)->featureBadge($feature) ?: ($option['badge'] ?? null);
        $option['quality_badge'] = $option['badge'];
        $option['badge'] = $mode === 'upscale' ? 'Upscaled' : ($option['badge'] ?? null);
        if ($mode !== 'native') {
            $option['value'] = $source['value'].'::resolution::'.$feature->id;
            $option['synthetic'] = true;
        }

        return $option;
    }

    private function featureBitrate(DownloadFeature $feature): int
    {
        return (int) preg_replace('/\D+/', '', (string) $feature->target_value);
    }

    /**
     * @param  Collection<int, Plan>  $plans
     * @return array<int, array<string, mixed>>
     */
    private function planPayload(Collection $plans): array
    {
        return $plans->sortBy(fn (Plan $plan): float => (float) $plan->monthly_price)->values()->map(fn (Plan $plan): array => [
            'id' => $plan->id,
            'name' => $plan->name,
            'slug' => $plan->slug,
            'monthly_price' => (string) $plan->monthly_price,
            'annual_price' => (string) $plan->annual_price,
            'currency' => $plan->currency ?: 'USD',
        ])->all();
    }

    /**
     * @param  Collection<int, Plan>  $plans
     */
    private function accessLabel(DownloadFeature $feature, Collection $plans): string
    {
        return match ($feature->access_mode) {
            'everyone' => $feature->display_label ?: 'Free',
            'registered' => $feature->display_label ?: 'Login Required',
            'premium' => $feature->display_label ?: 'Premium',
            'plans' => $feature->display_label ?: ($plans->sortBy(fn (Plan $plan): float => (float) $plan->monthly_price)->first()?->name ?: 'Upgrade required'),
            default => $feature->display_label ?: 'Unavailable',
        };
    }

    private function planAllowsResolution(DownloadFeature $feature, Collection $plans): bool
    {
        if ($plans->isEmpty()) {
            return true;
        }

        $height = (int) $feature->pixel_height;

        return $plans->contains(function (Plan $plan) use ($height): bool {
            $maximum = $this->qualityHeight((string) ($plan->max_quality ?? ''));

            return $maximum === null || $height <= $maximum;
        });
    }

    /**
     * Resolve a feature for one package, including explicit disabled overrides
     * and optional inheritance from lower ordered packages.
     *
     * @param  Collection<int, Plan>  $directPlans
     */
    private function planAllowsFeature(DownloadFeature $feature, Plan $plan, Collection $directPlans, array $visited = []): bool
    {
        if (in_array($plan->id, $visited, true)) {
            return false;
        }

        $visited[] = $plan->id;
        $direct = $directPlans->firstWhere('id', $plan->id);
        if ($direct) {
            return $direct->pivot?->is_enabled !== false;
        }

        $baseAccess = match ($feature->access_mode) {
            'everyone', 'registered' => true,
            'premium' => $plan->premium_eligible && ! $plan->is_free,
            default => false,
        };
        if ($baseAccess || ! $plan->include_lower_package_features) {
            return $baseAccess;
        }

        return $this->permissionPlans()
            ->filter(fn (Plan $lower): bool => $lower->sort_order < $plan->sort_order)
            ->sortByDesc('sort_order')
            ->contains(fn (Plan $lower): bool => $this->planAllowsFeature($feature, $lower, $directPlans, $visited));
    }

    /**
     * @param  Collection<int, Plan>  $directPlans
     * @return Collection<int, Plan>
     */
    private function eligiblePlans(DownloadFeature $feature, Collection $directPlans): Collection
    {
        if (in_array($feature->access_mode, ['everyone', 'registered'], true)) {
            return collect();
        }

        return $this->permissionPlans()->filter(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $directPlans))->values();
    }

    /** @return Collection<int, Plan> */
    private function permissionPlans(): Collection
    {
        return $this->permissionPlans ??= Plan::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    private function qualityHeight(string $quality): ?int
    {
        if (preg_match('/(\d{3,6})\s*p?/i', $quality, $matches)) {
            return (int) $matches[1];
        }

        return match (Str::upper(trim($quality))) {
            'SD' => 480,
            'HD' => 720,
            'FHD' => 1080,
            '2K' => 1440,
            '4K' => 2160,
            '5K' => 2880,
            '6K' => 3240,
            '8K' => 4320,
            '10K' => 5400,
            '12K' => 6480,
            '16K' => 8640,
            '20K' => 10800,
            '24K' => 12960,
            '32K' => 17280,
            default => null,
        };
    }

    private function setting(string $key, bool|int|string $default): bool|int|string
    {
        if (! Schema::hasTable('site_settings')) {
            return $default;
        }

        $value = SiteSetting::query()->where('key', $key)->value('value');
        if ($value === null) {
            return $default;
        }

        return match (gettype($default)) {
            'boolean' => $value === '1' || $value === 'true',
            'integer' => (int) $value,
            default => (string) $value,
        };
    }

    private function ensureResolutionFeature(?string $identifier, int $width, int $height): ?DownloadFeature
    {
        if ($height < 1 || ! Schema::hasTable('download_experience_features')) {
            return null;
        }

        $labels = app(ResolutionLabelService::class);
        $identifier = trim((string) $identifier) ?: $labels->identifierFor($height, $width);
        if (! $identifier) {
            return null;
        }

        $feature = DownloadFeature::query()->where('kind', 'resolution')->where(function ($query) use ($identifier, $width, $height): void {
            $query->where('resolution_identifier', $identifier)->orWhere('key', 'resolution.'.strtolower($identifier));
            if ($width > 0) {
                $query->orWhere(function ($dimensions) use ($width, $height): void {
                    $dimensions->where('pixel_width', $width)->where('pixel_height', $height);
                });
            }
        })->first();
        if ($feature) {
            return $feature;
        }

        if (! $this->setting('download_resolution_auto_discovery', true)) {
            return null;
        }

        $dimensions = $width > 0 ? ['width' => $width, 'height' => $height] : $labels->defaultDimensions($height);
        $threshold = (int) $this->setting('download_resolution_premium_threshold', 1080);
        $access = $height > $threshold ? (string) $this->setting('download_resolution_new_access', 'premium') : 'everyone';

        $feature = DownloadFeature::query()->firstOrCreate(
            ['key' => 'resolution.'.strtolower($identifier)],
            [
                'name' => $labels->labelFor($height, $width).' video',
                'description' => 'Discovered source resolution.',
                'kind' => 'resolution',
                'target_value' => $identifier,
                'resolution_identifier' => $identifier,
                'pixel_width' => $dimensions['width'],
                'pixel_height' => $dimensions['height'],
                'processing_mode' => 'native_only',
                'is_enabled' => true,
                'is_discovered' => true,
                'access_mode' => $access,
                'display_label' => null,
                'quality_badge' => $labels->badgeForHeight($height),
                'badge_color' => '#8b5cf6',
                'display_order' => 100000 + $height,
                'upgrade_message' => 'Upgrade your plan to unlock this resolution.',
                'show_lock_icon' => true,
                'show_premium_icon' => $access !== 'everyone',
            ],
        );
        if ($feature->wasRecentlyCreated && $access === 'plans' && Schema::hasTable('download_experience_feature_plan')) {
            $planIds = SiteSetting::query()->where('key', 'download_resolution_premium_plan_ids')->value('value');
            $feature->plans()->sync(collect(json_decode((string) $planIds, true) ?: [])->map(fn (mixed $id): int => (int) $id)->filter()->values()->all());
        }

        return $feature;
    }

    /** @return Collection<int, DownloadFeature> */
    private function features(): Collection
    {
        if (! Schema::hasTable('download_experience_features')) {
            return collect();
        }

        return DownloadFeature::query()->with(['plans' => fn ($query) => $query->where('is_active', true)->whereNull('archived_at')])->orderBy('display_order')->get();
    }

    /** @return Collection<int, Plan> */
    private function activePlans(?User $user): Collection
    {
        if (! $user || ! Schema::hasTable('subscriptions')) {
            return collect();
        }

        return Subscription::query()->with('plan')->where('user_id', $user->id)->whereIn('status', ['active', 'trialing'])->where(function ($query): void {
            $query->whereNull('current_period_end')->orWhere('current_period_end', '>', now());
        })->get()->map(fn (Subscription $subscription): ?Plan => $subscription->plan)->filter(fn (?Plan $plan): bool => $plan !== null && $plan->is_active && ! $plan->archived_at)->values();
    }

    /** @return array<string, mixed> */
    private function fallbackDecision(string $key, ?User $user): array
    {
        $registered = in_array($key, ['download.history', 'download.sharing'], true);

        return ['key' => $key, 'name' => $key, 'description' => null, 'kind' => 'feature', 'target_value' => null, 'enabled' => true, 'allowed' => $registered ? $user !== null : true, 'access_mode' => $registered ? 'registered' : 'everyone', 'label' => $registered ? 'Login Required' : 'Free', 'display_label' => $registered ? 'Login Required' : 'Free', 'upgrade_message' => 'Sign in to continue.', 'show_lock_icon' => false, 'show_premium_icon' => false, 'eligible_plans' => []];
    }
}
