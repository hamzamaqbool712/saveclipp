<?php

namespace Tests\Feature;

use App\Models\DownloadFeature;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\DownloadEntitlementService;
use Database\Seeders\ResolutionLibrarySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DynamicResolutionSystemTest extends TestCase
{
    use RefreshDatabase;

    public function test_complete_resolution_library_is_available_without_overwriting_admin_changes(): void
    {
        $this->assertSame(22, DownloadFeature::query()->where('kind', 'resolution')->count());
        $feature = DownloadFeature::query()->where('key', 'resolution.4320p')->firstOrFail();
        $feature->update(['name' => 'Studio master', 'quality_badge' => 'Cinema 8K', 'is_enabled' => false]);

        app(ResolutionLibrarySeeder::class)->run();

        $feature->refresh();
        $this->assertSame('Studio master', $feature->name);
        $this->assertSame('Cinema 8K', $feature->quality_badge);
        $this->assertFalse($feature->is_enabled);
    }

    public function test_unknown_source_resolution_is_discovered_and_gets_a_premium_badge(): void
    {
        $options = app(DownloadEntitlementService::class)->decorateVideoOptions([
            ['value' => 'source-custom', 'label' => '5760p', 'width' => 10240, 'height' => 5760, 'container' => 'mp4'],
        ]);

        $option = $options[0];
        $this->assertSame('5760p', $option['resolution_identifier']);
        $this->assertSame('11K', $option['badge']);
        $this->assertSame('premium', $option['access']['access_mode']);
        $this->assertDatabaseHas('download_experience_features', ['key' => 'resolution.5760p', 'is_discovered' => true, 'access_mode' => 'premium']);
    }

    public function test_plan_maximum_quality_is_enforced_even_when_resolution_rule_is_free(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => '4K plan', 'slug' => 'four-k-plan', 'monthly_price' => 10, 'annual_price' => 100, 'is_free' => false, 'premium_eligible' => true, 'max_quality' => '2160p', 'is_active' => true]);
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);
        $feature = DownloadFeature::query()->where('key', 'resolution.4320p')->firstOrFail();
        $feature->update(['access_mode' => 'everyone']);

        $access = app(DownloadEntitlementService::class)->resolve($feature->key, $user);

        $this->assertFalse($access['allowed']);
    }

    public function test_native_quality_options_never_fabricate_missing_intermediate_resolutions(): void
    {
        $options = app(DownloadEntitlementService::class)->decorateVideoOptions([
            ['value' => 'source-4k', 'label' => '2160p', 'width' => 3840, 'height' => 2160, 'container' => 'mp4'],
        ]);

        $this->assertSame(['2160p'], array_values(array_unique(array_column($options, 'resolution_identifier'))));
    }
}
