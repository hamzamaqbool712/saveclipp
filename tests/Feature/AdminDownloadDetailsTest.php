<?php

namespace Tests\Feature;

use App\Exceptions\VideoAnalysisException;
use App\Models\DownloadErrorLog;
use App\Models\DownloadJob;
use App\Models\RestrictedVideoUrl;
use App\Models\User;
use App\Services\ContentRestrictionService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class AdminDownloadDetailsTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_downloads_page_shows_latest_five_failed_requests_and_legacy_view_all_redirects(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        foreach (range(1, 7) as $number) {
            $errorLog = DownloadErrorLog::create([
                'source_platform' => 'YouTube',
                'error_code' => 'network_error',
                'context' => 'analysis',
                'message' => 'failure-'.$number,
            ]);
            $errorLog->created_at = now()->addSeconds($number);
            $errorLog->saveQuietly();
        }

        $latestResponse = $this->actingAs($admin, 'admin')->get(route('admin.downloads.index'));
        $latestResponse->assertOk()
            ->assertSee('failure-7')
            ->assertSee('failure-3')
            ->assertDontSee('failure-2')
            ->assertSee('View all failed requests')
            ->assertSee('/assets/platforms/youtube.svg');

        $this->actingAs($admin, 'admin')
            ->get(route('admin.downloads.index', ['show_failed' => 1]))
            ->assertRedirect(route('admin.downloads.failed-requests'));
    }

    public function test_authorised_admin_can_view_real_download_details_and_missing_file_state(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $download = DownloadJob::create([
            'url' => 'https://www.youtube.com/watch?v=detail-test',
            'source_platform' => 'YouTube',
            'title' => 'A real download record',
            'format' => 'mp4',
            'quality' => '1080p',
            'status' => 'completed',
            'completed_at' => now(),
            'metadata' => ['video_id' => 'detail-test'],
        ]);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.downloads.show', $download));

        $response->assertOk();
        $response->assertSee('A real download record');
        $response->assertSee('File availability');
        $response->assertSee('Missing');
        $response->assertSee('Unavailable');
    }

    public function test_expired_completed_download_separates_processing_and_file_statuses(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $download = DownloadJob::create([
            'url' => 'https://www.youtube.com/watch?v=expired-detail-test',
            'source_platform' => 'YouTube',
            'title' => 'Expired detail record',
            'format' => 'mp4',
            'status' => 'expired',
            'completed_at' => now()->subHour(),
            'file_expires_at' => now()->subMinute(),
            'metadata' => ['video_id' => 'expired-detail-test'],
        ]);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.downloads.show', $download));

        $response->assertOk();
        $response->assertSee('Processing status');
        $response->assertSee('File availability');
        $response->assertSee('Completed');
        $response->assertSee('Expired');
        $response->assertSee('Not reviewed');
        $response->assertSee('youtube-nocookie.com/embed/expired-detail-test');
        $response->assertSee('Playable when the original source permits embedding.');
        $response->assertSee('data-copy-feedback');
        $response->assertSee('Copy source URL');
        $response->assertDontSee(route('admin.downloads.media', $download));
        $this->assertSame(1, DownloadJob::query()->count());
    }

    public function test_media_endpoint_streams_only_authorised_files_and_supports_ranges(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $download = DownloadJob::create([
            'url' => 'https://www.youtube.com/watch?v=range-test',
            'title' => 'Range test',
            'format' => 'mp4',
            'status' => 'completed',
            'file_path' => 'downloads/range-test.mp4',
            'file_size' => 10,
        ]);
        Storage::disk('public')->put($download->file_path, '0123456789');

        $response = $this->actingAs($admin, 'admin')
            ->withHeader('Range', 'bytes=2-5')
            ->get(route('admin.downloads.media', $download));

        $response->assertStatus(206);
        $response->assertHeader('Accept-Ranges', 'bytes');
        $response->assertHeader('Content-Range', 'bytes 2-5/10');
        $this->assertSame('2345', $response->streamedContent());
    }

    public function test_banning_a_video_persists_a_scoped_restriction_and_unban_restores_eligibility(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $download = DownloadJob::create([
            'url' => 'https://www.youtube.com/watch?v=moderation-test',
            'source_platform' => 'YouTube',
            'title' => 'Moderation test',
            'status' => 'completed',
            'metadata' => ['video_id' => 'moderation-test'],
        ]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.downloads.moderate', $download), [
                'reason' => 'copyright',
                'scope' => 'video',
                'permanent' => 1,
                'notes' => 'Confirmed infringement',
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $download->refresh();
        $restriction = RestrictedVideoUrl::query()->where('normalized_url', 'youtube.com/watch?v=moderation-test')->firstOrFail();
        $this->assertSame('banned', $download->moderation_status);
        $this->assertSame('video', $restriction->scope);
        $this->assertTrue($restriction->is_enabled);

        $this->expectException(VideoAnalysisException::class);
        app(ContentRestrictionService::class)->assertAllowed('https://www.youtube.com/watch?feature=share&v=moderation-test', [], true);
    }

    public function test_unban_disables_the_linked_restriction(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $download = DownloadJob::create([
            'url' => 'https://www.youtube.com/watch?v=unban-test',
            'status' => 'completed',
            'moderation_status' => 'banned',
            'moderation_restriction_type' => RestrictedVideoUrl::class,
            'moderation_restriction_id' => null,
        ]);
        $restriction = RestrictedVideoUrl::create([
            'url' => $download->url,
            'normalized_url' => 'youtube.com/watch?v=unban-test',
            'scope' => 'video',
            'reason' => 'Test restriction',
            'is_enabled' => true,
            'created_by' => $admin->id,
        ]);
        $download->update(['moderation_restriction_id' => $restriction->id]);

        $this->actingAs($admin, 'admin')
            ->post(route('admin.downloads.unban', $download))
            ->assertRedirect();

        $this->assertDatabaseHas('restricted_video_urls', ['id' => $restriction->id, 'is_enabled' => false]);
        $this->assertDatabaseHas('download_jobs', ['id' => $download->id, 'moderation_status' => 'not_reviewed']);
    }

    public function test_customer_signed_delivery_is_blocked_for_a_moderated_video(): void
    {
        Storage::fake('local');
        $customer = User::factory()->create();
        $download = DownloadJob::create([
            'user_id' => $customer->id,
            'url' => 'https://www.youtube.com/watch?v=delivery-blocked',
            'title' => 'Blocked delivery',
            'format' => 'mp4',
            'status' => 'completed',
            'file_path' => 'downloads/blocked.mp4',
            'moderation_status' => 'banned',
            'moderation_expires_at' => now()->addDay(),
        ]);
        Storage::disk('local')->put($download->file_path, 'private media');

        $response = $this->actingAs($customer, 'web')->get(URL::temporarySignedRoute('downloads.file', now()->addMinute(), ['download' => $download], absolute: false));

        $response->assertForbidden();
    }
}
