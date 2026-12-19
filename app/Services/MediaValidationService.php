<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class MediaValidationService
{
    /**
     * @return array{format: string, duration: float|null, size: int, streams: list<array<string, mixed>>}
     */
    public function validate(string $path, string $expectedFormat, ?int $expectedSize = null, ?int $expectedAudioBitrate = null): array
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('The media file is missing or unreadable.');
        }

        $size = filesize($path);
        if ($size === false || $size < 1) {
            throw new RuntimeException('The media file is empty.');
        }
        if ($expectedSize !== null && $expectedSize > 0 && $size !== $expectedSize) {
            throw new RuntimeException('The media file is incomplete.');
        }

        if (in_array($expectedFormat, ['srt', 'vtt', 'txt'], true)) {
            $content = file_get_contents($path);
            if ($content === false || trim($content) === '') {
                throw new RuntimeException('The subtitle file is empty.');
            }

            return ['format' => $expectedFormat, 'duration' => null, 'size' => (int) $size, 'streams' => []];
        }

        $configuredBinary = (string) config('viddownloader.media.ffprobe_binary', 'ffprobe');
        $binary = str_contains($configuredBinary, DIRECTORY_SEPARATOR)
            ? (is_executable($configuredBinary) ? $configuredBinary : null)
            : (new ExecutableFinder)->find($configuredBinary ?: 'ffprobe');
        if ($binary === null) {
            throw new RuntimeException('FFprobe is not installed or is not executable.');
        }
        $process = new Process([
            $binary,
            '-v', 'error',
            '-show_entries', 'format=format_name,duration,bit_rate:stream=index,codec_type,codec_name,width,height,bit_rate',
            '-of', 'json',
            $path,
        ]);
        $process->setTimeout((int) config('viddownloader.media.ffprobe_timeout', 30));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException('FFprobe rejected the media file.');
        }

        try {
            /** @var array{format?: array{format_name?: string, duration?: string|float|int}, streams?: list<array<string, mixed>>} $probe */
            $probe = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('FFprobe returned invalid media metadata.', previous: $exception);
        }

        $format = strtolower((string) data_get($probe, 'format.format_name', ''));
        $streams = is_array($probe['streams'] ?? null) ? array_values(array_filter($probe['streams'], 'is_array')) : [];
        $hasAudio = collect($streams)->contains(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'audio');
        $hasVideo = collect($streams)->contains(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'video');

        if ($expectedFormat === 'mp3' && (! str_contains($format, 'mp3') || ! collect($streams)->contains(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'audio' && ($stream['codec_name'] ?? null) === 'mp3'))) {
            throw new RuntimeException('The requested MP3 output is not a valid MP3 file.');
        }
        if ($expectedFormat === 'mp3' && $expectedAudioBitrate !== null && $expectedAudioBitrate > 0) {
            $audio = collect($streams)->first(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'audio');
            $actualBitrate = (int) ($audio['bit_rate'] ?? data_get($probe, 'format.bit_rate', 0));
            if ($actualBitrate < 1 || abs($actualBitrate - ($expectedAudioBitrate * 1000)) > ($expectedAudioBitrate * 1000 * 0.25)) {
                throw new RuntimeException('The completed MP3 bitrate does not match the requested output bitrate.');
            }
        }
        if ($expectedFormat === 'mp4' && (! str_contains($format, 'mp4') || ! $hasVideo || ! $hasAudio)) {
            throw new RuntimeException('The requested MP4 output does not contain playable audio and video.');
        }
        if ($expectedFormat === 'webm' && (! str_contains($format, 'webm') || ! $hasVideo)) {
            throw new RuntimeException('The requested WebM output is not a valid video file.');
        }

        return [
            'format' => $format,
            'duration' => is_numeric(data_get($probe, 'format.duration')) ? (float) data_get($probe, 'format.duration') : null,
            'size' => (int) $size,
            'streams' => $streams,
        ];
    }

    /** @param array<string, mixed> $media @param array<string, mixed> $processing */
    public function assertResolution(array $media, array $processing): void
    {
        if (($processing['mode'] ?? 'native') === 'native' || ($processing['mode'] ?? 'native') === 'native_only') {
            $expectedWidth = (int) ($processing['source_width'] ?? 0);
            $expectedHeight = (int) ($processing['source_height'] ?? 0);
        } else {
            $expectedWidth = (int) ($processing['target_width'] ?? 0);
            $expectedHeight = (int) ($processing['target_height'] ?? 0);
        }
        if ($expectedHeight < 1) {
            return;
        }

        $video = collect($media['streams'] ?? [])->first(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'video');
        $actualWidth = (int) ($video['width'] ?? 0);
        $actualHeight = (int) ($video['height'] ?? 0);
        if ($actualHeight !== $expectedHeight || ($expectedWidth > 0 && $actualWidth !== $expectedWidth)) {
            throw new RuntimeException('The completed media dimensions do not match the requested resolution.');
        }
    }

    public function isValid(string $path, string $expectedFormat, ?int $expectedSize = null): bool
    {
        try {
            $this->validate($path, $expectedFormat, $expectedSize);

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
