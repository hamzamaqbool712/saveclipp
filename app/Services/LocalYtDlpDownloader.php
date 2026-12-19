<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class LocalYtDlpDownloader
{
    public function __construct(private readonly UrlSafetyService $urlSafety, private readonly MediaValidationService $media, private readonly DownloadEngineConfigurationService $configuration) {}

    /** @param array<string, mixed> $processing */
    /** @return array{path: string, filesize: int, media: array<string, mixed>, average_speed_bytes?: int} */
    public function download(string $url, string $format, string $formatId, string $jobId, callable $onProgress, array $processing = []): array
    {
        $this->urlSafety->validate($url);
        $binary = $this->resolveExecutable((string) config('viddownloader.analysis.binary'), 'yt-dlp');
        if ($binary === null) {
            throw new VideoAnalysisException('The local yt-dlp executable is not configured.');
        }
        $isSubtitle = in_array($format, ['srt', 'vtt', 'txt'], true);
        $ffmpeg = $this->resolveExecutable((string) config('viddownloader.media.ffmpeg_binary', 'ffmpeg'), 'ffmpeg');
        if (! $isSubtitle && $ffmpeg === null) {
            throw new VideoAnalysisException('FFmpeg is not configured.', codeName: 'dependency_missing');
        }
        $directory = storage_path('app/private/downloads');
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', $jobId) ?: 'download';
        $staging = $directory.'/.'.$prefix.'-processing';
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new VideoAnalysisException('The private download directory could not be created.');
        }
        if (! is_dir($staging) && ! mkdir($staging, 0750, true) && ! is_dir($staging)) {
            throw new VideoAnalysisException('The temporary download directory could not be created.');
        }
        $template = $staging.'/'.$prefix.'.%(ext)s';
        $formatSelector = $format;
        if (in_array($format, ['mp4', 'webm', 'mp3'], true) && ! str_contains($formatId, '+') && ! ($processing['source_has_audio'] ?? false)) {
            // Keep the validated source format as the first choice, then fall back
            // to a compatible combined stream when the source exposes video/audio
            // separately. This avoids inventing an unavailable format id.
            $audioSelector = $format === 'webm' ? 'bestaudio[ext=webm]/bestaudio' : 'bestaudio[ext=m4a]/bestaudio';
            $formatSelector = $formatId.'+'.$audioSelector.'/'.$formatId;
        }
        $arguments = [$binary, '--no-playlist', '--newline', '--no-warnings', '--continue', '--retries', (string) max(1, (int) config('viddownloader.media.download_retries', 3)), '--fragment-retries', (string) max(1, (int) config('viddownloader.media.fragment_retries', 10)), '--socket-timeout', '30', '--progress-template', 'download:%(progress._percent_str)s|%(progress.downloaded_bytes)s|%(progress.total_bytes)s|%(progress.speed)s|%(progress.eta)s', '--concurrent-fragments', (string) max(1, (int) config('download_engine.concurrent_fragments', 8))];
        if ($ffmpeg !== null) {
            $arguments = array_merge($arguments, ['--ffmpeg-location', dirname($ffmpeg)]);
        }
        if ($isSubtitle) {
            $parts = explode('__', $formatId);
            $language = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($parts[0] ?? 'all')) ?: 'all';
            $sourceType = ($parts[1] ?? 'manual') === 'automatic' ? 'automatic' : 'manual';
            $arguments = array_merge($arguments, ['--skip-download', $sourceType === 'automatic' ? '--write-auto-subs' : '--write-subs', '--sub-langs', $language, '--sub-format', 'srt/vtt', '-o', $template]);
        } else {
            $arguments = array_merge($arguments, ['-f', $formatSelector, '-o', $template]);
        }
        if ($format === 'mp3') {
            $bitrate = (int) ($processing['audio_bitrate'] ?? 0);
            $arguments = array_merge($arguments, ['-x', '--audio-format', 'mp3']);
            if ($bitrate > 0) {
                $arguments = array_merge($arguments, ['--audio-quality', $bitrate.'K']);
            }
        } elseif ($format === 'mp4') {
            $arguments = array_merge($arguments, ['--merge-output-format', 'mp4']);
        }
        $arguments[] = $url;
        $process = new Process($arguments);
        $configuredTimeout = (int) ($processing['processing_timeout_seconds'] ?? 0);
        $configuredTimeout = $configuredTimeout > 0 ? $configuredTimeout : (int) config('viddownloader.media.download_timeout', 3600);
        $process->setTimeout(max(60, $configuredTimeout));
        $lastSpeed = null;
        try {
            $process->run(function (string $type, string $buffer) use ($onProgress, &$lastSpeed): void {
                if (preg_match('/download:\s*([\d.]+)%\|([^|]+)\|([^|]+)\|([^|]+)\|([^|\r\n]+)/i', $buffer, $matches)) {
                    $number = static fn (string $value): ?int => is_numeric(trim($value)) ? (int) trim($value) : null;
                    $downloaded = $number($matches[2]);
                    $total = $number($matches[3]);
                    $speed = $number($matches[4]);
                    $lastSpeed = $speed ?: $lastSpeed;
                    $onProgress((float) $matches[1], 'downloading', ['downloaded_bytes' => $downloaded, 'total_bytes' => $total, 'speed_bytes' => $speed, 'eta_seconds' => $number($matches[5])]);
                } elseif (preg_match('/\[download\]\s+(\d+(?:\.\d+)?)%/i', $buffer, $matches)) {
                    $onProgress((float) $matches[1], 'downloading');
                }
            });
        } catch (\Throwable $exception) {
            $this->removeDirectory($staging);
            throw new VideoAnalysisException('The local download timed out or was interrupted.', previous: $exception);
        }
        if (! $process->isSuccessful()) {
            $details = trim($process->getErrorOutput() ?: $process->getOutput());
            Log::error('yt-dlp failed to prepare advanced media input.', [
                'url' => $url,
                'format' => $format,
                'format_id' => $formatId,
                'exit_code' => $process->getExitCode(),
                'stderr' => $details,
            ]);
            $this->removeDirectory($staging);
            $normalizedDetails = strtolower($details);
            if (str_contains($normalizedDetails, 'sign in to confirm') || str_contains($normalizedDetails, 'not a bot') || str_contains($normalizedDetails, 'cookies-from-browser')) {
                throw new VideoAnalysisException('The source requires an authorized platform session. This service cannot bypass platform authentication.', codeName: 'source_authentication_required');
            }
            if (str_contains($normalizedDetails, 'requested format') || str_contains($normalizedDetails, 'format is not available')) {
                throw new VideoAnalysisException('The requested quality is no longer available for this source.', codeName: 'quality_unavailable');
            }
            if (str_contains(strtolower($details), 'ffmpeg') || str_contains(strtolower($details), 'merg')) {
                throw new VideoAnalysisException('FFmpeg could not merge the selected media streams.', codeName: 'ffmpeg_failure');
            }
            throw new VideoAnalysisException('The local download failed. Confirm the source is public and authorized.', codeName: 'processing_failure');
        }
        $extension = $isSubtitle ? $format : ($format === 'mp3' ? 'mp3' : ($format === 'webm' ? 'webm' : 'mp4'));
        $candidate = $staging.'/'.$prefix.'.'.$extension;
        if (! is_file($candidate)) {
            $candidates = collect(glob($staging.'/'.$prefix.'.*') ?: [])
                ->filter(fn (string $path): bool => is_file($path) && ! str_ends_with($path, '.part') && ! str_ends_with($path, '.ytdl'))
                ->values();
            $candidate = $candidates->first(fn (string $path): bool => $isSubtitle ? in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['srt', 'vtt'], true) : strtolower(pathinfo($path, PATHINFO_EXTENSION)) === $extension)
                ?: $candidates->first();
            if (! $candidate) {
                $this->removeDirectory($staging);
                throw new VideoAnalysisException('The local downloader did not produce a supported file.', codeName: 'processing_failure');
            }
        }
        try {
            if ($isSubtitle) {
                $candidate = $this->normalizeSubtitle($candidate, $extension, $staging, $processing);
            }
            $candidate = $this->transcodeIfRequired($candidate, $format, $processing, $staging, $onProgress);
            $probe = $this->media->validate($candidate, $format, null, $format === 'mp3' ? (int) ($processing['audio_bitrate'] ?? 0) : null);
        } catch (\Throwable $exception) {
            $this->removeDirectory($staging);
            $code = $exception instanceof VideoAnalysisException && $exception->errorCode ? $exception->errorCode : 'processing_failure';
            throw new VideoAnalysisException('The local downloader produced an invalid media file.', codeName: $code, previous: $exception);
        }
        $finalPath = $directory.'/'.$prefix.'.'.$extension;
        if (! rename($candidate, $finalPath)) {
            $this->removeDirectory($staging);
            throw new VideoAnalysisException('The validated media file could not be finalized.');
        }
        $this->removeDirectory($staging);
        $onProgress(100, 'processing');

        return ['path' => 'downloads/'.basename($finalPath), 'filesize' => $probe['size'], 'media' => $probe, 'average_speed_bytes' => $lastSpeed ?: 0];
    }

    private function removeDirectory(string $directory): void
    {
        foreach (glob($directory.'/*') ?: [] as $path) {
            is_dir($path) ? $this->removeDirectory($path) : @unlink($path);
        }
        @rmdir($directory);
    }

    /** @param array<string, mixed> $processing */
    private function normalizeSubtitle(string $source, string $extension, string $staging, array $processing = []): string
    {
        $sourceExtension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
        if ($sourceExtension === $extension) {
            return $source;
        }

        $content = (string) file_get_contents($source);
        if ($extension === 'txt') {
            $lines = [];
            foreach (preg_split('/\R/', $content) ?: [] as $line) {
                $line = trim($line);
                if ($line === '' || $line === 'WEBVTT' || ctype_digit($line) || str_contains($line, '-->')) {
                    continue;
                }
                $separator = ($processing['subtitle_line_breaks'] ?? 'preserve') === 'remove' ? ' ' : PHP_EOL;
                $lines[] = strip_tags(str_replace(['<br>', '<br/>'], $separator, $line));
            }
            $content = trim(implode(PHP_EOL, $lines)).PHP_EOL;
        } elseif ($extension === 'srt' && $sourceExtension === 'vtt') {
            $content = preg_replace('/^WEBVTT\s*/', '', $content) ?: $content;
            $content = preg_replace('/(\d{2}:\d{2}:\d{2})\.(\d{3})/', '$1,$2', $content) ?: $content;
        } elseif ($extension === 'vtt' && $sourceExtension === 'srt') {
            $content = "WEBVTT\n\n".(preg_replace('/(\d{2}:\d{2}:\d{2}),(\d{3})/', '$1.$2', $content) ?: $content);
        }

        $target = $staging.'/subtitle.'.$extension;
        file_put_contents($target, $content);

        return $target;
    }

    /** @param array<string, mixed> $processing */
    private function transcodeIfRequired(string $source, string $format, array $processing, string $staging, callable $onProgress): string
    {
        $mode = (string) ($processing['mode'] ?? 'native');
        $width = (int) ($processing['target_width'] ?? 0);
        $height = (int) ($processing['target_height'] ?? 0);
        $audioSettingsSelected = $format === 'mp3' && ((int) ($processing['audio_sample_rate'] ?? 0) > 0 || (int) ($processing['audio_channels'] ?? 0) > 0 || (bool) ($processing['audio_normalize'] ?? false));
        if ((! in_array($mode, ['downscale', 'upscale'], true) || $width < 1 || $height < 1) && ! $audioSettingsSelected) {
            return $source;
        }

        $binary = $this->resolveExecutable((string) config('viddownloader.media.ffmpeg_binary', 'ffmpeg'), 'ffmpeg');
        if ($binary === null) {
            throw new VideoAnalysisException('FFmpeg is required for the selected resolution processing mode.');
        }
        $extension = pathinfo($source, PATHINFO_EXTENSION);
        $output = $staging.'/'.($format === 'mp3' ? 'audio-settings.mp3' : 'scaled.'.($extension ?: 'mp4'));
        if ($format === 'mp3') {
            $arguments = [$binary, '-y', '-i', $source, '-vn', '-c:a', 'libmp3lame', '-b:a', max(32, (int) ($processing['audio_bitrate'] ?? 192)).'k'];
            if ((int) ($processing['audio_sample_rate'] ?? 0) > 0) {
                $arguments = array_merge($arguments, ['-ar', (string) $processing['audio_sample_rate']]);
            }
            if ((int) ($processing['audio_channels'] ?? 0) > 0) {
                $arguments = array_merge($arguments, ['-ac', (string) $processing['audio_channels']]);
            }
            if ((bool) ($processing['audio_normalize'] ?? false)) {
                $arguments = array_merge($arguments, ['-af', 'loudnorm=I=-16:TP=-1.5:LRA=11']);
            }
            $arguments[] = $output;

            return $this->runFfmpeg($arguments, $output, $onProgress, 'FFmpeg could not apply the selected audio settings.');
        }
        $filter = sprintf('scale=%d:%d:force_original_aspect_ratio=decrease,pad=%d:%d:(ow-iw)/2:(oh-ih)/2', $width, $height, $width, $height);
        $arguments = [$binary, '-y', '-i', $source, '-vf', $filter];
        if ($format === 'webm') {
            $arguments = array_merge($arguments, ['-c:v', 'libvpx-vp9', '-c:a', 'libopus']);
        } else {
            $arguments = array_merge($arguments, ['-c:v', 'libx264', '-c:a', 'aac', '-movflags', '+faststart']);
        }
        $resourceLimits = is_array($processing['resource_limits'] ?? null) ? $processing['resource_limits'] : [];
        if ((int) ($resourceLimits['memory_mb'] ?? 0) > 0) {
            $arguments = array_merge($arguments, ['-max_alloc', (string) ((int) $resourceLimits['memory_mb'] * 1024 * 1024)]);
        }
        if ((int) ($resourceLimits['cpu_percent'] ?? 0) > 0) {
            $arguments = array_merge($arguments, ['-threads', (string) min(16, max(1, (int) ceil((int) $resourceLimits['cpu_percent'] / 100 * 8)))]);
        }
        $arguments[] = $output;

        return $this->runFfmpeg($arguments, $output, $onProgress, 'FFmpeg could not create the requested resolution.');
    }

    /** @param list<string> $arguments */
    private function runFfmpeg(array $arguments, string $output, callable $onProgress, string $error): string
    {
        $process = new Process($arguments);
        $process->setTimeout((int) config('viddownloader.media.ffmpeg_timeout', 900));
        $process->run(function (string $type, string $buffer) use ($onProgress): void {
            if (preg_match('/time=(\d{2}):(\d{2}):(\d{2})/', $buffer)) {
                $onProgress(99, 'processing');
            }
        });
        if (! $process->isSuccessful() || ! is_file($output)) {
            $details = trim(preg_replace('/\s+/', ' ', $process->getErrorOutput()) ?: '');
            Log::error('FFmpeg failed while preparing advanced media input.', [
                'arguments' => $arguments,
                'output' => $output,
                'exit_code' => $process->getExitCode(),
                'stderr' => $details,
            ]);
            throw new VideoAnalysisException($error);
        }

        return $output;
    }

    private function resolveExecutable(string $configured, string $fallback): ?string
    {
        $candidate = $configured !== '' ? $configured : $fallback;
        if (str_contains($candidate, DIRECTORY_SEPARATOR)) {
            return is_executable($candidate) ? $candidate : null;
        }

        return (new ExecutableFinder)->find($candidate);
    }
}
