<?php

namespace App\Services;

use App\Models\DownloadFeature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SubscriptionEntitlementResolver
{
    public function activeSubscription(?User $user): ?Subscription
    {
        if (! $user || ! Schema::hasTable('subscriptions')) {
            return null;
        }

        return $user->subscriptions()
            ->with('plan')
            ->whereIn('status', ['active', 'trialing'])
            ->where(function ($query): void {
                $query->whereNull('current_period_end')->orWhere('current_period_end', '>', now());
            })
            ->latest('id')
            ->first()
            ?->loadMissing('plan');
    }

    /** @return Collection<int, Plan> */
    public function activePlans(?User $user): Collection
    {
        $plan = $this->activeSubscription($user)?->plan;

        return $plan && $plan->is_active && ! $plan->archived_at ? collect([$plan]) : collect();
    }

    /**
     * Resolve the feature using the one current subscription row for the user.
     * The plan feature pivots and inheritance flag remain administrator controlled.
     *
     * @param  Collection<int, Plan>|null  $directPlans
     */
    public function allows(DownloadFeature $feature, ?User $user, ?Collection $directPlans = null): bool
    {
        if (! $feature->is_enabled || $feature->access_mode === 'disabled') {
            return false;
        }

        $directPlans ??= $this->featurePlans($feature);
        $activePlans = $this->activePlans($user);
        if ($feature->access_mode === 'everyone') {
            return ! $user || $activePlans->isEmpty() || $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $directPlans));
        }

        if ($feature->access_mode === 'registered') {
            return $user !== null && ($activePlans->isEmpty() || $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $directPlans)));
        }

        if ($feature->access_mode === 'premium') {
            return $activePlans->contains(fn (Plan $plan): bool => $plan->premium_eligible && ! $plan->is_free && $this->planAllowsFeature($feature, $plan, $directPlans));
        }

        return $activePlans->contains(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $directPlans));
    }

    public function allowsPlan(DownloadFeature $feature, Plan $plan): bool
    {
        return $feature->is_enabled
            && $feature->access_mode !== 'disabled'
            && $this->planAllowsFeature($feature, $plan, $this->featurePlans($feature));
    }

    /** @param Collection<int, Plan> $directPlans */
    public function allowsConfiguredAccess(string $accessMode, ?User $user, Collection $directPlans): bool
    {
        if ($accessMode === 'everyone') {
            return true;
        }
        if ($accessMode === 'registered') {
            return $user !== null;
        }
        if ($accessMode === 'disabled' || ! $user) {
            return false;
        }

        return $this->activePlans($user)->contains(function (Plan $plan) use ($accessMode, $directPlans): bool {
            if ($accessMode === 'premium' && ! ($plan->premium_eligible && ! $plan->is_free)) {
                return false;
            }

            return $accessMode === 'premium' || $this->planIncludesAssignment($plan, $directPlans);
        });
    }

    /** @param Collection<int, Plan>|null $directPlans */
    public function allowsResolution(DownloadFeature $feature, ?User $user, ?Collection $directPlans = null): bool
    {
        if (! $this->allows($feature, $user, $directPlans)) {
            return false;
        }

        if (! $user || $feature->kind !== 'resolution') {
            return true;
        }

        $height = (int) $feature->pixel_height;

        return $this->activePlans($user)->contains(function (Plan $plan) use ($height): bool {
            $maximum = $this->qualityHeight((string) ($plan->max_quality ?? ''));

            return $maximum === null || $height <= $maximum;
        });
    }

    /**
     * @param  Collection<int, Plan>|null  $directPlans
     * @return Collection<int, Plan>
     */
    public function eligiblePlans(DownloadFeature $feature, ?Collection $directPlans = null): Collection
    {
        if (in_array($feature->access_mode, ['everyone', 'registered'], true)) {
            return collect();
        }

        $directPlans ??= $this->featurePlans($feature);

        return Plan::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (Plan $plan): bool => $this->planAllowsFeature($feature, $plan, $directPlans))
            ->values();
    }

    /**
     * Resolve an explicit plan assignment, then walk lower packages only when
     * the administrator enabled inheritance on the current package.
     *
     * @param  Collection<int, Plan>  $directPlans
     * @param  list<int>  $visited
     */
    public function planAllowsFeature(DownloadFeature $feature, Plan $plan, Collection $directPlans, array $visited = []): bool
    {
        if (in_array((int) $plan->id, $visited, true)) {
            return false;
        }

        $visited[] = (int) $plan->id;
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

        return Plan::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->where('sort_order', '<', $plan->sort_order)
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->get()
            ->contains(fn (Plan $lower): bool => $this->planAllowsFeature($feature, $lower, $directPlans, $visited));
    }

    /**
     * @param  Collection<int, Plan>  $directPlans
     * @param  list<int>  $visited
     */
    private function planIncludesAssignment(Plan $plan, Collection $directPlans, array $visited = []): bool
    {
        if (in_array((int) $plan->id, $visited, true)) {
            return false;
        }

        if ($directPlans->contains('id', $plan->id)) {
            return true;
        }

        if (! $plan->include_lower_package_features) {
            return false;
        }

        $visited[] = (int) $plan->id;

        return Plan::query()
            ->where('is_active', true)
            ->whereNull('archived_at')
            ->where('sort_order', '<', $plan->sort_order)
            ->orderByDesc('sort_order')
            ->orderByDesc('id')
            ->get()
            ->contains(fn (Plan $lower): bool => $this->planIncludesAssignment($lower, $directPlans, $visited));
    }

    /** @return Collection<int, Plan> */
    private function featurePlans(DownloadFeature $feature): Collection
    {
        return $feature->relationLoaded('plans')
            ? $feature->plans
            : $feature->plans()->where('is_active', true)->whereNull('archived_at')->get();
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
}
