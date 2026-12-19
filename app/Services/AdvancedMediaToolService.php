<?php

namespace App\Services;

use App\Models\AdvancedMediaDevicePreset;
use App\Models\AdvancedMediaJob;
use App\Models\AdvancedMediaPreset;
use App\Models\AdvancedMediaTool;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class AdvancedMediaToolService
{
    private ?bool $cachedSystemEnabled = null;

    /** @var array<string, Collection<int, Plan>> */
    private array $activePlansCache = [];

    /** @var array<string, mixed>|null */
    private ?array $cachedPublicSettings = null;

    /** @return Collection<int, AdvancedMediaTool> */
    public function publicTools(): Collection
    {
        if (! $this->systemEnabled()) {
            return collect();
        }

        return AdvancedMediaTool::query()
            ->with('plans:id,name')
            ->where('is_enabled', true)
            ->where('show_on_landing', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();
    }

    /** @return Collection<int, AdvancedMediaTool> */
    public function downloadCardTools(): Collection
    {
        return AdvancedMediaTool::query()->where('is_enabled', true)->where('show_in_download_card', true)->orderBy('sort_order')->limit(6)->get();
    }

    /** @return array<string, mixed> */
    public function publicSettings(): array
    {
        if ($this->cachedPublicSettings !== null) {
            return $this->cachedPublicSettings;
        }

        $settings = DB::table('advanced_media_settings')
            ->whereIn('key', ['advanced_media_landing_heading', 'advanced_media_landing_description'])
            ->pluck('value', 'key')
            ->map(fn (?string $value): mixed => json_decode($value ?? 'null', true))
            ->all();

        return $this->cachedPublicSettings = array_merge([
            'advanced_media_landing_heading' => 'Advanced Media Tools',
            'advanced_media_landing_description' => 'Everything you need to edit, convert, compress and optimize your media in one place.',
        ], $settings);
    }

    public function canUse(AdvancedMediaTool $tool, ?User $user): bool
    {
        if (! $this->systemEnabled() || ! $tool->is_enabled) {
            return false;
        }
        if ($tool->access_mode === 'everyone') {
            return true;
        }
        if (! $user) {
            return false;
        }

        $plans = $this->activePlans($user);
        if ($tool->access_mode === 'registered') {
            return true;
        }

        return $plans->pluck('id')->intersect($tool->plans->pluck('id'))->isNotEmpty();
    }

    public function requiredPlan(AdvancedMediaTool $tool): ?Plan
    {
        return $tool->plans()->where('is_active', true)->whereNull('archived_at')->orderBy('monthly_price')->first();
    }

    public function queueError(?User $user): ?string
    {
        $maximum = (int) (json_decode((string) DB::table('advanced_media_settings')->where('key', 'advanced_media_max_concurrent_jobs')->value('value'), true) ?: 2);
        $query = AdvancedMediaJob::query()->whereIn('status', ['queued', 'processing']);
        if ($user) {
            $query->where('user_id', $user->id);
        }
        if ($query->count() >= max(1, $maximum)) {
            return 'Your media queue is busy. Please wait for an active job to finish.';
        }

        return null;
    }

    /** @return Collection<int, AdvancedMediaDevicePreset> */
    public function presets(?User $user = null): Collection
    {
        return AdvancedMediaDevicePreset::query()->where('is_enabled', true)->orderBy('sort_order')->orderBy('name')->get()->filter(function (AdvancedMediaDevicePreset $preset) use ($user): bool {
            return ! $user || $preset->plans()->exists() === false || $this->activePlans($user)->pluck('id')->intersect($preset->plans->pluck('id'))->isNotEmpty();
        })->values();
    }

    /** @return array<string, Collection<int, AdvancedMediaPreset>> */
    public function presetsByType(?User $user = null): array
    {
        return AdvancedMediaPreset::query()
            ->with('plans:id,name')
            ->where('is_enabled', true)
            ->orderBy('type')
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->filter(fn (AdvancedMediaPreset $preset): bool => $this->presetIsAvailable($preset, $user))
            ->groupBy('type')
            ->all();
    }

    /** @return list<string> */
    public function allowedFormats(AdvancedMediaTool $tool, ?User $user = null): array
    {
        $groups = $this->presetsByType($user);
        $type = in_array($tool->operation, ['convert_audio', 'extract_audio'], true) ? 'audio_format' : 'video_format';
        $presetFormats = collect($groups[$type] ?? [])->pluck('value')->filter()->map(fn (mixed $value): string => strtolower((string) $value));
        $configured = collect($tool->allowed_formats ?? [])->map(fn (mixed $value): string => strtolower((string) $value));

        return ($presetFormats->isEmpty() ? $configured : $configured->intersect($presetFormats))->values()->all();
    }

    private function presetIsAvailable(AdvancedMediaPreset $preset, ?User $user): bool
    {
        if ($preset->access_mode === 'everyone') {
            return true;
        }
        if ($preset->access_mode === 'registered') {
            return $user !== null;
        }
        if ($preset->access_mode === 'disabled') {
            return false;
        }

        $activePlans = $user ? $this->activePlans($user) : collect();
        $activePlanIds = $activePlans->pluck('id');

        return $preset->access_mode === 'premium'
            ? $activePlans->contains(fn (Plan $plan): bool => $plan->premium_eligible && ! $plan->is_free)
            : $activePlanIds->intersect($preset->plans->pluck('id'))->isNotEmpty();
    }

    /** @return Collection<int, Plan> */
    private function activePlans(User $user): Collection
    {
        if (isset($this->activePlansCache[$user->getKey()])) {
            return $this->activePlansCache[$user->getKey()];
        }

        return $this->activePlansCache[$user->getKey()] = Subscription::query()->with('plan')->where('user_id', $user->id)->whereIn('status', ['active', 'trialing'])->where(function ($query): void {
            $query->whereNull('current_period_end')->orWhere('current_period_end', '>', now());
        })->get()->pluck('plan')->filter()->unique('id')->values();
    }

    private function systemEnabled(): bool
    {
        if ($this->cachedSystemEnabled !== null) {
            return $this->cachedSystemEnabled;
        }

        $value = DB::table('advanced_media_settings')->where('key', 'advanced_media_enabled')->value('value');

        return $this->cachedSystemEnabled = $value === null || json_decode($value, true) !== false;
    }
}
