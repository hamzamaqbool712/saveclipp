<?php

namespace Tests\Feature;

use App\Models\DownloadFeature;
use App\Models\DownloadJob;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Services\DownloadEntitlementService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DownloadExperienceTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_download_experience_renders_only_the_selected_panel_and_supports_fragments(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $generalResponse = $this->actingAs($admin, 'admin')->get(route('admin.download-experience.index', ['tab' => 'general']));

        $generalResponse->assertOk()->assertSee('General settings')->assertDontSee('Automatic resolution discovery');

        $formatsFragment = $this->actingAs($admin, 'admin')->get(route('admin.download-experience.index', ['tab' => 'formats', 'fragment' => 1]));

        $formatsFragment->assertOk()->assertSee('Formats & Quality')->assertSee('Automatic resolution discovery')->assertDontSee('General settings');
    }

    public function test_admin_can_save_specific_plan_feature_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::create([
            'name' => 'Custom Pro',
            'slug' => 'custom-pro',
            'description' => 'A test package.',
            'monthly_price' => 12,
            'annual_price' => 120,
            'currency' => 'USD',
            'is_free' => false,
            'premium_eligible' => true,
            'is_active' => true,
        ]);
        $feature = DownloadFeature::query()->where('key', 'resolution.1080p')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')->put(route('admin.download-experience.features.update', $feature), [
            'is_enabled' => '1',
            'access_mode' => 'plans',
            'plan_ids' => [$plan->id],
            'display_label' => 'Custom Pro',
            'display_order' => 130,
            'upgrade_message' => 'Choose Custom Pro to unlock 1080p.',
            'show_lock_icon' => '1',
            'show_premium_icon' => '1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('download_experience_features', ['id' => $feature->id, 'access_mode' => 'plans', 'display_label' => 'Custom Pro']);
        $this->assertDatabaseHas('download_experience_feature_plan', ['download_experience_feature_id' => $feature->id, 'plan_id' => $plan->id]);
    }

    public function test_admin_can_add_a_database_defined_resolution_with_processing_mode(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::create(['name' => 'Ultra', 'slug' => 'ultra-resolution', 'monthly_price' => 20, 'annual_price' => 200, 'is_free' => false, 'premium_eligible' => true, 'is_active' => true]);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.download-experience.resolutions.store'), [
            'name' => '5K Ultra HD',
            'description' => 'Custom high-resolution output.',
            'resolution_identifier' => '2880p-custom',
            'pixel_width' => 5120,
            'pixel_height' => 2880,
            'processing_mode' => 'native_and_downscale',
            'is_enabled' => '1',
            'access_mode' => 'plans',
            'plan_ids' => [$plan->id],
            'display_order' => 190,
        ]);

        $response->assertRedirect();
        $feature = DownloadFeature::query()->where('key', 'resolution.2880p-custom')->firstOrFail();
        $this->assertSame('native_and_downscale', $feature->processing_mode);
        $this->assertSame(5120, $feature->pixel_width);
        $this->assertDatabaseHas('download_experience_feature_plan', ['download_experience_feature_id' => $feature->id, 'plan_id' => $plan->id]);
    }

    public function test_admin_can_reset_resolution_defaults(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.download-experience.reset-defaults'));

        $response->assertRedirect();
        $response->assertSessionHas('notice', 'The resolution library has been restored to its defaults.');
        $this->assertDatabaseHas('download_experience_features', ['key' => 'resolution.144p', 'is_enabled' => true, 'access_mode' => 'everyone']);
    }

    public function test_resolution_matching_never_labels_an_8k_upscale_as_native(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create(['name' => 'Upscale plan', 'slug' => 'upscale-plan', 'monthly_price' => 30, 'annual_price' => 300, 'is_free' => false, 'premium_eligible' => true, 'allow_upscaling' => true, 'is_active' => true]);
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);
        $feature = DownloadFeature::query()->where('key', 'resolution.4320p')->firstOrFail();
        $feature->update(['access_mode' => 'plans', 'processing_mode' => 'native_only']);
        $feature->plans()->sync([$plan->id]);

        $service = app(DownloadEntitlementService::class);
        $native = $service->decorateVideoOptions([['value' => 'source-4k', 'label' => '2160p', 'height' => 2160]], $user);
        $this->assertFalse(collect($native)->contains(fn (array $option): bool => $option['resolution_identifier'] === '4320p'));

        $feature->update(['processing_mode' => 'upscale']);
        $upscaled = $service->decorateVideoOptions([['value' => 'source-4k', 'label' => '2160p', 'height' => 2160]], $user);
        $option = collect($upscaled)->firstWhere('resolution_identifier', '4320p');
        $this->assertNotNull($option);
        $this->assertSame('upscale', $option['processing_mode']);
        $this->assertStringContainsString('::resolution::', $option['value']);
        $this->assertSame('source-4k', $option['source_format_id']);
    }

    public function test_native_and_downscale_keeps_the_real_source_format_id(): void
    {
        $feature = DownloadFeature::query()->where('key', 'resolution.720p')->firstOrFail();
        $feature->update(['processing_mode' => 'native_and_downscale']);

        $option = collect(app(DownloadEntitlementService::class)->decorateVideoOptions([
            ['value' => 'source-4k', 'label' => '2160p', 'height' => 2160],
        ]))->firstWhere('resolution_identifier', '720p');

        $this->assertNotNull($option);
        $this->assertSame('downscale', $option['processing_mode']);
        $this->assertSame('source-4k', $option['source_format_id']);
    }

    public function test_admin_can_save_plan_matrix_permissions_and_formats(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::create([
            'name' => 'Matrix plan',
            'slug' => 'matrix-plan',
            'monthly_price' => 9,
            'annual_price' => 90,
            'currency' => 'USD',
            'is_free' => false,
            'premium_eligible' => true,
            'is_active' => true,
        ]);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.download-experience.plans.update', $plan), [
            'currency' => 'usd',
            'max_quality' => '1440p',
            'formats' => ['mp4', 'webm'],
            'download_limit' => 25,
            'ad_free' => '1',
            'priority_processing' => '1',
            'bulk_downloads' => '0',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('plans', [
            'id' => $plan->id,
            'currency' => 'USD',
            'max_quality' => '1440p',
            'download_limit' => 25,
            'ad_free' => true,
            'priority_processing' => true,
            'bulk_downloads' => false,
        ]);
        $this->assertSame(['mp4', 'webm'], $plan->fresh()->formats);
    }

    public function test_entitlement_service_distinguishes_general_premium_from_specific_plans(): void
    {
        $user = User::factory()->create();
        $premiumPlan = Plan::create([
            'name' => 'Pro',
            'slug' => 'test-pro',
            'monthly_price' => 10,
            'annual_price' => 100,
            'currency' => 'USD',
            'is_free' => false,
            'premium_eligible' => true,
            'is_active' => true,
        ]);
        $specificPlan = Plan::create([
            'name' => 'Creator',
            'slug' => 'test-creator',
            'monthly_price' => 7,
            'annual_price' => 70,
            'currency' => 'USD',
            'is_free' => false,
            'premium_eligible' => false,
            'is_active' => true,
        ]);
        $feature = DownloadFeature::query()->where('key', 'resolution.1440p')->firstOrFail();
        $feature->update(['access_mode' => 'plans']);
        $feature->plans()->sync([$specificPlan->id]);

        $service = app(DownloadEntitlementService::class);
        $this->assertFalse($service->resolve('resolution.1440p', $user)['allowed']);

        Subscription::create(['user_id' => $user->id, 'plan_id' => $premiumPlan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);
        $this->assertFalse($service->resolve('resolution.1440p', $user)['allowed']);

        $feature->update(['access_mode' => 'premium']);
        $this->assertTrue($service->resolve('resolution.1440p', $user)['allowed']);

        $feature->update(['access_mode' => 'plans']);
        $this->assertFalse($service->resolve('resolution.1440p', $user)['allowed']);
        $specificPlan->update(['premium_eligible' => true]);
        Subscription::create(['user_id' => $user->id, 'plan_id' => $specificPlan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);
        $this->assertTrue($service->resolve('resolution.1440p', $user)['allowed']);
    }

    public function test_public_homepage_receives_database_backed_entitlements(): void
    {
        $response = $this->get(route('home'));

        $response->assertOk()->assertSee('downloaderForm(')->assertSee('WebM');
        $this->assertStringContainsString('resolution.1080p', (string) $response->getContent());
    }

    public function test_public_format_options_follow_enabled_database_rules(): void
    {
        $service = app(DownloadEntitlementService::class);

        $this->assertSame(['mp4', 'mp3', 'webm'], array_column($service->publicFormatOptions(), 'value'));

        DownloadFeature::query()->where('key', 'format.webm')->update(['is_enabled' => false]);

        $this->assertSame(['mp4', 'mp3'], array_column($service->publicFormatOptions(), 'value'));
    }

    public function test_admin_can_persist_download_reuse_controls(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.download-experience.settings.update'), [
            'download_card_heading' => 'Video Found',
            'download_card_description' => 'Choose a format.',
            'download_card_button_label' => 'Download Now',
            'download_card_preview_label' => 'Quick preview',
            'download_card_border_radius' => 18,
            'download_card_primary_color' => '#7C3AED',
            'download_metadata_cache_enabled' => '1',
            'download_duplicate_processing_enabled' => '1',
            'download_shared_reuse_enabled' => '0',
            'download_metadata_cache_lifetime' => 15,
            'download_processed_file_retention' => 120,
            'download_max_cache_storage' => 2048,
            'download_auto_cleanup_enabled' => '1',
            'download_cache_validate_files' => '1',
            'download_reuse_url_variations' => '1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_settings', ['key' => 'download_metadata_cache_lifetime', 'value' => '15']);
        $this->assertDatabaseHas('site_settings', ['key' => 'download_shared_reuse_enabled', 'value' => '0']);
        $this->assertDatabaseHas('site_settings', ['key' => 'download_max_cache_storage', 'value' => '2048']);
    }

    public function test_package_limits_enforce_daily_duration_size_and_concurrency_rules(): void
    {
        $user = User::factory()->create();
        $plan = Plan::create([
            'name' => 'Limited',
            'slug' => 'limited',
            'monthly_price' => 10,
            'annual_price' => 100,
            'currency' => 'USD',
            'is_free' => false,
            'premium_eligible' => true,
            'download_limit' => 1,
            'max_video_duration' => 120,
            'max_file_size' => 1000,
            'concurrent_downloads' => 2,
            'file_retention_minutes' => 30,
            'is_active' => true,
        ]);
        Subscription::create(['user_id' => $user->id, 'plan_id' => $plan->id, 'status' => 'active', 'billing_cycle' => 'monthly']);
        DownloadJob::create(['user_id' => $user->id, 'url' => 'https://youtube.com/watch?v=limit-test', 'format' => 'mp4', 'format_id' => '137', 'status' => 'completed']);

        $service = app(DownloadEntitlementService::class);
        $this->assertSame(30, $service->fileRetentionMinutes($user));
        $this->assertSame('Your daily download limit has been reached. Upgrade your plan or try again tomorrow.', $service->downloadLimitError($user, ['duration' => 60], ['filesize' => 500], 0));

        DownloadJob::query()->update(['status' => 'failed']);
        $this->assertSame('This video is longer than your subscription allows.', $service->downloadLimitError($user, ['duration' => 121], ['filesize' => 500], 0));
        $this->assertSame('This file is larger than your subscription allows.', $service->downloadLimitError($user, ['duration' => 60], ['filesize' => 1001], 0));
        $this->assertSame('Your subscription has reached its concurrent download limit.', $service->downloadLimitError($user, ['duration' => 60], ['filesize' => 500], 2));
    }
}
