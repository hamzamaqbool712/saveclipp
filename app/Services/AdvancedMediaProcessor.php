<?php

namespace App\Services;

use App\Models\AdvancedMediaJob;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class AdvancedMediaProcessor
{
    public function __construct(private readonly AdvancedMediaProbeService $probe) {}

    /** @return array{path: string, metadata: array<string, mixed>} */
    public function process(AdvancedMediaJob $job, callable $progress): array
    {
        $input = Storage::disk('local')->path((string) $job->input_path);
        if ($job->tool->operation === 'batch') {
            return $this->processBatch($job, $input, $progress);
        }
        $inputMetadata = $job->input_metadata ?: $this->probe->probe($input);
        $durationLimit = (int) $job->tool->max_duration_seconds;
        if ($durationLimit > 0 && (float) ($inputMetadata['duration'] ?? 0) > $durationLimit) {
            throw new RuntimeException('This media exceeds the configured duration limit for this tool.');
        }
        $operation = (string) $job->tool->operation;
        if ($operation === 'information') {
            $progress(96, 'finalizing');

            return ['path' => '', 'metadata' => $inputMetadata];
        }

        $extension = $this->outputExtension($job);
        $directory = storage_path('app/private/advanced-media/outputs');
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('The output directory could not be created.');
        }
        $output = $directory.'/'.$job->uuid.'.'.$extension;
        $arguments = $this->arguments($job, $input, $output, $inputMetadata);
        $process = new Process($arguments);
        $process->setTimeout((int) config('advanced_media.ffmpeg_timeout', 3600));
        $duration = max(0.1, (float) ($inputMetadata['duration'] ?? 1));
        $ffmpegStarted = microtime(true);
        $progress(18, 'processing');
        $process->run(function (string $type, string $buffer) use ($progress, $duration): void {
            if (preg_match('/out_time_ms=(\d+)/', $buffer, $matches)) {
                $metrics = [];
                if (preg_match('/total_size=(\d+)/', $buffer, $sizeMatches)) {
                    $metrics['downloaded_bytes'] = (int) $sizeMatches[1];
                }
                if (preg_match('/speed=([0-9.]+)x/', $buffer, $speedMatches)) {
                    $metrics['processing_speed'] = (float) $speedMatches[1];
                }
                $progress(min(95, max(18, 18 + (((int) $matches[1] / 1000000) / $duration * 77))), 'processing', $metrics);
            }
        });
        if (! $process->isSuccessful() || ! is_file($output)) {
            $details = trim(preg_replace('/\s+/', ' ', $process->getErrorOutput()) ?: '');
            Log::error('FFmpeg failed to create advanced media output.', [
                'job_id' => $job->id,
                'tool' => $job->tool->slug,
                'input' => $input,
                'output' => $output,
                'exit_code' => $process->getExitCode(),
                'stderr' => $details,
            ]);
            throw new RuntimeException('FFmpeg could not create the requested output.'.($details !== '' ? ' '.$this->safeDetails($details) : ''));
        }

        $progress(95, 'processing', ['ffmpeg_ms' => (int) round((microtime(true) - $ffmpegStarted) * 1000)]);
        $progress(98, 'finalizing');
        $metadata = $this->probe->probe($output);
        if (! is_file($output) || (int) ($metadata['size'] ?? 0) < 1) {
            throw new RuntimeException('FFmpeg returned an empty or unreadable output file.');
        }

        return ['path' => 'advanced-media/outputs/'.basename($output), 'metadata' => $metadata];
    }

    /** @return array<int, string> */
    private function arguments(AdvancedMediaJob $job, string $input, string $output, array $metadata): array
    {
        $settings = is_array($job->settings) ? $job->settings : [];
        $operation = (string) $job->tool->operation;
        $ffmpeg = $this->resolveExecutable((string) config('advanced_media.ffmpeg_binary', 'ffmpeg'), 'ffmpeg');
        if ($ffmpeg === null) {
            throw new RuntimeException('FFmpeg is not installed or is not executable.');
        }
        $arguments = [$ffmpeg, '-y', '-hide_banner', '-progress', 'pipe:1', '-nostats', '-i', $input];
        $videoCodec = $this->videoCodecArguments($output);

        if ($operation === 'device'
            && ($settings['mode'] ?? null) === 'native'
            && strtolower((string) $job->input_format) === strtolower(pathinfo($output, PATHINFO_EXTENSION))) {
            return [...$arguments, '-map', '0', '-c', 'copy', ...$this->fastStart($output), $output];
        }

        if (in_array($operation, ['resize', 'device'], true)
            && strtolower((string) $job->input_format) === strtolower(pathinfo($output, PATHINFO_EXTENSION))
            && $this->bounded($settings, 'width', (int) ($metadata['video']['width'] ?? 0), 1, 16384) === (int) ($metadata['video']['width'] ?? 0)
            && $this->bounded($settings, 'height', (int) ($metadata['video']['height'] ?? 0), 1, 16384) === (int) ($metadata['video']['height'] ?? 0)) {
            return [...$arguments, '-map', '0', '-c', 'copy', ...$this->fastStart($output), $output];
        }

        return match ($operation) {
            'trim' => [...$arguments, '-ss', (string) $this->number($settings, 'start', 0), '-to', (string) $this->number($settings, 'end', (float) ($metadata['duration'] ?? 1)), '-map', '0', '-c', 'copy', $output],
            'compress' => [...$arguments, '-map', '0', ...$videoCodec, '-preset', $this->choice($settings, 'preset', ['veryfast', 'fast', 'medium', 'slow'], 'medium'), '-crf', (string) $this->bounded($settings, 'crf', 18, 10, 35), '-c:a', 'aac', '-b:a', '160k', ...$this->fastStart($output), $output],
            'resize', 'device' => [...$arguments, '-vf', 'scale='.$this->bounded($settings, 'width', 1280, 1, 16384).':'.$this->bounded($settings, 'height', 720, 1, 16384).':force_original_aspect_ratio=decrease', ...$videoCodec, ...$this->fastStart($output), $output],
            'crop' => [...$arguments, '-vf', 'crop='.$this->bounded($settings, 'width', (int) ($metadata['video']['width'] ?? 1), 1, 16384).':'.$this->bounded($settings, 'height', (int) ($metadata['video']['height'] ?? 1), 1, 16384).':'.$this->bounded($settings, 'x', 0, 0, 16384).':'.$this->bounded($settings, 'y', 0, 0, 16384), ...$videoCodec, '-c:a', 'copy', $output],
            'rotate' => [...$arguments, '-vf', $this->rotateFilter($this->choice($settings, 'direction', ['90', '180', '270', 'flip-horizontal', 'flip-vertical'], '90')), ...$videoCodec, '-c:a', 'copy', $output],
            'speed' => $this->speedArguments($arguments, $settings, $metadata, $output),
            'volume' => [...$arguments, '-af', 'volume='.sprintf('%.3f', $this->boundedFloat($settings, 'volume', 1, 0, 4)), '-c:v', 'copy', $output],
            'normalize' => [...$arguments, '-af', 'loudnorm=I=-16:TP=-1.5:LRA=11', '-c:v', 'copy', $output],
            'fps' => [...$arguments, '-r', (string) $this->bounded($settings, 'fps', 30, 1, 240), ...$videoCodec, '-c:a', 'aac', $output],
            'enhance' => [...$arguments, '-vf', 'eq=contrast=1.05:brightness=0.02:saturation=1.05,unsharp=5:5:0.35:5:5:0', ...$videoCodec, '-c:a', 'copy', $output],
            'extract_audio', 'convert_audio' => [...$arguments, '-vn', '-c:a', $this->audioCodec($this->outputExtensionForPath($output)), '-b:a', $this->choice($settings, 'bitrate', ['64k', '96k', '128k', '192k', '256k', '320k'], '192k'), $output],
            'remove_audio' => [...$arguments, '-an', '-c:v', 'copy', $output],
            'thumbnail' => [...$arguments, '-ss', (string) $this->number($settings, 'timestamp', 0), '-frames:v', '1', '-q:v', '2', $output],
            'subtitle' => $this->subtitleArguments($arguments, $settings, $output),
            'gif' => [...$arguments, '-ss', (string) $this->number($settings, 'start', 0), '-t', (string) $this->bounded($settings, 'duration', 5, 1, 30), '-vf', 'fps='.$this->bounded($settings, 'fps', 12, 1, 30).',scale='.$this->bounded($settings, 'width', 640, 1, 1920).':-1:flags=lanczos', $output],
            'convert_video' => [...$arguments, '-map', '0', ...$videoCodec, '-c:a', $this->audioCodecForVideo($output), ...$this->fastStart($output), $output],
            default => throw new RuntimeException('This media operation is not configured.'),
        };
    }

    private function outputExtension(AdvancedMediaJob $job): string
    {
        $extension = strtolower((string) ($job->output_format ?: $job->input_format ?: 'mp4'));

        if ($job->tool->operation === 'thumbnail' && in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $extension === 'jpeg' ? 'jpg' : $extension;
        }

        return in_array($extension, config('advanced_media.allowed_input_extensions', []), true) || in_array($extension, ['gif', 'zip'], true) ? $extension : 'mp4';
    }

    /** @return array{path: string, metadata: array<string, mixed>} */
    private function processBatch(AdvancedMediaJob $job, string $manifest, callable $progress): array
    {
        if (! class_exists(\ZipArchive::class) || ! is_file($manifest)) {
            throw new RuntimeException('Batch processing is not available on this server.');
        }
        $entries = json_decode((string) file_get_contents($manifest), true);
        if (! is_array($entries) || $entries === []) {
            throw new RuntimeException('The batch manifest is invalid.');
        }
        $directory = storage_path('app/private/advanced-media/outputs');
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('The output directory could not be created.');
        }
        $output = $directory.'/'.$job->uuid.'.zip';
        $archive = new \ZipArchive;
        if ($archive->open($output, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('The batch archive could not be created.');
        }
        $inputPaths = [];
        foreach ($entries as $index => $entry) {
            $path = is_array($entry['path'] ?? null) ? '' : Storage::disk('local')->path((string) ($entry['path'] ?? ''));
            if ($path === '' || ! is_file($path)) {
                $archive->close();
                throw new RuntimeException('A batch input is no longer available.');
            }
            $archive->addFile($path, basename((string) ($entry['name'] ?? 'media-'.$index)));
            $inputPaths[] = $path;
            $progress(($index + 1) / count($entries) * 95, 'packing');
        }
        $archive->close();
        foreach ($inputPaths as $path) {
            @unlink($path);
        }

        return ['path' => 'advanced-media/outputs/'.basename($output), 'metadata' => ['container' => 'zip', 'files' => count($entries), 'size' => filesize($output)]];
    }

    private function audioCodec(string $extension): string
    {
        return match ($extension) {
            'wav' => 'pcm_s16le', 'aac' => 'aac', 'm4a' => 'aac', 'flac' => 'flac', 'ogg', 'opus' => 'libopus', default => 'libmp3lame'
        };
    }

    /** @return array<int, string> */
    private function subtitleArguments(array $arguments, array $settings, string $output): array
    {
        $subtitlePath = (string) ($settings['subtitle_path'] ?? '');
        $localPath = Storage::disk('local')->path($subtitlePath);
        $root = realpath(storage_path('app/private'));
        $resolved = realpath($localPath);
        if ($subtitlePath === '' || ! $root || ! $resolved || ! str_starts_with($resolved, $root.DIRECTORY_SEPARATOR)) {
            throw new RuntimeException('The subtitle file is not available.');
        }
        $codec = pathinfo($output, PATHINFO_EXTENSION) === 'mp4' ? 'mov_text' : 'copy';

        return [...$arguments, '-i', $resolved, '-map', '0', '-map', '1:0', '-c:v', 'copy', '-c:a', 'copy', '-c:s', $codec, $output];
    }

    private function atempoFilter(float $speed): string
    {
        $factors = [];
        while ($speed > 2) {
            $factors[] = 'atempo=2';
            $speed /= 2;
        }
        while ($speed < .5) {
            $factors[] = 'atempo=0.5';
            $speed /= .5;
        }
        $factors[] = 'atempo='.sprintf('%.4f', $speed);

        return implode(',', $factors);
    }

    private function rotateFilter(string $direction): string
    {
        return match ($direction) {
            '180' => 'transpose=2,transpose=2', '270' => 'transpose=2', 'flip-horizontal' => 'hflip', 'flip-vertical' => 'vflip', default => 'transpose=1'
        };
    }

    private function number(array $settings, string $key, float|int $default): float
    {
        return is_numeric($settings[$key] ?? null) ? (float) $settings[$key] : (float) $default;
    }

    private function bounded(array $settings, string $key, int $default, int $min, int $max): int
    {
        return (int) max($min, min($max, (int) ($settings[$key] ?? $default)));
    }

    private function boundedFloat(array $settings, string $key, float $default, float $min, float $max): float
    {
        return max($min, min($max, (float) ($settings[$key] ?? $default)));
    }

    /** @param array<int, string> $allowed */
    private function choice(array $settings, string $key, array $allowed, string $default): string
    {
        return in_array((string) ($settings[$key] ?? ''), $allowed, true) ? (string) $settings[$key] : $default;
    }

    /** @return array<int, string> */
    private function speedArguments(array $arguments, array $settings, array $metadata, string $output): array
    {
        $speed = $this->boundedFloat($settings, 'speed', 1, .25, 4);
        $hasVideo = is_array($metadata['video'] ?? null);
        $hasAudio = is_array($metadata['audio'] ?? null);
        if ($hasVideo && $hasAudio) {
            return [...$arguments, '-filter_complex', '[0:v]setpts='.sprintf('%.4f', 1 / $speed).'*PTS[v];[0:a]'.$this->atempoFilter($speed).'[a]', '-map', '[v]', '-map', '[a]', ...$this->videoCodecArguments($output), '-c:a', $this->audioCodecForVideo($output), $output];
        }
        if ($hasAudio) {
            return [...$arguments, '-vn', '-af', $this->atempoFilter($speed), '-c:a', $this->audioCodec($this->outputExtensionForPath($output)), $output];
        }

        return [...$arguments, '-vf', 'setpts='.sprintf('%.4f', 1 / $speed).'*PTS', ...$this->videoCodecArguments($output), $output];
    }

    /** @return array<int, string> */
    private function videoCodecArguments(string $output): array
    {
        return strtolower(pathinfo($output, PATHINFO_EXTENSION)) === 'webm'
            ? ['-c:v', 'libvpx-vp9', '-deadline', 'good', '-cpu-used', '4']
            : ['-c:v', 'libx264', '-preset', 'veryfast'];
    }

    private function audioCodecForVideo(string $output): string
    {
        return strtolower(pathinfo($output, PATHINFO_EXTENSION)) === 'webm' ? 'libopus' : 'aac';
    }

    /** @return array<int, string> */
    private function fastStart(string $output): array
    {
        return strtolower(pathinfo($output, PATHINFO_EXTENSION)) === 'mp4' ? ['-movflags', '+faststart'] : [];
    }

    private function outputExtensionForPath(string $path): string
    {
        return strtolower(pathinfo($path, PATHINFO_EXTENSION)) ?: 'mp3';
    }

    private function resolveExecutable(string $configured, string $fallback): ?string
    {
        $candidate = $configured !== '' ? $configured : $fallback;
        if (str_contains($candidate, DIRECTORY_SEPARATOR)) {
            return is_executable($candidate) ? $candidate : null;
        }

        return (new ExecutableFinder)->find($candidate);
    }

    private function safeDetails(string $details): string
    {
        return mb_substr($details, 0, 240);
    }
}
