<?php

namespace App\Services;

use App\Contracts\VideoAnalyzer;
use App\Exceptions\VideoAnalysisException;
use App\Models\DownloadJob;
use App\Models\EngineProvider;
use App\Models\EngineProviderUsage;
use App\Models\SupportedSite;
use RuntimeException;

class DownloadProviderManager
{
    public function __construct(private readonly DownloadEngineConfigurationService $configuration, private readonly DownloadEngineClient $engine, private readonly ExternalEngineProvider $external, private readonly LocalYtDlpDownloader $local, private readonly VideoAnalyzer $legacyAnalyzer, private readonly VideoUrlNormalizer $urls) {}

    /** @return array<string, mixed> */
    public function analyze(string $url, ?SupportedSite $site = null, int $playlistOffset = 0, int $playlistLimit = 20): array
    {
        $plan = $this->plan($site);
        if ($plan['mode'] === 'disabled') {
            throw new RuntimeException('This platform is disabled for downloads.');
        }
        if ($plan['mode'] === 'free') {
            return $this->freeAnalyze($url, $playlistOffset, $playlistLimit);
        }
        if ($plan['mode'] === 'paid') {
            return $this->paidAnalyze($plan['provider'], $url);
        }

        try {
            return $this->freeAnalyze($url, $playlistOffset, $playlistLimit);
        } catch (RuntimeException $exception) {
            if ($exception instanceof VideoAnalysisException && ! $this->canUseLocalFallback($exception)) {
                throw $exception;
            }
            if (! $plan['fallback_enabled'] || ! $plan['provider']) {
                throw $exception;
            }

            return $this->paidAnalyze($plan['provider'], $url);
        }
    }

    /** @return array{path?: string, filesize: int, provider_id: ?int, validated?: bool, media?: array<string, mixed>} */
    public function download(DownloadJob $job, callable $onProgress): array
    {
        $site = $this->siteFor($job->url);
        $plan = $this->plan($site);
        if ($plan['mode'] === 'disabled') {
            throw new RuntimeException('This platform is disabled for downloads.');
        }
        $provider = $job->engine_provider_id ? EngineProvider::query()->find($job->engine_provider_id) : null;

        if ($provider) {
            return $this->paidDownload($provider, $job, $onProgress);
        }
        try {
            return $this->freeDownload($job, $onProgress);
        } catch (RuntimeException $exception) {
            if ($plan['mode'] !== 'hybrid' || ! $plan['fallback_enabled'] || ! $plan['provider']) {
                throw $exception;
            }

            return $this->paidDownload($plan['provider'], $job, $onProgress);
        }
    }

    public function test(EngineProvider $provider): void
    {
        $started = microtime(true);
        try {
            $this->external->testConnection($provider);
            $provider->update(['health_status' => 'connected', 'last_health_check_at' => now()]);
            $this->usage($provider, 'connection', 'success', $started);
        } catch (\Throwable $exception) {
            $provider->update(['health_status' => str_contains(strtolower($exception->getMessage()), 'authentication') ? 'authentication_failed' : 'disconnected', 'last_health_check_at' => now()]);
            $this->usage($provider, 'connection', 'failed', $started, 'connection_failed');
            throw $exception;
        }
    }

    /** @return array{mode: string, fallback_enabled: bool, provider: ?EngineProvider} */
    private function plan(?SupportedSite $site): array
    {
        $config = $this->configuration->current();
        $mode = $site?->engine_mode && $site->engine_mode !== 'global' ? $site->engine_mode : $config['mode'];
        $providerId = $site?->engine_provider_id ?: $config['default_provider_id'];
        $provider = $providerId ? EngineProvider::query()->whereKey($providerId)->where('is_enabled', true)->first() : null;
        $fallbackEnabled = $site?->engine_mode === 'hybrid' ? $site->fallback_enabled : $config['hybrid_fallback_enabled'];
        if ($site?->fallback_provider_id && $fallbackEnabled) {
            $provider = EngineProvider::query()->whereKey($site->fallback_provider_id)->where('is_enabled', true)->first() ?: $provider;
        }
        if (in_array($mode, ['paid', 'hybrid'], true) && ! $provider) {
            throw new RuntimeException('The selected paid provider is not configured or enabled.');
        }

        return ['mode' => $mode, 'fallback_enabled' => (bool) $fallbackEnabled, 'provider' => $provider];
    }

    /** @return array<string, mixed> */
    private function freeAnalyze(string $url, int $playlistOffset = 0, int $playlistLimit = 20): array
    {
        $config = $this->configuration->current();
        if ($config['execution_method'] === 'fastapi' && $this->engine->isConfigured()) {
            try {
                return $this->engine->analyze($url, $playlistOffset, $playlistLimit);
            } catch (VideoAnalysisException $exception) {
                if (! $this->canUseLocalFallback($exception)) {
                    throw $exception;
                }
            }
        }

        if ($playlistOffset > 0 || $playlistLimit !== 20) {
            return method_exists($this->legacyAnalyzer, 'analyzePlaylistPage')
                ? $this->legacyAnalyzer->analyzePlaylistPage($url, $playlistOffset, $playlistLimit)
                : $this->legacyAnalyzer->analyze($url);
        }

        return method_exists($this->legacyAnalyzer, 'analyzePlaylistPage')
            ? $this->legacyAnalyzer->analyzePlaylistPage($url, 0, $playlistLimit)
            : $this->legacyAnalyzer->analyze($url);
    }

    /** @return array<string, mixed> */
    private function paidAnalyze(EngineProvider $provider, string $url): array
    {
        $this->assertQuota($provider);
        $started = microtime(true);
        try {
            $result = $this->external->analyze($provider, $url);
            $result['_engine_provider_id'] = $provider->id;
            $this->usage($provider, 'analysis', 'success', $started);

            return $result;
        } catch (\Throwable $exception) {
            $this->usage($provider, 'analysis', 'failed', $started, 'provider_error');
            throw new RuntimeException('The selected provider could not analyze this video.');
        }
    }

    /** @return array{path?: string, filesize: int, provider_id: ?int, validated?: bool, media?: array<string, mixed>} */
    private function freeDownload(DownloadJob $job, callable $onProgress): array
    {
        $config = $this->configuration->current();
        $formatId = (string) (data_get($job->metadata, 'processing.source_format_id') ?: $job->format_id);
        if ($config['execution_method'] === 'fastapi' && $this->engine->isConfigured()) {
            try {
                $result = $this->engine->download(
                    (string) $job->id,
                    $job->url,
                    (string) $job->format,
                    $formatId,
                    $onProgress,
                    $job->format === 'mp3' ? ((int) data_get($job->metadata, 'processing.audio_bitrate', 0) ?: null) : null,
                    (int) data_get($job->metadata, 'processing.audio_sample_rate', 0) ?: null,
                    (int) data_get($job->metadata, 'processing.audio_channels', 0) ?: null,
                    (bool) data_get($job->metadata, 'processing.audio_normalize', false),
                    (bool) data_get($job->metadata, 'processing.subtitle_timestamps', true),
                    (string) data_get($job->metadata, 'processing.subtitle_line_breaks', 'preserve'),
                    (int) data_get($job->metadata, 'processing.source_height', 0) ?: null,
                    (int) data_get($job->metadata, 'processing.source_width', 0) ?: null,
                    $this->engineAnalysisMetadata($job),
                );

                return array_merge($result, [
                    'filesize' => (int) ($result['filesize'] ?? 0),
                    'provider_id' => null,
                    'validated' => (bool) ($result['validated'] ?? false),
                    'media' => is_array($result['media'] ?? null) ? $result['media'] : null,
                ]);
            } catch (RuntimeException $exception) {
                if (! str_contains(strtolower($exception->getMessage()), 'could not be reached')) {
                    throw $exception;
                }
            }
        }
        $result = $this->local->download($job->url, (string) $job->format, $formatId, (string) $job->id, $onProgress, is_array(data_get($job->metadata, 'processing')) ? data_get($job->metadata, 'processing') : []);

        return array_merge($result, [
            'path' => $result['path'],
            'filesize' => $result['filesize'],
            'provider_id' => null,
            'validated' => true,
            'media' => $result['media'] ?? null,
        ]);
    }

    private function canUseLocalFallback(VideoAnalysisException $exception): bool
    {
        return in_array($exception->errorCode, ['engine_unavailable', 'dependency_missing', 'temporary_server_error'], true);
    }

    /** @return array<string, mixed>|null */
    private function engineAnalysisMetadata(DownloadJob $job): ?array
    {
        $metadata = is_array($job->metadata) ? $job->metadata : [];
        if (! isset($metadata['id'], $metadata['video_options'], $metadata['audio_options'])) {
            return null;
        }

        $normalizeOptions = static function (mixed $options): array {
            if (! is_array($options)) {
                return [];
            }

            return collect($options)->filter(fn (mixed $option): bool => is_array($option))->map(static function (array $option): array {
                $value = (string) ($option['source_format_id'] ?? $option['value'] ?? '');

                return array_filter([
                    'value' => $value,
                    'label' => (string) ($option['label'] ?? $value),
                    'extension' => $option['extension'] ?? $option['container'] ?? null,
                    'width' => $option['width'] ?? $option['source_width'] ?? null,
                    'height' => $option['height'] ?? $option['source_height'] ?? null,
                    'fps' => $option['fps'] ?? null,
                    'bitrate' => $option['bitrate'] ?? null,
                    'filesize' => $option['filesize'] ?? $option['source_filesize'] ?? null,
                    'has_audio' => (bool) ($option['has_audio'] ?? false),
                    'audio_codec' => $option['audio_codec'] ?? null,
                    'video_codec' => $option['video_codec'] ?? null,
                    'sample_rate' => $option['sample_rate'] ?? null,
                    'channels' => $option['channels'] ?? null,
                ], static fn (mixed $value): bool => $value !== null && $value !== '');
            })->values()->all();
        };

        return [
            'id' => (string) $metadata['id'],
            'title' => $metadata['title'] ?? null,
            'thumbnail' => $metadata['thumbnail'] ?? null,
            'webpage_url' => (string) $job->url,
            'platform' => (string) ($metadata['platform'] ?? 'Unknown'),
            'duration' => isset($metadata['duration']) ? (int) $metadata['duration'] : null,
            'duration_label' => $metadata['duration_label'] ?? null,
            'audio_available' => (bool) ($metadata['audio_available'] ?? false),
            'video_options' => $normalizeOptions($metadata['video_options']),
            'audio_options' => $normalizeOptions($metadata['audio_options']),
            'subtitle_options' => is_array($metadata['subtitle_options'] ?? null) ? $metadata['subtitle_options'] : [],
            'availability' => $metadata['availability'] ?? null,
            'age_restricted' => (bool) ($metadata['age_restricted'] ?? false),
            'is_private' => (bool) ($metadata['is_private'] ?? false),
            'is_live' => (bool) ($metadata['is_live'] ?? false),
            'is_playlist' => (bool) ($metadata['is_playlist'] ?? false),
        ];
    }

    /** @return array{path: string, filesize: int, provider_id: int, validated: bool, media?: array<string, mixed>} */
    private function paidDownload(EngineProvider $provider, DownloadJob $job, callable $onProgress): array
    {
        $this->assertQuota($provider);
        $started = microtime(true);
        $formatId = (string) (data_get($job->metadata, 'processing.source_format_id') ?: $job->format_id);
        try {
            $result = $this->external->download($provider, $job->url, (string) $job->format, $formatId, (string) $job->id, $onProgress);
            $this->usage($provider, 'download', 'success', $started);

            return array_merge($result, [
                'path' => $result['path'],
                'filesize' => $result['filesize'],
                'provider_id' => $provider->id,
                'validated' => true,
                'media' => $result['media'] ?? null,
            ]);
        } catch (\Throwable $exception) {
            $this->usage($provider, 'download', 'failed', $started, 'provider_error');
            throw new RuntimeException('The selected provider could not download this video.');
        }
    }

    private function assertQuota(EngineProvider $provider): void
    {
        $todayStart = today();
        $today = $provider->usage()
            ->where('created_at', '>=', $todayStart)
            ->where('created_at', '<', $todayStart->copy()->addDay())
            ->count();
        if ($provider->daily_request_limit !== null && $today >= $provider->daily_request_limit) {
            throw new RuntimeException('The provider daily request limit has been reached.');
        }
        $month = $provider->usage()->where('created_at', '>=', now()->startOfMonth())->sum('estimated_cost');
        if ($provider->monthly_request_limit !== null && $provider->usage()->where('created_at', '>=', now()->startOfMonth())->count() >= $provider->monthly_request_limit) {
            throw new RuntimeException('The provider monthly request limit has been reached.');
        }
        if ($provider->monthly_spending_limit !== null && (float) $month >= (float) $provider->monthly_spending_limit) {
            throw new RuntimeException('The provider monthly spending limit has been reached.');
        }
    }

    private function usage(EngineProvider $provider, string $operation, string $status, float $started, ?string $errorCode = null): void
    {
        EngineProviderUsage::create(['engine_provider_id' => $provider->id, 'operation' => $operation, 'status' => $status, 'response_time_ms' => (int) round((microtime(true) - $started) * 1000), 'estimated_cost' => $provider->estimated_cost_per_request, 'error_code' => $errorCode]);
    }

    private function siteFor(string $url): ?SupportedSite
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: $host;

        return SupportedSite::query()->where('is_enabled', true)->whereNull('archived_at')->get()->first(fn (SupportedSite $site): bool => $site->matchesHost($host));
    }
}
