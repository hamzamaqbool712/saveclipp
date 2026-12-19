<?php

namespace Tests\Feature;

use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Models\User;
use App\Services\PlatformLogoService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class SettingsModuleTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_cannot_open_admin_settings(): void
    {
        $response = $this->get(route('admin.settings.index'));

        $response->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_render_a_selected_settings_section(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.settings.index', ['section' => 'branding']));

        $response->assertOk();
        $response->assertViewHas('section', 'branding');
        $response->assertSee('Website &amp; Branding', false);
    }

    public function test_content_editor_can_manage_local_hero_media(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->get(route('admin.content.landing-page'))
            ->assertOk()
            ->assertSee('Hero Section')
            ->assertSee('/images/hero/hero-landscape.webp', false);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.content.landing-page.hero-media.update'), [
            'action' => 'save',
            'hero_image' => UploadedFile::fake()->image('hero.jpg', 1280, 720),
            'hero_animation_enabled' => '0',
        ]);

        $response->assertRedirect(route('admin.content.landing-page'));
        $this->assertStringContainsString('/storage/branding/hero/', (string) SiteSetting::query()->where('key', 'hero_image_url')->value('value'));
        $this->assertSame('0', SiteSetting::query()->where('key', 'hero_animation_enabled')->value('value'));
        Storage::disk('public')->assertExists((string) str(SiteSetting::query()->where('key', 'hero_image_url')->value('value'))->after('/storage/'));

        $this->actingAs($admin, 'admin')->put(route('admin.content.landing-page.hero-media.update'), ['action' => 'remove'])
            ->assertRedirect(route('admin.content.landing-page'));
        $this->assertSame('/images/hero/hero-landscape.webp', SiteSetting::query()->where('key', 'hero_image_url')->value('value'));
    }

    public function test_admin_can_save_general_settings_without_losing_branding_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $generalResponse = $this->actingAs($admin, 'admin')->put(route('admin.settings.section.update', 'general'), [
            'website_name' => 'Example Downloader',
            'website_url' => 'https://example.test',
            'contact_email' => 'support@example.test',
            'timezone' => 'Asia/Karachi',
        ]);

        $generalResponse->assertRedirect(route('admin.settings.index', ['section' => 'general']));
        $this->assertDatabaseHas('site_settings', ['key' => 'website_name', 'value' => 'Example Downloader']);

        $brandingResponse = $this->actingAs($admin, 'admin')->put(route('admin.settings.section.update', 'branding'), [
            'website_logo_url' => '/storage/branding/logo.svg',
            'favicon_url' => '/storage/branding/favicon.svg',
            'primary_color' => '#123456',
            'secondary_color' => '#234567',
            'accent_color' => '#345678',
        ]);

        $brandingResponse->assertRedirect(route('admin.settings.index', ['section' => 'branding']));
        $this->assertDatabaseHas('site_settings', ['key' => 'website_name', 'value' => 'Example Downloader']);
        $this->assertDatabaseHas('site_settings', ['key' => 'primary_color', 'value' => '#123456']);
    }

    public function test_admin_branding_upload_is_stored_and_persisted(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.settings.section.update', 'branding'), [
            'primary_color' => '#123456',
            'secondary_color' => '#234567',
            'accent_color' => '#345678',
            'website_logo' => UploadedFile::fake()->image('logo.png'),
            'favicon' => UploadedFile::fake()->image('favicon.png'),
        ]);

        $response->assertRedirect(route('admin.settings.index', ['section' => 'branding']));
        $files = Storage::disk('public')->allFiles('branding');
        $this->assertCount(2, $files);
        $this->assertStringContainsString('/storage/branding/', (string) SiteSetting::query()->where('key', 'website_logo_url')->value('value'));
        $this->assertStringContainsString('/storage/branding/', (string) SiteSetting::query()->where('key', 'favicon_url')->value('value'));
    }

    public function test_regular_user_is_forbidden_from_saving_settings(): void
    {
        $user = User::factory()->create(['is_admin' => false]);

        $response = $this->actingAs($user, 'admin')->put(route('admin.settings.section.update', 'general'), [
            'website_name' => 'Should not save',
            'timezone' => 'UTC',
        ]);

        $response->assertForbidden();
        $this->assertDatabaseMissing('site_settings', ['key' => 'website_name', 'value' => 'Should not save']);
    }

    public function test_guest_download_setting_is_enforced_before_engine_work(): void
    {
        SiteSetting::updateOrCreate(['key' => 'allow_guest_downloads'], ['value' => '0', 'type' => 'boolean']);

        $response = $this->postJson(route('downloads.start'), [
            'url' => 'https://youtube.com/watch?v=example',
            'format' => 'mp4',
            'format_id' => '18',
        ]);

        $response->assertUnauthorized();
        $response->assertJsonPath('message', 'Guest downloads are disabled. Please sign in to continue.');
    }

    public function test_saved_branding_and_seo_values_are_rendered_on_the_public_site(): void
    {
        SiteSetting::updateOrCreate(['key' => 'website_name'], ['value' => 'QA Downloader', 'type' => 'string']);
        SiteSetting::updateOrCreate(['key' => 'seo_site_title'], ['value' => 'QA Download Title', 'type' => 'string']);
        SiteSetting::updateOrCreate(['key' => 'primary_color'], ['value' => '#123456', 'type' => 'string']);

        $response = $this->get(route('home'));

        $response->assertOk();
        $response->assertSee('QA Downloader');
        $response->assertSee('<title>QA Download Title</title>', false);
        $response->assertSee('aria-label="QA Downloader home"', false);
        $response->assertSee('--brand-primary: #123456', false);
    }

    public function test_saved_branding_is_rendered_in_the_admin_shell_and_admin_login(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        SiteSetting::updateOrCreate(['key' => 'website_name'], ['value' => 'Acme Media', 'type' => 'string']);
        SiteSetting::updateOrCreate(['key' => 'website_logo_url'], ['value' => '/storage/branding/acme.svg', 'type' => 'string']);

        $dashboard = $this->actingAs($admin, 'admin')->get(route('admin.dashboard'));
        $dashboard->assertOk()
            ->assertSee('Acme Media')
            ->assertSee('/storage/branding/acme.svg', false)
            ->assertSee('alt="Acme Media logo"', false);

        auth('admin')->logout();
        $login = $this->get(route('admin.login'));
        $login->assertOk()
            ->assertSee('<title>Admin Login · Acme Media</title>', false)
            ->assertSee('Acme Media')
            ->assertSee('/storage/branding/acme.svg', false);

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Acme Media')
            ->assertSee('/storage/branding/acme.svg', false)
            ->assertSee('alt="Acme Media logo"', false);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Sign in to Acme Media')
            ->assertSee('/storage/branding/acme.svg', false);
    }

    public function test_maintenance_setting_blocks_public_site_but_preserves_admin_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        SiteSetting::updateOrCreate(['key' => 'maintenance_mode'], ['value' => '1', 'type' => 'boolean']);
        SiteSetting::updateOrCreate(['key' => 'maintenance_message'], ['value' => 'Back soon.', 'type' => 'string']);

        $publicResponse = $this->get(route('home'));
        $adminResponse = $this->actingAs($admin, 'admin')->get(route('admin.settings.index'));

        $publicResponse->assertStatus(503)->assertSee('Back soon.');
        $adminResponse->assertOk();
    }

    public function test_maintenance_response_includes_retry_after_until_configured_completion(): void
    {
        SiteSetting::updateOrCreate(['key' => 'maintenance_mode'], ['value' => '1', 'type' => 'boolean']);
        SiteSetting::updateOrCreate(['key' => 'maintenance_completion_at'], ['value' => CarbonImmutable::now()->addMinutes(20)->toIso8601String(), 'type' => 'string']);
        SiteSetting::updateOrCreate(['key' => 'maintenance_timezone'], ['value' => 'UTC', 'type' => 'string']);

        $response = $this->get(route('home'));

        $response->assertStatus(503)->assertHeader('Retry-After');
    }

    public function test_registration_setting_hides_the_registration_endpoint(): void
    {
        SiteSetting::updateOrCreate(['key' => 'allow_registration'], ['value' => '0', 'type' => 'boolean']);

        $response = $this->get(route('register'));

        $response->assertNotFound();
    }

    public function test_supported_platforms_admin_uses_a_paginated_table_and_drawer_editor(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.settings.index', ['section' => 'platforms']));

        $response->assertOk()
            ->assertSee('Primary provider')
            ->assertSee('Verification')
            ->assertSee('data-platform-drawer', false)
            ->assertSee('data-platform-edit', false)
            ->assertDontSee('<details>', false);
    }

    public function test_platform_logo_resolver_uses_the_supplied_local_asset_mapping(): void
    {
        $logos = app(PlatformLogoService::class);
        $legacySite = new SupportedSite(['domain' => 'youtube.com', 'logo_path' => '/images/platforms/youtube.svg']);

        $this->assertSame('/assets/platforms/youtube.svg', $logos->defaultFor(['domain' => 'youtube.com']));
        $this->assertSame('/assets/platforms/internet-archive.svg', $logos->defaultFor(['domain' => 'archive.org']));
        $this->assertSame('/assets/platforms/niconico.svg', $logos->defaultFor(['domain' => 'nicovideo.jp']));
        $this->assertSame('/assets/platforms/youtube.svg', $logos->resolve($legacySite));
        $this->assertSame('/assets/platforms/youtube.svg', $legacySite->logo_path);
    }

    public function test_platform_visibility_is_database_driven_on_public_homepage(): void
    {
        SupportedSite::create(['name' => 'Visible QA Platform', 'domain' => 'visible-qa.example', 'category' => 'Video', 'is_enabled' => true, 'is_verified' => true, 'public_visible' => true, 'is_featured' => true, 'sort_order' => 1]);
        SupportedSite::create(['name' => 'Hidden QA Platform', 'domain' => 'hidden-qa.example', 'category' => 'Video', 'is_enabled' => true, 'is_verified' => true, 'public_visible' => true, 'is_featured' => false, 'sort_order' => 2]);
        SupportedSite::create(['name' => 'Disabled QA Platform', 'domain' => 'disabled-qa.example', 'category' => 'Video', 'is_enabled' => false, 'is_verified' => true, 'public_visible' => true, 'is_featured' => true, 'sort_order' => 3]);

        $response = $this->get(route('home'));

        $response->assertOk()->assertSee('Visible QA Platform')->assertDontSee('Disabled QA Platform');
        $homepageSection = Str::before(Str::after($response->getContent(), '<section class="soft-section py-10">'), '</section>');
        $this->assertStringNotContainsString('Hidden QA Platform', $homepageSection);
    }

    public function test_disabled_platform_is_rejected_before_analysis(): void
    {
        SupportedSite::create(['name' => 'Disabled Analysis Platform', 'domain' => 'disabled-analysis.example', 'category' => 'Video', 'is_enabled' => false, 'is_verified' => true, 'public_visible' => true]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://disabled-analysis.example/video/123']);

        $response->assertStatus(422)->assertJsonPath('error.code', 'unsupported_platform');
    }

    public function test_platform_drawer_update_persists_visibility_and_engine_configuration(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $site = SupportedSite::create(['name' => 'Drawer QA Platform', 'domain' => 'drawer-qa.example', 'category' => 'Video', 'is_enabled' => false, 'is_verified' => false, 'public_visible' => false, 'is_featured' => false]);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.settings.sites.update', $site), [
            'name' => 'Updated Drawer QA Platform', 'domain' => 'drawer-qa.example', 'category' => 'Video', 'sort_order' => 4,
            'engine_mode' => 'free', 'is_enabled' => '1', 'is_verified' => '1', 'public_visible' => '1', 'is_featured' => '1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('supported_sites', ['id' => $site->id, 'name' => 'Updated Drawer QA Platform', 'engine_mode' => 'free', 'is_enabled' => true, 'is_verified' => true, 'public_visible' => true, 'is_featured' => true]);
    }
}
