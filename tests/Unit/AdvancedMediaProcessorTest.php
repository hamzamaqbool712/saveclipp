<?php

namespace Tests\Unit;

use App\Models\AdvancedMediaJob;
use App\Models\AdvancedMediaTool;
use App\Services\AdvancedMediaProcessor;
use Database\Seeders\AdvancedMediaToolsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class AdvancedMediaProcessorTest extends TestCase
{
    use RefreshDatabase;

    public function test_ffmpeg_output_is_probed_after_real_processing(): void
    {
        $ffmpeg = new Process([config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-version']);
        $ffmpeg->run();
        if (! $ffmpeg->isSuccessful()) {
            $this->markTestSkipped('FFmpeg is not installed.');
        }
        $this->seed(AdvancedMediaToolsSeeder::class);
        $tool = AdvancedMediaTool::query()->where('slug', 'video-resizer')->firstOrFail();
        $inputPath = 'advanced-media/inputs/processor-fixture.mp4';
        $absoluteInput = Storage::disk('local')->path($inputPath);
        if (! is_dir(dirname($absoluteInput))) {
            mkdir(dirname($absoluteInput), 0750, true);
        }
        $fixture = new Process([config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-y', '-f', 'lavfi', '-i', 'color=c=black:s=320x180:d=1', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', $absoluteInput]);
        $fixture->run();
        $this->assertTrue($fixture->isSuccessful());
        $job = AdvancedMediaJob::create(['uuid' => (string) fake()->uuid(), 'advanced_media_tool_id' => $tool->id, 'status' => 'processing', 'input_path' => $inputPath, 'input_format' => 'mp4', 'output_format' => 'mp4', 'settings' => ['width' => 160, 'height' => 90]]);
        $result = app(AdvancedMediaProcessor::class)->process($job->load('tool'), static function (): void {});

        $this->assertSame(160, $result['metadata']['video']['width']);
        $this->assertSame(90, $result['metadata']['video']['height']);
        Storage::disk('local')->delete($inputPath);
        Storage::disk('local')->delete($result['path']);
    }

    public function test_every_registered_media_operation_produces_a_verified_output(): void
    {
        $ffmpeg = new Process([config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-version']);
        $ffmpeg->run();
        if (! $ffmpeg->isSuccessful()) {
            $this->markTestSkipped('FFmpeg is not installed.');
        }

        $this->seed(AdvancedMediaToolsSeeder::class);
        $inputPath = 'advanced-media/inputs/all-tools-fixture.mp4';
        $absoluteInput = Storage::disk('local')->path($inputPath);
        Storage::disk('local')->makeDirectory('advanced-media/inputs');
        $fixture = new Process([config('advanced_media.ffmpeg_binary', 'ffmpeg'), '-y', '-f', 'lavfi', '-i', 'testsrc=size=320x180:rate=24', '-f', 'lavfi', '-i', 'sine=frequency=1000:sample_rate=44100', '-t', '2', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', $absoluteInput]);
        $fixture->run();
        $this->assertTrue($fixture->isSuccessful(), $fixture->getErrorOutput());

        $subtitlePath = 'advanced-media/inputs/all-tools-fixture.srt';
        Storage::disk('local')->put($subtitlePath, "1\n00:00:00,000 --> 00:00:01,000\nTest subtitle\n");
        $batchFiles = ['advanced-media/inputs/all-tools-one.txt', 'advanced-media/inputs/all-tools-two.txt'];
        foreach ($batchFiles as $path) {
            Storage::disk('local')->put($path, 'authorized test input');
        }
        $manifestPath = 'advanced-media/inputs/all-tools-manifest.json';
        Storage::disk('local')->put($manifestPath, json_encode(array_map(static fn (string $path): array => ['path' => $path, 'name' => basename($path)], $batchFiles), JSON_THROW_ON_ERROR));

        $cases = [
            'video-trimmer' => ['mp4', ['start' => 0, 'end' => 1]],
            'video-compressor' => ['mp4', []],
            'device-optimizer' => ['mp4', ['width' => 160, 'height' => 90]],
            'video-converter' => ['webm', []],
            'audio-converter' => ['mp3', ['bitrate' => '192k']],
            'audio-extractor' => ['mp3', ['bitrate' => '192k']],
            'video-resizer' => ['mp4', ['width' => 160, 'height' => 90]],
            'video-cropper' => ['mp4', ['x' => 0, 'y' => 0, 'width' => 160, 'height' => 90]],
            'video-rotator' => ['mp4', ['direction' => '90']],
            'video-speed' => ['mp4', ['speed' => 1]],
            'audio-volume' => ['mp4', ['volume' => 1]],
            'audio-normalizer' => ['mp4', []],
            'frame-rate-converter' => ['mp4', ['fps' => 30]],
            'video-enhancer' => ['mp4', []],
            'thumbnail-extractor' => ['jpg', ['timestamp' => 0]],
            'subtitle-embedder' => ['mp4', ['subtitle_path' => $subtitlePath]],
            'video-to-gif' => ['gif', ['start' => 0, 'duration' => 1, 'fps' => 8, 'width' => 160]],
            'remove-audio' => ['mp4', []],
        ];
        $outputs = [];

        try {
            foreach ($cases as $slug => [$format, $settings]) {
                $tool = AdvancedMediaTool::query()->where('slug', $slug)->firstOrFail();
                $job = AdvancedMediaJob::create(['uuid' => (string) Str::uuid(), 'advanced_media_tool_id' => $tool->id, 'status' => 'processing', 'input_path' => $inputPath, 'input_format' => 'mp4', 'output_format' => $format, 'settings' => $settings]);
                $result = app(AdvancedMediaProcessor::class)->process($job->load('tool'), static function (): void {});
                $this->assertNotSame('', $result['path'], $slug);
                $this->assertTrue(Storage::disk('local')->exists($result['path']), $slug);
                $this->assertNotEmpty($result['metadata'], $slug);
                $outputs[] = $result['path'];
            }

            $information = AdvancedMediaTool::query()->where('slug', 'video-information')->firstOrFail();
            $informationJob = AdvancedMediaJob::create(['uuid' => (string) Str::uuid(), 'advanced_media_tool_id' => $information->id, 'status' => 'processing', 'input_path' => $inputPath, 'input_format' => 'mp4', 'output_format' => 'mp4', 'settings' => []]);
            $informationResult = app(AdvancedMediaProcessor::class)->process($informationJob->load('tool'), static function (): void {});
            $this->assertSame('', $informationResult['path']);
            $this->assertSame(320, $informationResult['metadata']['video']['width']);

            $batch = AdvancedMediaTool::query()->where('slug', 'batch-manager')->firstOrFail();
            $batchJob = AdvancedMediaJob::create(['uuid' => (string) Str::uuid(), 'advanced_media_tool_id' => $batch->id, 'status' => 'processing', 'input_path' => $manifestPath, 'input_format' => 'batch', 'output_format' => 'zip', 'settings' => []]);
            $batchResult = app(AdvancedMediaProcessor::class)->process($batchJob->load('tool'), static function (): void {});
            $this->assertTrue(Storage::disk('local')->exists($batchResult['path']));
            $outputs[] = $batchResult['path'];
        } finally {
            Storage::disk('local')->delete(array_merge([$inputPath, $subtitlePath, $manifestPath], $batchFiles, $outputs));
        }
    }
}
