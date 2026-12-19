<?php

namespace Tests\Feature;

use App\Models\DownloadFeature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\SubscriptionEntitlementResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SubscriptionEntitlementResolverTest extends TestCase
{
    use RefreshDatabase;

    public function test_plan_inheritance_is_transitive_for_free_pro_and_business_features(): void
    {
        [$free, $pro, $business] = $this->createPlans();
        $freeFeature = $this->createPlanFeature('test.free-feature', $free);
        $proFeature = $this->createPlanFeature('test.pro-feature', $pro);
        $businessFeature = $this->createPlanFeature('test.business-feature', $business);
        $resolver = app(SubscriptionEntitlementResolver::class);

        $freeUser = $this->userWithPlan($free);
        $proUser = $this->userWithPlan($pro);
        $businessUser = $this->userWithPlan($business);

        $this->assertTrue($resolver->allows($freeFeature, $freeUser));
        $this->assertTrue($resolver->allows($freeFeature, $proUser));
        $this->assertTrue($resolver->allows($freeFeature, $businessUser));
        $this->assertFalse($resolver->allows($proFeature, $freeUser));
        $this->assertTrue($resolver->allows($proFeature, $proUser));
        $this->assertTrue($resolver->allows($proFeature, $businessUser));
        $this->assertFalse($resolver->allows($businessFeature, $freeUser));
        $this->assertFalse($resolver->allows($businessFeature, $proUser));
        $this->assertTrue($resolver->allows($businessFeature, $businessUser));
    }

    public function test_resolution_permissions_use_the_active_plan_quality_limit(): void
    {
        [$free, $pro, $business] = $this->createPlans();
        $fourK = $this->createPlanFeature('resolution.2160p-test', $pro, 'resolution', 2160);
        $eightK = $this->createPlanFeature('resolution.4320p-test', $business, 'resolution', 4320);
        $resolver = app(SubscriptionEntitlementResolver::class);

        $proUser = $this->userWithPlan($pro);
        $businessUser = $this->userWithPlan($business);

        $this->assertTrue($resolver->allowsResolution($fourK, $proUser));
        $this->assertFalse($resolver->allowsResolution($eightK, $proUser));
        $this->assertTrue($resolver->allowsResolution($fourK, $businessUser));
        $this->assertTrue($resolver->allowsResolution($eightK, $businessUser));
    }

    public function test_resolver_reads_a_subscription_change_without_a_stale_plan_cache(): void
    {
        [$free, $pro, $business] = $this->createPlans();
        $feature = $this->createPlanFeature('test.live-subscription', $business);
        $user = $this->userWithPlan($pro);
        $resolver = app(SubscriptionEntitlementResolver::class);

        $this->assertFalse($resolver->allows($feature, $user));

        $user->subscriptions()->latest('id')->firstOrFail()->update(['plan_id' => $business->id]);

        $this->assertTrue($resolver->allows($feature, $user));
    }

    /** @return array{0: Plan, 1: Plan, 2: Plan} */
    private function createPlans(): array
    {
        $free = Plan::create(['name' => 'Test Free', 'slug' => 'test-free', 'is_free' => true, 'max_quality' => '720p', 'is_active' => true, 'sort_order' => 1, 'include_lower_package_features' => true]);
        $pro = Plan::create(['name' => 'Test Pro', 'slug' => 'test-pro', 'monthly_price' => 5, 'annual_price' => 50, 'premium_eligible' => true, 'max_quality' => '4K', 'is_active' => true, 'sort_order' => 2, 'include_lower_package_features' => true]);
        $business = Plan::create(['name' => 'Test Business', 'slug' => 'test-business', 'monthly_price' => 15, 'annual_price' => 150, 'premium_eligible' => true, 'max_quality' => '8K', 'is_active' => true, 'sort_order' => 3, 'include_lower_package_features' => true]);

        return [$free, $pro, $business];
    }

    private function createPlanFeature(string $key, Plan $plan, string $kind = 'feature', ?int $height = null): DownloadFeature
    {
        $feature = DownloadFeature::create([
            'key' => $key,
            'name' => $key,
            'kind' => $kind,
            'target_value' => $height ? $height.'p' : null,
            'pixel_height' => $height,
            'is_enabled' => true,
            'access_mode' => 'plans',
            'show_lock_icon' => true,
            'show_premium_icon' => true,
        ]);
        $feature->plans()->sync([$plan->id]);

        return $feature->fresh('plans');
    }

    private function userWithPlan(Plan $plan): User
    {
        $user = User::factory()->create();
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);

        return $user;
    }
}
