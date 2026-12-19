<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class AdvancedMediaProbeService
{
    /** @return array<string, mixed> */
    public function probe(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException('The media file is not available.');
        }

        $cacheKey = 'advanced-media:probe:'.hash('sha256', $path.'|'.(string) filemtime($path).'|'.(string) filesize($path));
        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $binary = $this->resolveExecutable((string) config('advanced_media.ffprobe_binary', 'ffprobe'));
        if ($binary === null) {
            throw new RuntimeException('FFprobe is not installed or is not executable.');
        }
        $process = new Process([$binary, '-v', 'error', '-print_format', 'json', '-show_format', '-show_streams', $path]);
        $process->setTimeout((int) config('advanced_media.ffprobe_timeout', 60));
        $process->run();
        if (! $process->isSuccessful()) {
            $details = trim(preg_replace('/\s+/', ' ', $process->getErrorOutput()) ?: '');
            Log::error('FFprobe failed to inspect advanced media input.', [
                'path' => $path,
                'size' => is_file($path) ? filesize($path) : null,
                'exit_code' => $process->getExitCode(),
                'stderr' => $details,
            ]);
            throw new RuntimeException('FFprobe could not read this media file.'.($details !== '' ? ' '.mb_substr($details, 0, 220) : ''));
        }

        try {
            $payload = json_decode($process->getOutput(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            throw new RuntimeException('FFprobe returned invalid metadata.', previous: $exception);
        }

        $streams = is_array($payload['streams'] ?? null) ? $payload['streams'] : [];
        $video = collect($streams)->first(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'video');
        $audio = collect($streams)->first(fn (array $stream): bool => ($stream['codec_type'] ?? null) === 'audio');
        $format = is_array($payload['format'] ?? null) ? $payload['format'] : [];

        $result = [
            'size' => is_numeric($format['size'] ?? null) ? (int) $format['size'] : filesize($path),
            'duration' => is_numeric($format['duration'] ?? null) ? (float) $format['duration'] : null,
            'container' => $format['format_name'] ?? null,
            'bitrate' => is_numeric($format['bit_rate'] ?? null) ? (int) $format['bit_rate'] : null,
            'video' => $video ? [
                'width' => (int) ($video['width'] ?? 0),
                'height' => (int) ($video['height'] ?? 0),
                'codec' => $video['codec_name'] ?? null,
                'profile' => $video['profile'] ?? null,
                'pixel_format' => $video['pix_fmt'] ?? null,
                'fps' => $this->ratio($video['r_frame_rate'] ?? null),
                'frame_rate' => $video['r_frame_rate'] ?? null,
            ] : null,
            'audio' => $audio ? [
                'codec' => $audio['codec_name'] ?? null,
                'channels' => (int) ($audio['channels'] ?? 0),
                'sample_rate' => is_numeric($audio['sample_rate'] ?? null) ? (int) $audio['sample_rate'] : null,
                'bitrate' => is_numeric($audio['bit_rate'] ?? null) ? (int) $audio['bit_rate'] : null,
            ] : null,
            'streams' => collect($streams)->map(fn (array $stream): array => ['type' => $stream['codec_type'] ?? null, 'codec' => $stream['codec_name'] ?? null, 'width' => $stream['width'] ?? null, 'height' => $stream['height'] ?? null, 'channels' => $stream['channels'] ?? null])->values()->all(),
        ];
        Cache::put($cacheKey, $result, now()->addHours(24));

        return $result;
    }

    private function ratio(mixed $value): ?float
    {
        if (! is_string($value) || ! str_contains($value, '/')) {
            return is_numeric($value) ? (float) $value : null;
        }
        [$numerator, $denominator] = array_map('floatval', explode('/', $value, 2));

        return $denominator > 0 ? round($numerator / $denominator, 3) : null;
    }

    private function resolveExecutable(string $configured): ?string
    {
        if (str_contains($configured, DIRECTORY_SEPARATOR)) {
            return is_executable($configured) ? $configured : null;
        }

        return (new ExecutableFinder)->find($configured ?: 'ffprobe');
    }
}
