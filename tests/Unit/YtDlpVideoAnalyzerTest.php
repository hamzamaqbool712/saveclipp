<?php

namespace Tests\Unit;

use App\Services\YtDlpVideoAnalyzer;
use ReflectionMethod;
use Tests\TestCase;

class YtDlpVideoAnalyzerTest extends TestCase
{
    public function test_combined_stream_with_audio_extension_but_no_bitrate_exposes_an_audio_source(): void
    {
        $analyzer = $this->app->make(YtDlpVideoAnalyzer::class);
        $method = new ReflectionMethod($analyzer, 'mapMetadata');

        $metadata = $method->invoke($analyzer, [
            'id' => 'combined-without-abr',
            'title' => 'Authorized audio test',
            'duration' => 120,
            'formats' => [[
                'format_id' => '18',
                'ext' => 'mp4',
                'width' => 640,
                'height' => 360,
                'vcodec' => 'avc1',
                'audio_ext' => 'm4a',
            ]],
        ], 'https://www.youtube.com/watch?v=combined-without-abr');

        $this->assertTrue($metadata['audio_available']);
        $this->assertCount(1, $metadata['audio_options']);
        $this->assertSame('18', $metadata['audio_options'][0]['value']);
        $this->assertNull($metadata['audio_options'][0]['bitrate']);
        $this->assertSame('extract_audio', $metadata['audio_options'][0]['processing_mode']);
    }
}
