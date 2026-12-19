<?php

namespace Tests\Feature;

use App\Models\DownloadErrorLog;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\DownloadErrorPresenter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DownloadErrorStateTest extends TestCase
{
    use RefreshDatabase;

    public function test_processing_failures_are_classified_without_exposing_internal_details(): void
    {
        $presenter = app(DownloadErrorPresenter::class);

        $this->assertSame('processing_timeout', $presenter->present('The local download timed out.', 'download')['code']);
        $this->assertSame('quality_unavailable', $presenter->present('The requested quality is no longer available.', 'download')['code']);
        $this->assertSame('ffmpeg_failure', $presenter->present('FFmpeg could not merge the selected media streams.', 'download')['code']);
        $this->assertSame('file_size_limit', $presenter->present('The processed file exceeds the output size allowed by the subscription.', 'download')['code']);
    }

    public function test_unsupported_analysis_returns_a_structured_error_and_redacted_log(): void
    {
        $response = $this->postJson('/downloads/analyze', ['url' => 'https://example.com/watch?v=private-id']);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'unsupported_platform')
            ->assertJsonPath('error.retryable', false)
            ->assertJsonPath('error.contact_support', false);

        $this->assertDatabaseHas('download_error_logs', ['error_code' => 'unsupported_platform', 'context' => 'analysis']);
        $this->assertStringNotContainsString('private-id', (string) DownloadErrorLog::query()->latest('id')->value('url'));
    }

    public function test_authorized_admin_can_save_error_message_overrides(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.download-experience.settings.update'), [
            'download_card_heading' => 'Video Found',
            'download_card_description' => 'Choose a format.',
            'download_card_button_label' => 'Download Now',
            'download_card_preview_label' => 'Quick preview',
            'download_card_border_radius' => 18,
            'download_card_primary_color' => '#7C3AED',
            'download_error_messages' => [
                'private_video' => [
                    'title' => 'Private source',
                    'description' => 'Choose a public video.',
                    'icon' => 'lock-keyhole',
                    'badge' => 'Private',
                    'action_label' => 'Try Another Link',
                    'help_message' => 'Use a public link.',
                    'contact_support' => '1',
                    'retryable' => '0',
                ],
            ],
        ]);

        $response->assertRedirect();
        $stored = json_decode((string) SiteSetting::query()->where('key', 'download_error_messages')->value('value'), true);
        $this->assertSame('Private source', $stored['private_video']['title']);
    }

    public function test_admin_has_a_dedicated_failed_requests_page_and_legacy_link_redirects(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        DownloadErrorLog::create([
            'source_platform' => 'YouTube',
            'error_code' => 'network_error',
            'context' => 'analysis',
            'message' => 'Temporary source failure.',
            'metadata' => ['retryable' => true],
        ]);

        $this->actingAs($admin, 'admin')->get(route('admin.downloads.failed-requests'))
            ->assertOk()
            ->assertSee('Failed Requests')
            ->assertSee('Temporary source failure.');

        $this->actingAs($admin, 'admin')->get(route('admin.downloads.index', ['show_failed' => 1]))
            ->assertRedirect(route('admin.downloads.failed-requests'));
    }
}
