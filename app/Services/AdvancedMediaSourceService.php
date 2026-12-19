<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use App\Models\AdvancedMediaTool;
use App\Models\SupportedSite;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class AdvancedMediaSourceService
{
    public function __construct(
        private readonly DownloadProviderManager $providers,
        private readonly LocalYtDlpDownloader $localDownloader,
        private readonly AdvancedMediaProbeService $probe,
        private readonly UrlSafetyService $urlSafety,
        private readonly VideoUrlNormalizer $urls,
    ) {}

    /**
     * @return array{path: string, extension: string, original_filename: string, metadata: array<string, mixed>, normalized_url: string}
     */
    public function acquire(string $sourceUrl, AdvancedMediaTool $tool, int $maxBytes, ?callable $progress = null): array
    {
        $normalized = $this->urls->normalize($sourceUrl);
        if ($this->urls->isPlaylistUrl($normalized)) {
            throw new VideoAnalysisException('Playlist links must be processed with Playlist mode.', codeName: 'playlist_url');
        }

        $site = $this->siteFor($normalized);
        if ($site && ! $site->is_enabled) {
            throw new VideoAnalysisException('This platform is disabled for media processing.', codeName: 'unsupported_platform');
        }
        if ($site && $this->urls->isLikelyMediaUrl($normalized)) {
            return $this->acquirePlatformSource($normalized, $site, $tool, $maxBytes, $progress);
        }

        return $this->acquireDirectSource($sourceUrl, $maxBytes);
    }

    /**
     * @return array{path: string, extension: string, original_filename: string, metadata: array<string, mixed>, normalized_url: string}
     */
    private function acquirePlatformSource(string $url, SupportedSite $site, AdvancedMediaTool $tool, int $maxBytes, ?callable $progress = null): array
    {
        $analysis = $this->providers->analyze($url, $site);
        $audio = in_array($tool->operation, ['convert_audio', 'extract_audio'], true);
        $options = $audio ? ($analysis['audio_options'] ?? []) : ($analysis['video_options'] ?? []);
        if ($audio && (! is_array($options) || $options === [])) {
            // A source with only a combined video/audio stream is still valid for
            // extraction. The downloader can select that stream and FFmpeg then
            // performs the requested audio conversion.
            $options = $analysis['video_options'] ?? [];
        }
        $option = collect(is_array($options) ? $options : [])
            ->filter(fn (mixed $candidate): bool => is_array($candidate) && filled($candidate['value'] ?? null))
            ->sortByDesc(fn (array $candidate): int => $audio && $this->optionHasAudio($candidate) ? 1 : 0)
            ->first();

        if (! is_array($option)) {
            throw new VideoAnalysisException('No compatible source stream was returned for this media.', codeName: 'format_unavailable');
        }

        $formatId = (string) ($option['source_format_id'] ?? $option['value'] ?? '');
        $format = $audio ? 'mp3' : 'mp4';
        $jobId = 'advanced-'.Str::uuid();
        $result = $this->localDownloader->download(
            $url,
            $format,
            $formatId,
            $jobId,
            $progress ?? static function (): void {},
            [
                'source_has_audio' => $this->optionHasAudio($option),
                'audio_bitrate' => $audio ? 192 : null,
            ],
        );

        Log::info('Advanced media source resolved.', [
            'tool' => $tool->slug,
            'source_host' => parse_url($url, PHP_URL_HOST),
            'format' => $format,
            'format_id' => $formatId,
            'source_has_audio' => $this->optionHasAudio($option),
        ]);

        $extension = $format === 'mp3' ? 'mp3' : 'mp4';
        $targetPath = 'advanced-media/inputs/'.Str::uuid().'.'.$extension;
        Storage::disk('local')->makeDirectory('advanced-media/inputs');
        if (! Storage::disk('local')->move((string) $result['path'], $targetPath)) {
            throw new VideoAnalysisException('The prepared media source could not be stored.', codeName: 'processing_failure');
        }

        try {
            $absoluteTarget = Storage::disk('local')->path($targetPath);
            $metadata = $this->probe->probe($absoluteTarget);
            $size = (int) ($metadata['size'] ?? filesize($absoluteTarget) ?: 0);
            if ($size < 1 || $size > $maxBytes) {
                Storage::disk('local')->delete($targetPath);
                throw new VideoAnalysisException('The resolved media exceeds the configured processing limit.', codeName: 'size_limit');
            }

            return [
                'path' => $targetPath,
                'extension' => $extension,
                'original_filename' => $this->filename($analysis['title'] ?? null, $extension),
                'metadata' => $metadata,
                'normalized_url' => $url,
            ];
        } catch (VideoAnalysisException $exception) {
            throw $exception;
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($targetPath);
            throw new VideoAnalysisException('The resolved source is not a readable media file.', codeName: 'invalid_media_url', previous: $exception);
        }
    }

    /**
     * @return array{path: string, extension: string, original_filename: string, metadata: array<string, mixed>, normalized_url: string}
     */
    private function acquireDirectSource(string $url, int $maxBytes): array
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));
        if (($parts['scheme'] ?? '') !== 'https' || $host === '') {
            throw new VideoAnalysisException('Remote media URLs must use HTTPS.', codeName: 'invalid_url');
        }
        $this->urlSafety->validate($url);

        $path = 'advanced-media/inputs/'.Str::uuid().'.download';
        $absolutePath = Storage::disk('local')->path($path);
        Storage::disk('local')->makeDirectory('advanced-media/inputs');
        $response = null;
        for ($attempt = 0; $attempt < 2; $attempt++) {
            try {
                $response = Http::connectTimeout(5)
                    ->timeout((int) config('advanced_media.remote_timeout', 120))
                    ->withOptions(['allow_redirects' => false, 'sink' => $absolutePath])
                    ->get($url);
            } catch (ConnectionException $exception) {
                if ($attempt === 0) {
                    continue;
                }
                Storage::disk('local')->delete($path);
                throw new VideoAnalysisException('The remote media host did not respond. Please try again shortly.', codeName: 'source_network_error', previous: $exception);
            }

            if ($response->serverError() && $attempt === 0) {
                Storage::disk('local')->delete($path);

                continue;
            }
            break;
        }

        if (! $response || $response->redirect() || ! $response->successful()) {
            Log::warning('Advanced media direct source retrieval failed.', [
                'host' => $host,
                'status' => $response?->status(),
                'content_type' => $response?->header('Content-Type'),
            ]);
            Storage::disk('local')->delete($path);
            throw new VideoAnalysisException('The remote media URL could not be retrieved.', codeName: $response?->status() === 404 ? 'invalid_media_url' : 'source_network_error');
        }

        $contentLength = (int) $response->header('Content-Length', 0);
        if ($contentLength > $maxBytes) {
            Storage::disk('local')->delete($path);
            throw new VideoAnalysisException('The remote media exceeds the configured processing limit.', codeName: 'size_limit');
        }
        $contentType = strtolower((string) $response->header('Content-Type'));
        $size = is_file($absolutePath) ? (int) filesize($absolutePath) : 0;
        if (str_contains($contentType, 'text/html') || str_contains($contentType, 'application/json')) {
            Log::warning('Advanced media direct source returned a non-media response.', [
                'host' => $host,
                'status' => $response->status(),
                'content_type' => $contentType,
                'size' => $size,
            ]);
            Storage::disk('local')->delete($path);
            throw new VideoAnalysisException('The URL returned a web page rather than a media file.', codeName: 'invalid_media_url');
        }

        if ($size < 1 || $size > $maxBytes) {
            Storage::disk('local')->delete($path);
            throw new VideoAnalysisException('The remote media exceeds the configured processing limit.', codeName: 'size_limit');
        }

        $extension = $this->extension($parts['path'] ?? '', $contentType);
        try {
            $metadata = $this->probe->probe($absolutePath);
        } catch (Throwable $exception) {
            Storage::disk('local')->delete($path);
            throw new VideoAnalysisException('The remote URL did not return a readable media file.', codeName: 'invalid_media_url', previous: $exception);
        }

        return [
            'path' => $path,
            'extension' => $extension,
            'original_filename' => 'remote-media.'.$extension,
            'metadata' => $metadata,
            'normalized_url' => $url,
        ];
    }

    private function siteFor(string $url): ?SupportedSite
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: $host;

        return SupportedSite::query()->whereNull('archived_at')->get()->first(fn (SupportedSite $site): bool => $site->matchesHost($host));
    }

    /** @param array<string, mixed> $option */
    private function optionHasAudio(array $option): bool
    {
        return in_array($option['has_audio'] ?? false, [true, 1, '1', 'true'], true)
            || filled($option['audio_codec'] ?? null) && strtolower((string) $option['audio_codec']) !== 'none';
    }

    private function extension(string $urlPath, string $contentType): string
    {
        $extension = strtolower(pathinfo($urlPath, PATHINFO_EXTENSION));
        if (in_array($extension, config('advanced_media.allowed_input_extensions', []), true)) {
            return $extension;
        }

        return match (true) {
            str_contains($contentType, 'mpeg') => 'mp3',
            str_contains($contentType, 'wav') => 'wav',
            str_contains($contentType, 'webm') => 'webm',
            str_contains($contentType, 'quicktime') => 'mov',
            str_contains($contentType, 'matroska') => 'mkv',
            default => 'download',
        };
    }

    private function filename(mixed $title, string $extension): string
    {
        $base = Str::slug(trim((string) $title));

        return ($base !== '' ? $base : 'remote-media').'.'.$extension;
    }
}
