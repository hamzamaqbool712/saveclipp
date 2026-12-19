<?php

namespace Tests\Unit;

use App\Services\VideoUrlNormalizer;
use PHPUnit\Framework\TestCase;

class VideoUrlNormalizerTest extends TestCase
{
    public function test_youtube_watch_urls_keep_the_video_id_and_remove_tracking_parameters(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $this->assertSame(
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            $normalizer->normalize('https://www.youtube.com/watch?v=dQw4w9WgXcQ&si=tracking&utm_source=test'),
        );
    }

    public function test_youtube_shorts_and_short_links_are_canonicalized(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $this->assertSame(
            'https://www.youtube.com/watch?v=8wFgEChqBRI',
            $normalizer->normalize('https://youtube.com/shorts/8wFgEChqBRI?si=tracking'),
        );
        $this->assertSame(
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            $normalizer->normalize('https://youtu.be/dQw4w9WgXcQ?t=20'),
        );
    }

    public function test_youtube_short_domain_matches_the_configured_youtube_site(): void
    {
        $this->assertTrue(VideoUrlNormalizer::matchesDomain('youtu.be', 'youtube.com'));
        $this->assertTrue(VideoUrlNormalizer::matchesDomain('m.youtube.com', 'youtube.com'));
        $this->assertFalse(VideoUrlNormalizer::matchesDomain('youtube.example.com', 'youtube.com'));
    }

    public function test_youtube_playlist_urls_preserve_the_playlist_id_even_when_a_video_id_is_present(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $url = $normalizer->normalize('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PL123456789&index=2&start_radio=1&si=tracking');

        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=PL123456789', $url);
        $this->assertTrue($normalizer->isPlaylistUrl($url));
        $this->assertSame('PL123456789', $normalizer->playlistId($url));
        $this->assertStringStartsWith('playlist:', $normalizer->sourceIdentity($url));
    }

    public function test_youtube_dynamic_mix_urls_are_detected_and_normalized_without_losing_the_mix_id(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $url = $normalizer->normalize('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=RDMM123456&si=tracking');

        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ&list=RDMM123456', $url);
        $this->assertTrue($normalizer->isPlaylistUrl($url));
        $this->assertTrue($normalizer->isDynamicMixUrl($url));
        $this->assertSame('RDMM123456', $normalizer->playlistId($url));
    }

    public function test_equivalent_youtube_urls_share_one_source_identity(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $this->assertSame(
            $normalizer->sourceIdentity('https://www.youtube.com/watch?v=dQw4w9WgXcQ'),
            $normalizer->sourceIdentity('https://youtu.be/dQw4w9WgXcQ?si=tracking'),
        );
    }

    public function test_homepages_and_search_pages_are_not_treated_as_media_urls(): void
    {
        $normalizer = new VideoUrlNormalizer;

        $this->assertFalse($normalizer->isLikelyMediaUrl('https://www.youtube.com/'));
        $this->assertFalse($normalizer->isLikelyMediaUrl('https://www.youtube.com/results?search_query=video'));
        $this->assertTrue($normalizer->isLikelyMediaUrl('https://www.youtube.com/watch?v=dQw4w9WgXcQ'));
    }
}
