<?php

namespace Tests\Feature;

use App\Jobs\ProcessAdvancedMediaJob;
use App\Models\AdvancedMediaJob;
use App\Models\AdvancedMediaPreset;
use App\Models\AdvancedMediaTool;
use App\Models\Plan;
use App\Models\SupportedSite;
use App\Models\User;
use App\Services\AdvancedMediaProbeService;
use App\Services\AdvancedMediaProcessor;
use App\Services\AdvancedMediaSourceService;
use Database\Seeders\AdvancedMediaToolsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AdvancedMediaToolsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(AdvancedMediaToolsSeeder::class);
    }

    public function test_public_tools_directory_uses_database_registry(): void
    {
        $response = $this->get(route('advanced-media.tools.index'));

        $response->assertStatus(200);
        $response->assertSee('Advanced Media Tools');
        $response->assertSee('Smart Video Trimmer');
        $response->assertSee('Search media tools');
        $response->assertSee('All Tools');
    }

    public function test_registered_tool_requires_an_account_before_processing(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();

        $response = $this->postJson(route('advanced-media.jobs.store', $tool), ['media' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4')]);

        $response->assertForbidden();
        $this->assertDatabaseCount('advanced_media_jobs', 0);
    }

    public function test_public_tool_page_exposes_real_input_modes_and_tool_specific_action(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'video-compressor')->firstOrFail();
        $tool->update(['access_mode' => 'everyone']);

        $response = $this->get(route('advanced-media.tools.show', $tool));

        $response->assertOk()
            ->assertSee('Paste URL')
            ->assertSee('Compress Video')
            ->assertSee('direct media URL');
    }

    public function test_tool_page_populates_the_shared_tools_navigation(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();

        $this->get(route('advanced-media.tools.show', $tool))
            ->assertOk()
            ->assertSee('Video Compressor')
            ->assertSee(route('advanced-media.tools.show', ['tool' => 'video-compressor']), false);
    }

    public function test_eligible_user_can_queue_a_local_media_job(): void
    {
        Queue::fake();
        $user = User::factory()->create();
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();

        $response = $this->actingAs($user, 'web')->postJson(route('advanced-media.jobs.store', $tool), ['media' => UploadedFile::fake()->create('clip.mp4', 100, 'video/mp4'), 'settings' => ['start' => 0, 'end' => 5]]);

        $response->assertStatus(202);
        $this->assertDatabaseHas('advanced_media_jobs', ['user_id' => $user->id, 'advanced_media_tool_id' => $tool->id, 'status' => 'queued']);
        Queue::assertPushed(ProcessAdvancedMediaJob::class);
    }

    public function test_local_upload_job_reaches_completed_with_a_verified_mp3(): void
    {
        $ffmpeg = new Process([config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-version']);
        $ffmpeg->run();
        if (! $ffmpeg->isSuccessful()) {
            $this->markTestSkipped('FFmpeg is not installed.');
        }

        Queue::fake();
        $user = User::factory()->create();
        $tool = AdvancedMediaTool::query()->where('slug', 'audio-converter')->firstOrFail();
        $tool->update(['access_mode' => 'everyone']);
        $fixture = storage_path('framework/testing/advanced-media-api-fixture.mp4');
        if (! is_dir(dirname($fixture))) {
            mkdir(dirname($fixture), 0750, true);
        }
        $generator = new Process([
            config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-y', '-f', 'lavfi', '-i', 'testsrc=size=320x180:rate=24',
            '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=44100', '-t', '2', '-c:v', 'libx264',
            '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', $fixture,
        ]);
        $generator->run();
        $this->assertTrue($generator->isSuccessful(), $generator->getErrorOutput());

        try {
            $upload = new UploadedFile($fixture, 'authorized-fixture.mp4', 'video/mp4', null, true);
            $response = $this->actingAs($user, 'web')->postJson(route('advanced-media.jobs.store', $tool), [
                'media' => $upload,
                'output_format' => 'mp3',
                'settings' => ['bitrate' => '192k'],
            ]);
            $response->assertAccepted();
            $job = AdvancedMediaJob::query()->latest('id')->firstOrFail();

            (new ProcessAdvancedMediaJob($job->id))->handle(app(AdvancedMediaProcessor::class), app(AdvancedMediaSourceService::class), app(AdvancedMediaProbeService::class));

            $job->refresh();
            $this->assertSame('completed', $job->status);
            $this->assertNotNull($job->output_path);
            $this->assertTrue(Storage::disk('local')->exists($job->output_path));
            $this->assertSame('mp3', pathinfo($job->output_path, PATHINFO_EXTENSION));
            $this->assertSame(192000, (int) data_get($job->output_metadata, 'audio.bitrate'));
        } finally {
            @unlink($fixture);
            if (isset($job) && $job->output_path) {
                Storage::disk('local')->delete($job->output_path);
            }
        }
    }

    public function test_supported_platform_url_is_deferred_to_the_media_queue(): void
    {
        Queue::fake();
        Storage::fake('local');
        $user = User::factory()->create();
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();
        SupportedSite::query()->firstOrCreate(['domain' => 'youtube.com'], ['name' => 'YouTube', 'category' => 'Video', 'is_enabled' => true, 'is_verified' => true]);
        Storage::disk('local')->put('downloads/advanced-source.mp4', 'prepared media');

        $response = $this->actingAs($user, 'web')->postJson(route('advanced-media.jobs.store', $tool), ['source_url' => 'https://youtu.be/authorized1?si=tracking', 'settings' => ['start' => 0, 'end' => 1]]);

        $response->assertAccepted()->assertJsonPath('job.status', 'queued');
        $job = AdvancedMediaJob::query()->latest('id')->firstOrFail();
        $this->assertNull($job->input_path);
        $this->assertNull($job->input_metadata);
        $this->assertSame('https://youtu.be/authorized1?si=tracking', data_get($job->settings, 'source_url'));
        Queue::assertPushed(ProcessAdvancedMediaJob::class);
    }

    public function test_stale_queued_media_job_returns_a_terminal_failure(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();
        $job = AdvancedMediaJob::query()->create([
            'uuid' => (string) Str::uuid(),
            'advanced_media_tool_id' => $tool->id,
            'status' => 'queued',
            'stage' => 'queued',
        ]);
        $job->forceFill(['created_at' => now()->subMinutes(3), 'updated_at' => now()->subMinutes(3)])->saveQuietly();

        $response = $this->getJson(URL::temporarySignedRoute('advanced-media.jobs.status', now()->addMinute(), ['job' => $job->uuid], absolute: false));

        $response->assertOk()->assertJsonPath('job.status', 'failed')->assertJsonPath('job.error', 'The media worker did not start this job. Please try again.');
    }

    public function test_admin_can_update_tool_visibility_and_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();

        $response = $this->actingAs($admin, 'admin')->put(route('admin.advanced-media-tools.tools.update', $tool), ['name' => $tool->name, 'description' => $tool->description, 'access_mode' => 'premium', 'sort_order' => 25, 'is_enabled' => '1', 'show_on_landing' => '0', 'show_in_download_card' => '1']);

        $response->assertRedirect();
        $this->assertDatabaseHas('advanced_media_tools', ['id' => $tool->id, 'access_mode' => 'premium', 'show_on_landing' => false, 'sort_order' => 25]);
    }

    public function test_admin_drawer_can_save_tool_as_json_and_requires_plans_for_selected_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin, 'admin')->putJson(route('admin.advanced-media-tools.tools.update', $tool), [
            'name' => 'Updated trimmer',
            'description' => 'Updated description',
            'category' => $tool->category,
            'access_mode' => 'plans',
            'plan_ids' => [$plan->id],
            'sort_order' => 12,
            'is_enabled' => true,
            'show_on_landing' => true,
            'show_in_download_card' => false,
        ])->assertOk()->assertJsonPath('tool.access_mode', 'plans')->assertJsonPath('tool.plan_ids.0', $plan->id);

        $this->assertDatabaseHas('advanced_media_tools', ['id' => $tool->id, 'name' => 'Updated trimmer', 'access_mode' => 'plans']);
        $this->assertDatabaseHas('advanced_media_tool_plan', ['advanced_media_tool_id' => $tool->id, 'plan_id' => $plan->id]);

        $this->actingAs($admin, 'admin')->putJson(route('admin.advanced-media-tools.tools.update', $tool), [
            'name' => 'Updated trimmer',
            'description' => 'Updated description',
            'category' => $tool->category,
            'access_mode' => 'plans',
            'sort_order' => 12,
            'is_enabled' => true,
            'show_on_landing' => true,
            'show_in_download_card' => false,
        ])->assertUnprocessable()->assertJsonValidationErrors('plan_ids');
    }

    public function test_admin_can_bulk_update_tool_status_and_package_access(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $tools = AdvancedMediaTool::query()->limit(2)->get();
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin, 'admin')->post(route('admin.advanced-media-tools.tools.bulk'), [
            'tool_ids' => $tools->pluck('id')->all(),
            'action' => 'assign_plans',
            'plan_ids' => [$plan->id],
        ])->assertRedirect();

        foreach ($tools as $tool) {
            $this->assertDatabaseHas('advanced_media_tools', ['id' => $tool->id, 'access_mode' => 'plans']);
            $this->assertDatabaseHas('advanced_media_tool_plan', ['advanced_media_tool_id' => $tool->id, 'plan_id' => $plan->id]);
        }
    }

    public function test_admin_can_toggle_tool_status_from_the_registry(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();

        $this->actingAs($admin, 'admin')->patchJson(route('admin.advanced-media-tools.tools.toggle', $tool), ['is_enabled' => false])
            ->assertOk()
            ->assertJsonPath('is_enabled', false);

        $this->assertDatabaseHas('advanced_media_tools', ['id' => $tool->id, 'is_enabled' => false]);
    }

    public function test_admin_dashboard_renders_real_registry_and_settings(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.advanced-media-tools.index'));

        $response->assertOk();
        $response->assertSee('Package permissions');
        $response->assertSee('Smart Video Trimmer');
    }

    public function test_seeder_is_idempotent_and_does_not_overwrite_tool_configuration(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'video-trimmer')->firstOrFail();
        $tool->update(['name' => 'My custom trimmer', 'access_mode' => 'premium', 'sort_order' => 777]);
        DB::table('advanced_media_settings')->where('key', 'advanced_media_landing_heading')->update(['value' => json_encode('Custom heading')]);

        $this->seed(AdvancedMediaToolsSeeder::class);

        $this->assertSame(20, AdvancedMediaTool::count());
        $this->assertSame('My custom trimmer', $tool->fresh()->name);
        $this->assertSame('premium', $tool->fresh()->access_mode);
        $this->assertSame(777, $tool->fresh()->sort_order);
        $this->assertSame('Custom heading', json_decode((string) DB::table('advanced_media_settings')->where('key', 'advanced_media_landing_heading')->value('value'), true));
    }

    public function test_admin_can_create_duplicate_toggle_and_delete_database_preset(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $payload = ['type' => 'resolution', 'slug' => '4320p', 'name' => '4320p 8K', 'value' => '4320p', 'access_mode' => 'premium', 'sort_order' => 40, 'is_enabled' => '1'];

        $this->actingAs($admin, 'admin')->post(route('admin.advanced-media-tools.presets.store'), $payload)->assertRedirect();
        $preset = AdvancedMediaPreset::query()->where('slug', '4320p')->firstOrFail();
        $this->assertDatabaseHas('advanced_media_presets', ['slug' => '4320p', 'access_mode' => 'premium']);
        $this->actingAs($admin, 'admin')->post(route('admin.advanced-media-tools.presets.duplicate', $preset))->assertRedirect();
        $this->actingAs($admin, 'admin')->patch(route('admin.advanced-media-tools.presets.toggle', $preset))->assertRedirect();
        $this->assertFalse($preset->fresh()->is_enabled);
        $this->actingAs($admin, 'admin')->delete(route('admin.advanced-media-tools.presets.destroy', $preset))->assertRedirect();
        $this->assertDatabaseMissing('advanced_media_presets', ['id' => $preset->id]);
    }

    public function test_batch_url_analysis_deduplicates_urls_and_returns_individual_failures(): void
    {
        $tool = AdvancedMediaTool::query()->where('slug', 'batch-manager')->firstOrFail();
        $tool->update(['access_mode' => 'everyone']);

        $response = $this->postJson(route('advanced-media.batch.analyze', $tool), ['urls' => "https://example.com/video\nhttps://example.com/video"]);

        $response->assertCreated()->assertJsonPath('items.0.status', 'failed');
        $this->assertDatabaseCount('advanced_media_batches', 1);
        $this->assertDatabaseCount('advanced_media_batch_items', 1);
    }

    public function test_admin_can_cancel_an_advanced_media_job(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $tool = AdvancedMediaTool::query()->where('slug', 'video-information')->firstOrFail();
        $job = AdvancedMediaJob::query()->create(['uuid' => (string) Str::uuid(), 'advanced_media_tool_id' => $tool->id, 'status' => 'queued', 'stage' => 'queued', 'original_filename' => 'clip.mp4', 'input_path' => 'missing.mp4', 'input_format' => 'mp4', 'output_format' => 'json']);

        $this->actingAs($admin, 'admin')->post(route('admin.advanced-media-tools.jobs.cancel', $job))->assertRedirect();
        $this->assertDatabaseHas('advanced_media_jobs', ['id' => $job->id, 'status' => 'cancelled']);
    }

    public function test_admin_can_save_processing_limits_for_active_plans(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $plan = Plan::query()->where('slug', 'pro')->firstOrFail();

        $this->actingAs($admin, 'admin')->put(route('admin.advanced-media-tools.limits.update'), [
            'plans' => [
                $plan->id => [
                    'max_file_size' => 524288000,
                    'max_video_duration' => 7200,
                    'batch_download_limit' => 5,
                    'processing_timeout_seconds' => 1800,
                    'file_retention_minutes' => 120,
                    'queue_concurrency' => 2,
                    'max_quality' => '2160p',
                ],
            ],
        ])->assertRedirect();

        $this->assertDatabaseHas('plans', ['id' => $plan->id, 'max_file_size' => 524288000, 'max_video_duration' => 7200, 'batch_download_limit' => 5, 'processing_timeout_seconds' => 1800]);
    }
}
