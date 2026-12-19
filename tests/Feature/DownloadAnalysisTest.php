<?php

namespace Tests\Feature;

use App\Contracts\VideoAnalyzer;
use App\Exceptions\VideoAnalysisException;
use App\Services\UrlSafetyService;
use Tests\TestCase;

class DownloadAnalysisTest extends TestCase
{
    public function test_supported_url_returns_structured_analyzer_metadata(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return [
                    'title' => 'Authorized test metadata',
                    'platform' => 'YouTube',
                    'video_options' => [['value' => 'test-720', 'label' => '720p', 'badge' => 'HD', 'size' => '10 MB']],
                    'audio_options' => [],
                ];
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => 'https://youtube.com/watch?v=test123']);

        $response->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('data.title', 'Authorized test metadata')
            ->assertJsonPath('data.video_options.0.label', '720p');
    }

    public function test_unsupported_source_is_rejected_before_analysis(): void
    {
        $response = $this->postJson('/downloads/analyze', ['url' => 'https://example.com/video']);

        $response->assertStatus(422)
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'That source is not enabled yet. Choose a supported platform or check the URL and try again.');
    }

    public function test_platform_homepage_is_rejected_as_an_invalid_media_link(): void
    {
        $response = $this->postJson('/downloads/analyze', ['url' => 'https://www.youtube.com/']);

        $response->assertStatus(422)
            ->assertJsonPath('error.code', 'invalid_media_url')
            ->assertJsonPath('error.title', 'Invalid Media Link');
    }

    public function test_empty_provider_analysis_cannot_be_rendered_as_video_found(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return ['id' => '', 'video_options' => [], 'audio_options' => []];
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => 'https://youtube.com/watch?v=empty-result']);

        $response->assertStatus(422)->assertJsonPath('error.code', 'invalid_media_url');
    }

    public function test_download_start_rejects_a_format_not_returned_by_analysis(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return ['video_options' => [['value' => 'real-format']], 'audio_options' => []];
            }
        });

        $response = $this->postJson('/downloads/start', [
            'url' => 'https://youtube.com/watch?v=test123',
            'format' => 'mp4',
            'format_id' => 'tampered-format',
        ]);

        $response->assertOk()
            ->assertJsonPath('status', 'error')
            ->assertJsonPath('message', 'That format is no longer available. Analyze the video again.');
    }

    public function test_analysis_normalizes_pasted_whitespace_and_hides_provider_errors(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                throw new VideoAnalysisException('Video analysis is not configured. Set a private executable path.');
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => " https://youtube.com/watch?v=test123 \n"]);

        $response->assertStatus(422)
            ->assertJsonPath('message', 'The video service is temporarily unavailable. Please try again shortly.');
    }

    public function test_successful_analysis_is_cached_but_restrictions_are_checked_per_request(): void
    {
        config(['cache.default' => 'array']);
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $analyzer = new class implements VideoAnalyzer
        {
            public int $calls = 0;

            public function analyze(string $url): array
            {
                $this->calls++;

                return [
                    'title' => 'Cached authorized metadata',
                    'platform' => 'YouTube',
                    'video_options' => [['value' => 'test-720', 'label' => '720p', 'badge' => 'HD', 'size' => '10 MB']],
                    'audio_options' => [],
                ];
            }
        };
        $this->app->instance(VideoAnalyzer::class, $analyzer);

        $this->postJson('/downloads/analyze', ['url' => 'https://youtube.com/watch?v=cached'])->assertOk();
        $this->postJson('/downloads/analyze', ['url' => 'https://youtube.com/watch?v=cached'])->assertOk();

        $this->assertSame(1, $analyzer->calls);
    }

    public function test_playlist_analysis_keeps_the_playlist_and_returns_partial_item_availability(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return [
                    'id' => 'playlist-video-1',
                    'title' => 'Authorized playlist item',
                    'platform' => 'YouTube',
                    'is_playlist' => true,
                    'playlist_id' => 'PL-authorized',
                    'playlist_title' => 'Authorized playlist',
                    'playlist_count' => 2,
                    'playlist_available_count' => 1,
                    'playlist_items' => [
                        ['index' => 1, 'id' => 'playlist-video-1', 'url' => 'https://www.youtube.com/watch?v=playlist-video-1', 'title' => 'Authorized playlist item', 'availability_status' => 'available', 'video_options' => [['value' => '137', 'label' => '1080p']], 'audio_options' => []],
                        ['index' => 2, 'id' => 'playlist-video-2', 'url' => 'https://www.youtube.com/watch?v=playlist-video-2', 'title' => 'Private playlist item', 'availability_status' => 'unavailable', 'error_code' => 'private_video', 'error_message' => 'Private or unavailable to this downloader.', 'video_options' => [], 'audio_options' => []],
                    ],
                    'video_options' => [['value' => '137', 'label' => '1080p']],
                    'audio_options' => [],
                ];
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => 'https://www.youtube.com/playlist?list=PL-authorized&si=tracking']);

        $response->assertOk()
            ->assertJsonPath('data.is_playlist', true)
            ->assertJsonPath('data.playlist_id', 'PL-authorized')
            ->assertJsonPath('data.playlist_available_count', 1)
            ->assertJsonPath('data.playlist_items.0.availability_status', 'available')
            ->assertJsonPath('data.playlist_items.1.error_code', 'private_video');
    }

    public function test_playlist_with_retrieved_but_unavailable_items_keeps_the_playlist_card(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return [
                    'id' => 'restricted-playlist',
                    'title' => 'Restricted playlist',
                    'platform' => 'YouTube',
                    'is_playlist' => true,
                    'playlist_id' => 'PL-restricted',
                    'playlist_title' => 'Restricted playlist',
                    'playlist_count' => 1,
                    'playlist_items' => [[
                        'index' => 1,
                        'id' => 'private-video',
                        'url' => 'https://www.youtube.com/watch?v=private-video',
                        'title' => 'Private video',
                        'availability_status' => 'unavailable',
                        'error_code' => 'private_video',
                        'error_message' => 'Private or unavailable to this downloader.',
                        'video_options' => [],
                        'audio_options' => [],
                    ]],
                    'video_options' => [],
                    'audio_options' => [],
                ];
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => 'https://www.youtube.com/playlist?list=PL-restricted']);

        $response->assertOk()
            ->assertJsonPath('data.is_playlist', true)
            ->assertJsonPath('data.playlist_items.0.error_code', 'private_video')
            ->assertJsonPath('data.playlist_available_count', 0);
    }

    public function test_dynamic_youtube_mix_is_returned_as_a_bounded_playlist_snapshot(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $this->app->instance(VideoAnalyzer::class, new class implements VideoAnalyzer
        {
            public function analyze(string $url): array
            {
                return [
                    'id' => 'mix-video',
                    'title' => 'Current mix',
                    'platform' => 'YouTube',
                    'is_playlist' => true,
                    'playlist_id' => 'RDGcqpoFCc4NQ',
                    'playlist_title' => 'Current mix',
                    'playlist_count' => 1,
                    'playlist_available_count' => 1,
                    'playlist_items' => [[
                        'index' => 1,
                        'id' => 'mix-video',
                        'url' => 'https://www.youtube.com/watch?v=mix-video',
                        'title' => 'Mix video',
                        'availability_status' => 'available',
                        'video_options' => [['value' => '18', 'label' => '360p']],
                        'audio_options' => [],
                    ]],
                    'video_options' => [['value' => '18', 'label' => '360p']],
                    'audio_options' => [],
                ];
            }
        });

        $response = $this->postJson('/downloads/analyze', ['url' => 'https://www.youtube.com/playlist?list=RDGcqpoFCc4NQ&playnext=1&si=tracking']);

        $response->assertOk()
            ->assertJsonPath('data.is_playlist', true)
            ->assertJsonPath('data.playlist_id', 'RDGcqpoFCc4NQ')
            ->assertJsonPath('data.playlist_items.0.availability_status', 'available');
    }

    public function test_playlist_items_endpoint_requests_the_next_page_without_reanalyzing_the_first_page(): void
    {
        $this->app->instance(UrlSafetyService::class, new class extends UrlSafetyService
        {
            public function validate(string $url): array
            {
                return ['scheme' => 'https', 'host' => 'youtube.com'];
            }
        });
        $analyzer = new class implements VideoAnalyzer
        {
            public int $offset = -1;

            public function analyze(string $url): array
            {
                return $this->analyzePlaylistPage($url, 0, 20);
            }

            public function analyzePlaylistPage(string $url, int $offset, int $limit): array
            {
                $this->offset = $offset;

                return [
                    'id' => 'playlist-video-21',
                    'title' => 'Playlist page',
                    'platform' => 'YouTube',
                    'is_playlist' => true,
                    'playlist_id' => 'PL-authorized',
                    'playlist_title' => 'Authorized playlist',
                    'playlist_count' => 30,
                    'playlist_total_count' => 30,
                    'playlist_offset' => $offset,
                    'playlist_has_more' => false,
                    'playlist_items' => [[
                        'index' => $offset + 1,
                        'id' => 'playlist-video-21',
                        'url' => 'https://www.youtube.com/watch?v=playlist-video-21',
                        'title' => 'Playlist page',
                        'availability_status' => 'available',
                        'video_options' => [['value' => '137', 'label' => '1080p']],
                        'audio_options' => [],
                    ]],
                    'video_options' => [['value' => '137', 'label' => '1080p']],
                    'audio_options' => [],
                ];
            }
        };
        $this->app->instance(VideoAnalyzer::class, $analyzer);

        $response = $this->postJson('/downloads/playlist-items', [
            'url' => 'https://www.youtube.com/playlist?list=PL-authorized',
            'playlist_offset' => 20,
            'playlist_limit' => 20,
        ]);

        $response->assertOk()
            ->assertJsonPath('data.playlist_offset', 20)
            ->assertJsonPath('data.playlist_items.0.index', 21);
        $this->assertSame(20, $analyzer->offset);
    }
}
