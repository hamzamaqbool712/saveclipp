<?php

namespace Tests\Feature;

use App\Jobs\ProcessDownloadJob;
use App\Models\DownloadJob;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\DownloadEngineClient;
use App\Services\DownloadEntitlementService;
use App\Services\DownloadProviderManager;
use App\Services\DownloadReuseService;
use App\Services\MediaValidationService;
use App\Services\UrlSafetyService;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class DownloadEngineIntegrationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_admin_saves_an_encrypted_engine_secret_and_syncs_limits(): void
    {
        Http::fake(['http://engine.test/*' => Http::response(['status' => 'updated'])]);
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $response = $this->actingAs($admin, 'admin')->put(route('admin.settings.download-engine.update'), [
            'engine_enabled' => '1',
            'engine_url' => 'http://engine.test',
            'engine_secret' => str_repeat('s', 32),
            'engine_max_file_size' => 600,
            'engine_max_duration' => 7200,
            'engine_timeout' => 600,
            'engine_workers' => 3,
            'engine_retry_limit' => 2,
            'engine_file_expiration' => 60,
            'engine_cleanup_interval' => 90,
            'engine_mode' => 'free',
            'engine_execution_method' => 'fastapi',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_settings', ['key' => 'download_engine_enabled', 'value' => '1']);
        $stored = SiteSetting::query()->where('key', 'download_engine_api_secret')->value('value');
        $this->assertNotSame(str_repeat('s', 32), $stored);
        $this->assertSame(str_repeat('s', 32), Crypt::decryptString($stored));
        Http::assertSent(fn (ClientRequest $request): bool => $request->method() === 'PUT' && $request->url() === 'http://engine.test/api/v1/config');
    }

    public function test_public_analysis_is_forwarded_to_the_private_engine_without_exposing_its_secret(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($this->analysis())]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=authorized-test']);

        $response->assertOk()->assertJsonPath('data.title', 'Authorized test video')->assertJsonFragment(['value' => 'webm']);
        Http::assertSent(fn (ClientRequest $request): bool => $request->hasHeader('X-Engine-Secret', str_repeat('s', 32)));
    }

    public function test_subtitle_preview_uses_the_configured_engine_instead_of_a_local_binary(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = array_merge($this->analysis(), [
            'subtitle_options' => [[
                'value' => 'en__manual__srt',
                'language' => 'en',
                'language_name' => 'English',
                'source_type' => 'manual',
                'source_label' => 'Manual captions',
                'extension' => 'srt',
            ]],
        ]);
        Http::fake([
            'http://engine.test/api/v1/analyze' => Http::response($analysis),
            'http://engine.test/api/v1/subtitles/preview' => Http::response([
                'status' => 'success',
                'data' => [
                    'content' => "1\n00:00:01,000 --> 00:00:02,500\nHello SaveClipp\n",
                    'extension' => 'srt',
                    'filesize' => 49,
                ],
            ]),
        ]);

        $response = $this->postJson(route('downloads.subtitles.preview'), [
            'url' => 'https://youtube.com/watch?v=authorized-subtitles',
            'format_id' => 'en__manual__srt',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.language', 'en')
            ->assertJsonPath('data.cues.0.timestamp', '00:00:01')
            ->assertJsonPath('data.cues.0.text', 'Hello SaveClipp');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://engine.test/api/v1/subtitles/preview'
            && $request->data()['format_id'] === 'en__manual__srt');
    }

    public function test_multiple_subtitle_tracks_are_exported_through_the_engine_package_endpoint(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = array_merge($this->analysis(), [
            'subtitle_options' => [
                ['value' => 'en__manual__srt', 'language' => 'en', 'language_name' => 'English', 'source_type' => 'manual', 'source_label' => 'Manual captions', 'extension' => 'srt'],
                ['value' => 'ur__manual__srt', 'language' => 'ur', 'language_name' => 'Urdu', 'source_type' => 'manual', 'source_label' => 'Manual captions', 'extension' => 'srt'],
            ],
        ]);
        Http::fake([
            'http://engine.test/api/v1/analyze' => Http::response($analysis),
            'http://engine.test/api/v1/subtitles/package' => Http::response('PK\x03\x04', 200, ['Content-Type' => 'application/zip']),
        ]);

        $response = $this->postJson(route('downloads.subtitles.package'), [
            'url' => 'https://youtube.com/watch?v=authorized-subtitles',
            'format_ids' => ['en__manual__srt', 'ur__manual__srt'],
            'extension' => 'srt',
        ]);

        $response->assertOk()->assertHeader('content-type', 'application/zip');
        Http::assertSent(fn (ClientRequest $request): bool => $request->url() === 'http://engine.test/api/v1/subtitles/package'
            && $request->data()['format_ids'] === ['en__manual__srt', 'ur__manual__srt']);
    }

    public function test_transient_engine_analysis_failure_is_retried_once(): void
    {
        $this->configureEngine();
        Http::fake([
            'http://engine.test/api/v1/analyze' => Http::sequence()
                ->push(['status' => 'error', 'error' => ['code' => 'temporary_server_error']], 503)
                ->push($this->analysis()),
        ]);

        $result = app(DownloadEngineClient::class)->analyze('https://youtube.com/watch?v=authorized-test');

        $this->assertSame('Authorized test video', $result['title']);
        Http::assertSentCount(2);
    }

    public function test_combined_video_audio_streams_enable_mp3_extraction(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = $this->analysis();
        $analysis['video_options'][0]['audio_codec'] = 'mp4a.40.2';
        $analysis['video_options'][0]['has_audio'] = true;
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($analysis)]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=combined-audio']);

        $response->assertOk()->assertJsonPath('data.audio_available', true);
        $this->assertNotEmpty($response->json('data.audio_options'));
        $this->assertSame([64, 96, 128, 192, 256, 320], array_column($response->json('data.audio_options'), 'bitrate'));
    }

    public function test_mp3_options_use_output_bitrate_for_size_and_keep_source_metadata(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = $this->analysis();
        $analysis['duration'] = 347;
        $analysis['video_options'][0] = array_merge($analysis['video_options'][0], [
            'audio_codec' => 'mp4a.40.2',
            'has_audio' => true,
            'filesize' => 24000000,
        ]);
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($analysis)]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=audio-estimate']);
        $option = collect($response->json('data.audio_options'))->firstWhere('bitrate', 192);

        $this->assertSame('137', $option['source_format_id']);
        $this->assertSame((int) (347 * 192 * 1000 / 8), $option['estimated_filesize']);
        $this->assertSame(24000000, $option['estimated_source_filesize']);
    }

    public function test_combined_streams_with_engine_has_audio_metadata_enable_mp3_extraction(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = $this->analysis();
        $analysis['video_options'][0]['audio_codec'] = null;
        $analysis['video_options'][0]['has_audio'] = true;
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($analysis)]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=combined-audio-flag']);

        $response->assertOk()->assertJsonPath('data.audio_available', true);
        $this->assertNotEmpty($response->json('data.audio_options'));
    }

    public function test_mp3_download_keeps_selected_bitrate_and_audio_settings_in_the_job(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Queue::fake();
        $analysis = $this->analysis();
        $analysis['video_options'][0]['audio_codec'] = 'mp4a.40.2';
        $analysis['video_options'][0]['has_audio'] = true;
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($analysis)]);

        $analysisResponse = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=audio-settings']);
        $selectedOption = collect($analysisResponse->json('data.audio_options'))->firstWhere('bitrate', 128);

        $response = $this->postJson(route('downloads.start'), [
            'url' => 'https://youtube.com/watch?v=audio-settings',
            'format' => 'mp3',
            'format_id' => $selectedOption['value'],
            'audio_sample_rate' => 48000,
            'audio_channels' => 2,
            'audio_normalize' => true,
        ]);

        $response->assertOk()->assertJsonPath('state', 'queued');
        $job = DownloadJob::query()->where('format', 'mp3')->latest('id')->firstOrFail();
        $this->assertSame(128, data_get($job->metadata, 'processing.audio_bitrate'));
        $this->assertSame(48000, data_get($job->metadata, 'processing.audio_sample_rate'));
        $this->assertSame(2, data_get($job->metadata, 'processing.audio_channels'));
        $this->assertTrue((bool) data_get($job->metadata, 'processing.audio_normalize'));
    }

    public function test_separate_audio_streams_enable_mp3_extraction(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        $analysis = $this->analysis();
        $analysis['audio_options'] = [[
            'value' => '140',
            'label' => '128 kbps',
            'bitrate' => 128,
            'audio_codec' => 'mp4a.40.2',
            'has_audio' => true,
        ]];
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($analysis)]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=separate-audio']);

        $response->assertOk()->assertJsonPath('data.audio_available', true);
        $this->assertNotEmpty($response->json('data.audio_options'));
    }

    public function test_public_analysis_canonicalizes_youtube_variants_before_forwarding(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($this->analysis())]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtu.be/authorized-test?si=tracking&utm_source=test']);

        $response->assertOk();
        Http::assertSent(fn (ClientRequest $request): bool => $request->data()['url'] === 'https://www.youtube.com/watch?v=authorized-test');
    }

    public function test_engine_format_errors_are_returned_as_safe_actionable_messages(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response(['status' => 'error', 'error' => ['code' => 'format_unavailable']], 422)]);

        $response = $this->postJson(route('downloads.analyze'), ['url' => 'https://youtube.com/watch?v=authorized-test']);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'No compatible download formats were found for this video.');
    }

    public function test_engine_download_creates_a_laravel_history_record_and_signed_delivery_urls(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Queue::fake();
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($this->analysis())]);

        $response = $this->postJson(route('downloads.start'), [
            'url' => 'https://youtube.com/watch?v=authorized-test',
            'format' => 'mp4',
            'format_id' => '137',
        ]);

        $response->assertOk()->assertJsonPath('status', 'success')->assertJsonPath('state', 'queued');
        $this->assertDatabaseHas('download_jobs', ['format_id' => '137', 'status' => 'queued']);
        $this->assertStringContainsString('signature=', (string) $response->json('download_url'));
        Queue::assertPushed(ProcessDownloadJob::class);
    }

    public function test_completed_authorized_download_is_reused_without_dispatching_a_second_job(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Queue::fake();
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($this->analysis())]);
        $fingerprint = app(DownloadReuseService::class)->fingerprint('https://youtube.com/watch?v=authorized-test', 'mp4', '137', ['label' => '1080p']);
        $existing = DownloadJob::create([
            'url' => 'https://youtube.com/watch?v=authorized-test',
            'source_platform' => 'YouTube',
            'format' => 'mp4',
            'format_id' => '137',
            'status' => 'completed',
            'reuse_fingerprint' => $fingerprint,
            'file_expires_at' => now()->addHour(),
            'metadata' => ['engine_result' => ['validated' => true], 'media_validated' => true],
        ]);

        $response = $this->postJson(route('downloads.start'), ['url' => 'https://youtube.com/watch?v=authorized-test', 'format' => 'mp4', 'format_id' => '137']);

        $response->assertOk()->assertJsonPath('reused', true)->assertJsonPath('job_id', $existing->id);
        Queue::assertNotPushed(ProcessDownloadJob::class);
    }

    public function test_signed_preview_supports_private_range_delivery(): void
    {
        Storage::fake('local');
        $customer = User::factory()->create();
        $download = DownloadJob::create([
            'user_id' => $customer->id,
            'url' => 'https://youtube.com/watch?v=preview-test',
            'format' => 'mp4',
            'format_id' => '137',
            'status' => 'completed',
            'file_path' => 'downloads/preview.mp4',
            'file_expires_at' => now()->addHour(),
        ]);
        $fixture = $this->createFixture();
        Storage::disk('local')->put($download->file_path, file_get_contents($fixture));
        @unlink($fixture);

        $response = $this->actingAs($customer, 'web')->withHeaders(['Range' => 'bytes=0-6'])->get(URL::temporarySignedRoute('downloads.preview', now()->addMinute(), ['download' => $download], absolute: false));

        $response->assertStatus(206)->assertHeader('Accept-Ranges', 'bytes');
        $this->assertStringStartsWith('bytes 0-6/', (string) $response->headers->get('Content-Range'));
        $this->assertSame(7, strlen($response->streamedContent()));
    }

    public function test_signed_file_delivery_uses_the_validated_mp4_mime_type(): void
    {
        Storage::fake('local');
        $customer = User::factory()->create();
        $download = DownloadJob::create([
            'user_id' => $customer->id,
            'url' => 'https://youtube.com/watch?v=file-test',
            'format' => 'mp4',
            'format_id' => '137',
            'status' => 'completed',
            'file_path' => 'downloads/file.mp4',
            'file_expires_at' => now()->addHour(),
        ]);
        $fixture = $this->createFixture();
        Storage::disk('local')->put($download->file_path, file_get_contents($fixture));
        @unlink($fixture);

        $response = $this->actingAs($customer, 'web')->get(URL::temporarySignedRoute('downloads.file', now()->addMinute(), ['download' => $download], absolute: false));

        $response->assertOk()->assertHeader('Content-Type', 'video/mp4');
    }

    public function test_database_queue_job_persists_streamed_engine_progress_and_completion(): void
    {
        $this->configureEngine();
        Http::fake([
            'http://engine.test/api/v1/downloads' => Http::response("{\"status\":\"downloading\",\"progress\":42}\n{\"status\":\"processing\",\"progress\":99}\n{\"status\":\"completed\",\"progress\":100,\"filesize\":1234,\"validated\":true}\n"),
        ]);
        $job = DownloadJob::create([
            'url' => 'https://youtube.com/watch?v=authorized-test',
            'source_platform' => 'YouTube',
            'title' => 'Authorized test video',
            'format' => 'mp4',
            'format_id' => '137',
            'status' => 'queued',
            'queued_at' => now(),
            'retry_limit' => 2,
        ]);

        (new ProcessDownloadJob($job))->handle(app(DownloadProviderManager::class), app(DownloadEntitlementService::class), app(MediaValidationService::class));

        $job->refresh();
        $this->assertSame('completed', $job->status);
        $this->assertSame('100.00', (string) $job->progress);
        $this->assertSame(1234, $job->file_size);
        $this->assertNotNull($job->file_expires_at);
    }

    public function test_mp4_download_does_not_send_video_bitrate_as_audio_bitrate(): void
    {
        $this->configureEngine();
        Http::fake([
            'http://engine.test/api/v1/downloads' => Http::response("{\"status\":\"completed\",\"progress\":100,\"filesize\":1234,\"validated\":true}\n"),
        ]);
        $job = DownloadJob::create([
            'url' => 'https://youtube.com/watch?v=authorized-test',
            'source_platform' => 'YouTube',
            'format' => 'mp4',
            'format_id' => '160',
            'status' => 'queued',
            'queued_at' => now(),
            'metadata' => ['processing' => ['audio_bitrate' => 16, 'source_height' => 256, 'source_width' => 144]],
        ]);

        (new ProcessDownloadJob($job))->handle(app(DownloadProviderManager::class), app(DownloadEntitlementService::class), app(MediaValidationService::class));

        Http::assertSent(fn (ClientRequest $request): bool => ! array_key_exists('audio_bitrate', $request->data()));
        $this->assertDatabaseHas('download_jobs', ['id' => $job->id, 'status' => 'completed']);
    }

    public function test_media_validation_rejects_a_video_renamed_as_mp3_and_accepts_real_mp3_audio(): void
    {
        $audio = $this->createAudioFixture();
        $validator = app(MediaValidationService::class);

        $this->assertSame('mp3', $validator->validate($audio, 'mp3')['format']);

        $renamedVideo = sys_get_temp_dir().'/viddownloader-invalid-'.uniqid().'.mp3';
        $video = $this->createFixture();
        copy($video, $renamedVideo);
        $this->assertFalse($validator->isValid($renamedVideo, 'mp3'));

        @unlink($audio);
        @unlink($video);
        @unlink($renamedVideo);
    }

    public function test_media_validation_checks_requested_mp3_bitrate_with_ffprobe(): void
    {
        $path = sys_get_temp_dir().'/viddownloader-cbr-audio-'.uniqid().'.mp3';
        $process = new Process([
            '/opt/homebrew/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=44100', '-t', '2',
            '-codec:a', 'libmp3lame', '-b:a', '192k', $path,
        ]);
        $process->setTimeout(30);
        $process->mustRun();

        $validated = app(MediaValidationService::class)->validate($path, 'mp3', null, 192);

        $this->assertSame('mp3', $validated['format']);
        $this->assertGreaterThan(0, (int) data_get($validated, 'streams.0.bit_rate'));
        @unlink($path);
    }

    public function test_invalid_cached_media_is_invalidated_before_a_new_job_is_created(): void
    {
        $this->configureEngine();
        $this->bypassUrlSafety();
        Queue::fake();
        Storage::fake('local');
        Http::fake(['http://engine.test/api/v1/analyze' => Http::response($this->analysis())]);
        $fingerprint = app(DownloadReuseService::class)->fingerprint('https://youtube.com/watch?v=authorized-test', 'mp4', '137', ['label' => '1080p']);
        $existing = DownloadJob::create([
            'url' => 'https://youtube.com/watch?v=authorized-test',
            'source_platform' => 'YouTube',
            'format' => 'mp4',
            'format_id' => '137',
            'status' => 'completed',
            'reuse_fingerprint' => $fingerprint,
            'file_path' => 'downloads/corrupt.mp4',
            'file_expires_at' => now()->addHour(),
        ]);
        Storage::disk('local')->put($existing->file_path, 'not-a-media-file');

        $response = $this->postJson(route('downloads.start'), ['url' => 'https://youtube.com/watch?v=authorized-test', 'format' => 'mp4', 'format_id' => '137']);

        $response->assertOk()->assertJsonPath('reused', false);
        $this->assertSame('expired', $existing->fresh()->status);
        Queue::assertPushed(ProcessDownloadJob::class);
    }

    private function configureEngine(): void
    {
        SiteSetting::updateOrCreate(['key' => 'download_engine_enabled'], ['value' => '1']);
        SiteSetting::updateOrCreate(['key' => 'download_engine_url'], ['value' => 'http://engine.test']);
        SiteSetting::updateOrCreate(['key' => 'download_engine_api_secret'], ['value' => Crypt::encryptString(str_repeat('s', 32)), 'type' => 'encrypted']);
    }

    private function bypassUrlSafety(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
    }

    /** @return array<string, mixed> */
    private function analysis(): array
    {
        return [
            'id' => 'authorized-test',
            'title' => 'Authorized test video',
            'thumbnail' => null,
            'webpage_url' => 'https://youtube.com/watch?v=authorized-test',
            'platform' => 'YouTube',
            'video_options' => [['value' => '137', 'label' => '1080p', 'badge' => 'FHD', 'size' => '10 MB']],
            'audio_options' => [],
        ];
    }

    private function createFixture(): string
    {
        $path = sys_get_temp_dir().'/viddownloader-test-'.uniqid().'.mp4';
        $process = new Process([
            '/opt/homebrew/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'color=c=blue:s=320x180:r=25',
            '-f', 'lavfi', '-i', 'anullsrc=channel_layout=stereo:sample_rate=44100', '-t', '1',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', $path,
        ]);
        $process->setTimeout(30);
        $process->mustRun();

        return $path;
    }

    private function createAudioFixture(): string
    {
        $path = sys_get_temp_dir().'/viddownloader-audio-'.uniqid().'.mp3';
        $process = new Process([
            '/opt/homebrew/bin/ffmpeg', '-y', '-f', 'lavfi', '-i', 'sine=frequency=440:sample_rate=44100', '-t', '1',
            '-codec:a', 'libmp3lame', '-q:a', '4', $path,
        ]);
        $process->setTimeout(30);
        $process->mustRun();

        return $path;
    }
}
