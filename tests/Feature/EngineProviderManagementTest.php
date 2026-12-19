<?php

namespace Tests\Feature;

use App\Models\EngineProvider;
use App\Models\EngineProviderUsage;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\UrlSafetyService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class EngineProviderManagementTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_can_save_an_encrypted_provider_and_select_paid_mode(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->post(route('admin.settings.download-engine.providers.store'), [
            'name' => 'Test Provider', 'provider_type' => 'custom_rest', 'base_url' => 'https://api.example.com', 'auth_method' => 'bearer', 'api_key' => 'secret-key', 'api_secret' => 'secret-value', 'analysis_endpoint' => '/analyze', 'download_endpoint' => '/download', 'http_method' => 'POST', 'timeout_seconds' => 30, 'retry_limit' => 1, 'estimated_cost_per_request' => '0.010000', 'priority' => 10,
        ]);

        $response->assertRedirect();
        $provider = EngineProvider::query()->firstOrFail();
        $this->assertSame('secret-key', $provider->api_key);
        $this->assertNotSame('secret-key', $provider->getRawOriginal('api_key'));

        $update = $this->actingAs($admin, 'admin')->put(route('admin.settings.download-engine.update'), [
            'engine_enabled' => '1', 'engine_url' => 'http://engine.test', 'engine_secret' => str_repeat('s', 32), 'engine_max_file_size' => 500, 'engine_max_duration' => 3600, 'engine_timeout' => 300, 'engine_workers' => 2, 'engine_retry_limit' => 2, 'engine_file_expiration' => 60, 'engine_cleanup_interval' => 60, 'engine_mode' => 'paid', 'engine_execution_method' => 'fastapi', 'engine_default_provider_id' => $provider->id,
        ]);

        $update->assertRedirect();
        $this->assertDatabaseHas('site_settings', ['key' => 'download_engine_mode', 'value' => 'paid']);
        $this->assertDatabaseHas('site_settings', ['key' => 'download_engine_default_provider_id', 'value' => (string) $provider->id]);
    }

    public function test_paid_mode_normalizes_a_configured_provider_response(): void
    {
        $this->bypassUrlSafety();
        Http::preventStrayRequests();
        $provider = EngineProvider::create(['name' => 'Test Provider', 'base_url' => 'https://api.example.com', 'api_key' => 'secret-key', 'auth_method' => 'bearer', 'analysis_endpoint' => '/analyze', 'download_endpoint' => '/download', 'is_enabled' => true, 'response_mapping' => []]);
        SiteSetting::updateOrCreate(['key' => 'download_engine_mode'], ['value' => 'paid']);
        SiteSetting::updateOrCreate(['key' => 'download_engine_default_provider_id'], ['value' => (string) $provider->id]);
        Http::fake(['https://api.example.com/analyze' => Http::response(['title' => 'Provider video', 'platform' => 'Vimeo', 'formats' => [['format_id' => 'video-720', 'height' => 720]]])]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://vimeo.com/authorized-test']);

        $response->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('data.title', 'Provider video')->assertJsonPath('data.video_options.0.value', 'video-720');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'https://api.example.com/analyze' && $request->hasHeader('Authorization', 'Bearer secret-key'));
        $this->assertDatabaseHas('engine_provider_usage', ['engine_provider_id' => $provider->id, 'operation' => 'analysis', 'status' => 'success']);
    }

    public function test_paid_provider_quota_prevents_another_request(): void
    {
        $this->bypassUrlSafety();
        Http::preventStrayRequests();
        $provider = EngineProvider::create(['name' => 'Limited Provider', 'base_url' => 'https://api.example.com', 'api_key' => 'secret-key', 'auth_method' => 'bearer', 'analysis_endpoint' => '/analyze', 'download_endpoint' => '/download', 'is_enabled' => true, 'daily_request_limit' => 1]);
        SiteSetting::updateOrCreate(['key' => 'download_engine_mode'], ['value' => 'paid']);
        SiteSetting::updateOrCreate(['key' => 'download_engine_default_provider_id'], ['value' => (string) $provider->id]);
        EngineProviderUsage::create(['engine_provider_id' => $provider->id, 'operation' => 'analysis', 'status' => 'success']);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://vimeo.com/authorized-test']);

        $response->assertStatus(422)->assertJsonPath('status', 'error');
    }

    private function bypassUrlSafety(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            /** @return array{scheme: string, host: string} */
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => (string) parse_url($url, PHP_URL_HOST)];
            }
        });
    }
}
