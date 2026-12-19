<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\Subscription;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class SubscriptionController extends Controller
{
    public function index(Request $request): View
    {
        $subscriptions = Subscription::with(['user:id,name,email', 'plan:id,name,slug'])->latest()->paginate(15)->withQueryString();
        $plans = Plan::withCount('subscriptions')->orderBy('sort_order')->get();
        $coupons = Coupon::latest()->get();
        $tab = in_array($request->string('tab')->toString(), ['active', 'trialing', 'cancelled', 'expired'], true) ? $request->string('tab')->toString() : 'active';

        return view('admin.subscriptions.index', compact('subscriptions', 'plans', 'coupons', 'tab'));
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $data = $this->validatedPlan($request);
        $data['slug'] = $this->uniquePlanSlug($data['name']);
        $data = $this->normalizePlanFlags($data, $request);
        Plan::create($data);

        return back()->with('notice', 'Plan created.');
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $this->validatedPlan($request, $plan->id);
        $data = $this->normalizePlanFlags($data, $request, $plan);
        $plan->update($data);

        return back()->with('notice', 'Plan updated. Public pricing now uses the saved values.');
    }

    public function togglePlan(Plan $plan): RedirectResponse
    {
        $plan->update(['is_active' => ! $plan->is_active]);

        return back()->with('notice', 'Plan availability updated.');
    }

    public function destroyPlan(Plan $plan): RedirectResponse
    {
        if ($plan->subscriptions()->exists()) {
            return back()->withErrors(['plan' => 'This package cannot be deleted while customer subscriptions are linked to it. Disable it instead.']);
        }

        $plan->downloadFeatures()->detach();
        $plan->delete();

        return back()->with('notice', 'Plan deleted.');
    }

    public function storeCoupon(Request $request): RedirectResponse
    {
        $data = $this->validatedCoupon($request);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');
        Coupon::create($data);

        return back()->with('notice', 'Coupon created.');
    }

    public function updateCoupon(Request $request, Coupon $coupon): RedirectResponse
    {
        $data = $this->validatedCoupon($request, $coupon->id);
        $data['code'] = strtoupper($data['code']);
        $data['is_active'] = $request->boolean('is_active');
        $coupon->update($data);

        return back()->with('notice', 'Coupon updated.');
    }

    public function toggleCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->update(['is_active' => ! $coupon->is_active]);

        return back()->with('notice', 'Coupon availability updated.');
    }

    public function destroyCoupon(Coupon $coupon): RedirectResponse
    {
        $coupon->delete();

        return back()->with('notice', 'Coupon deleted.');
    }

    private function validatedPlan(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'icon' => ['nullable', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'description' => ['nullable', 'string', 'max:255'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'annual_price' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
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
            'ad_free' => ['sometimes', 'boolean'],
            'priority_processing' => ['sometimes', 'boolean'],
            'bulk_downloads' => ['sometimes', 'boolean'],
            'team_access' => ['sometimes', 'boolean'],
            'max_team_members' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'is_active' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
        ]);
    }

    private function uniquePlanSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'plan';
        $slug = $base;
        $suffix = 2;

        while (Plan::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }

    /** @return array<string, mixed> */
    private function normalizePlanFlags(array $data, Request $request, ?Plan $plan = null): array
    {
        $data['currency'] = strtoupper((string) ($data['currency'] ?? $plan?->currency ?? 'USD'));
        $data['icon'] = $data['icon'] ?? $plan?->icon ?? ($data['is_free'] ?? false ? 'zap' : (str_contains(strtolower((string) ($data['name'] ?? $plan?->name)), 'business') ? 'briefcase-business' : 'crown'));
        $data['is_free'] = array_key_exists('is_free', $data)
            ? $request->boolean('is_free')
            : (bool) ($plan?->is_free ?? ((float) ($data['monthly_price'] ?? 0) === 0.0 && (float) ($data['annual_price'] ?? 0) === 0.0));
        $data['premium_eligible'] = array_key_exists('premium_eligible', $data)
            ? $request->boolean('premium_eligible')
            : (bool) ($plan?->premium_eligible ?? ! $data['is_free']);

        if ($data['is_free']) {
            $data['premium_eligible'] = false;
        }

        return $data;
    }

    private function validatedCoupon(Request $request, ?int $ignoreId = null): array
    {
        $maxDiscount = $request->input('discount_type') === 'percentage' ? 100 : 100000;

        return $request->validate(['code' => ['required', 'string', 'min:3', 'max:40', 'regex:/^[A-Za-z0-9_-]+$/', Rule::unique('coupons', 'code')->ignore($ignoreId)], 'discount_type' => ['required', 'in:percentage,fixed'], 'discount_value' => ['required', 'numeric', 'gt:0', 'max:'.$maxDiscount], 'max_redemptions' => ['nullable', 'integer', 'min:1'], 'starts_at' => ['nullable', 'date'], 'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'], 'is_active' => ['sometimes', 'boolean']]);
    }
}
