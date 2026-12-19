<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\AdvertisementService;
use Database\Seeders\AdvertisementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdvertisementPreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dummy_ads_render_on_public_pages_without_executing_ad_code(): void
    {
        SiteSetting::create(['key' => 'ads_mode', 'value' => 'dummy', 'type' => 'string', 'is_public' => false]);
        SiteSetting::create(['key' => 'ads_enabled', 'value' => '1', 'type' => 'boolean', 'is_public' => false]);
        Advertisement::create([
            'name' => 'Demo homepage placement', 'placement' => 'top_banner', 'provider' => 'dummy', 'target_pages' => ['home'],
            'position' => 'top', 'size' => 'leaderboard', 'title' => 'A fictional headline', 'description' => 'A safe local preview.', 'is_enabled' => true,
        ]);

        $this->get(route('home'))->assertOk()->assertSee('Advertisement · Demo')->assertSee('A fictional headline')->assertDontSee('script>alert');
    }

    public function test_admin_can_enable_all_dummy_placements_and_switch_mode(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->post(route('admin.advertisements.dummy.enable'))->assertRedirect();

        $this->assertDatabaseHas('site_settings', ['key' => 'ads_mode', 'value' => 'dummy']);
        $this->assertDatabaseHas('advertisements', ['provider' => 'dummy', 'placement' => 'header', 'is_enabled' => 1]);

        $this->actingAs($admin, 'admin')->put(route('admin.advertisements.settings'), ['ads_mode' => 'disabled'])->assertRedirect();
        $this->assertDatabaseHas('site_settings', ['key' => 'ads_mode', 'value' => 'disabled']);
    }

    public function test_ad_free_customer_does_not_receive_dummy_ads(): void
    {
        SiteSetting::create(['key' => 'ads_mode', 'value' => 'dummy', 'type' => 'string', 'is_public' => false]);
        Advertisement::create([
            'name' => 'Premium hidden demo', 'placement' => 'header', 'provider' => 'dummy', 'target_pages' => ['all'],
            'position' => 'header', 'size' => 'responsive', 'title' => 'Should not render', 'is_enabled' => true,
        ]);
        $user = User::factory()->create();
        Subscription::create(['user_id' => $user->id, 'plan_id' => Plan::where('slug', 'pro')->value('id'), 'status' => 'active']);

        $this->actingAs($user, 'web')->get(route('home'))->assertOk()->assertDontSee('Should not render');
    }

    public function test_master_advertisement_toggle_hides_dummy_ads_even_when_dummy_mode_is_selected(): void
    {
        SiteSetting::create(['key' => 'ads_mode', 'value' => 'dummy', 'type' => 'string', 'is_public' => false]);
        SiteSetting::create(['key' => 'ads_enabled', 'value' => '0', 'type' => 'boolean', 'is_public' => false]);
        Advertisement::create([
            'name' => 'Disabled master toggle demo', 'placement' => 'header', 'provider' => 'dummy', 'target_pages' => ['all'],
            'position' => 'header', 'size' => 'responsive', 'title' => 'Should stay hidden', 'is_enabled' => true,
        ]);

        $this->get(route('home'))->assertOk()->assertDontSee('Should stay hidden');
    }

    public function test_dummy_and_live_ad_toggles_are_saved_independently(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->put(route('admin.advertisements.settings'), [
            'ads_enabled' => 1,
            'dummy_ads_enabled' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('site_settings', ['key' => 'dummy_ads_enabled', 'value' => '1']);
        $this->assertDatabaseHas('site_settings', ['key' => 'live_ads_enabled', 'value' => '0']);

        $this->actingAs($admin, 'admin')->put(route('admin.advertisements.settings'), [
            'ads_enabled' => 1,
            'live_ads_enabled' => 1,
        ])->assertRedirect();

        $this->assertDatabaseHas('site_settings', ['key' => 'dummy_ads_enabled', 'value' => '0']);
        $this->assertDatabaseHas('site_settings', ['key' => 'live_ads_enabled', 'value' => '1']);
        $this->assertSame('live', app(AdvertisementService::class)->mode());
    }

    public function test_dummy_seeder_is_idempotent_and_enables_preview_mode(): void
    {
        $this->seed(AdvertisementSeeder::class);
        $firstCount = Advertisement::where('provider', 'dummy')->count();

        $this->seed(AdvertisementSeeder::class);

        $this->assertSame($firstCount, Advertisement::where('provider', 'dummy')->count());
        $this->assertDatabaseHas('site_settings', ['key' => 'ads_mode', 'value' => 'dummy']);
        $this->assertDatabaseHas('site_settings', ['key' => 'ads_enabled', 'value' => '1']);
        $this->assertSame($firstCount, Advertisement::where('provider', 'dummy')->where('is_enabled', true)->count());
    }
}
