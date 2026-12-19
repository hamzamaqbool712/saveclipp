<?php

namespace App\Services;

use App\Models\DownloadJob;
use App\Models\DownloadPerformanceEvent;
use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DownloadReuseService
{
    public function __construct(private readonly VideoUrlNormalizer $urls, private readonly MediaValidationService $media) {}

    /** @param array<string, mixed> $option */
    public function fingerprint(string $url, string $format, string $formatId, array $option = []): string
    {
        $processing = collect($option)->only([
            'codec', 'vcodec', 'acodec', 'abr', 'ext', 'container', 'protocol',
            'width', 'height', 'source_width', 'source_height', 'target_width',
            'target_height', 'source_format_id', 'processing_mode', 'bitrate',
            'audio_sample_rate', 'audio_channels', 'audio_normalize',
        ])->sortKeys()->all();

        $sourceIdentity = $this->urlVariationsEnabled() ? $this->urls->sourceIdentity($url) : $this->urls->normalize($url);

        return hash('sha256', json_encode(['v3', $sourceIdentity, Str::lower($format), $formatId, $processing], JSON_THROW_ON_ERROR));
    }

    public function requestFingerprint(string $reuseFingerprint, ?int $userId): string
    {
        return hash('sha256', implode('|', [$userId ?: 'guest', $reuseFingerprint]));
    }

    public function enabled(): bool
    {
        return ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_reuse_enabled')->value('value') !== '0';
    }

    public function duplicatePreventionEnabled(): bool
    {
        return ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_duplicate_processing_enabled')->value('value') !== '0';
    }

    public function sharedReuseEnabled(): bool
    {
        return ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_shared_reuse_enabled')->value('value') !== '0';
    }

    public function validateFiles(): bool
    {
        return ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_cache_validate_files')->value('value') !== '0';
    }

    public function urlVariationsEnabled(): bool
    {
        return ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_reuse_url_variations')->value('value') !== '0';
    }

    public function isReusable(DownloadJob $download): bool
    {
        if ($download->status !== 'completed' || $download->isModerationBlocked() || $download->file_expires_at?->isPast()) {
            return false;
        }
        if (! $download->file_path) {
            return data_get($download->metadata, 'engine_result.validated') === true
                && data_get($download->metadata, 'media_validated') === true;
        }

        $disk = Storage::disk('local');
        if (! $disk->exists($download->file_path)) {
            $this->invalidate($download, 'The cached file is missing.');

            return false;
        }

        if (! $this->media->isValid($disk->path($download->file_path), (string) $download->format, $download->file_size ? (int) $download->file_size : null)) {
            $this->invalidate($download, 'The cached file failed media validation.');

            return false;
        }

        return ! $download->file_size || (int) $disk->size($download->file_path) === (int) $download->file_size;
    }

    /** @param array<string, mixed> $metadata */
    public function canShare(array $metadata): bool
    {
        return ($metadata['reuse_allowed'] ?? true)
            && ! ($metadata['is_private'] ?? false)
            && ! ($metadata['requires_authentication'] ?? false)
            && ! ($metadata['drm_protected'] ?? false)
            && ! in_array(Str::lower((string) ($metadata['availability'] ?? 'public')), ['private', 'login', 'restricted'], true);
    }

    public function record(string $type, ?DownloadJob $download = null, ?int $responseTime = null): void
    {
        if (! Schema::hasTable('download_performance_events')) {
            return;
        }

        DownloadPerformanceEvent::create(['download_job_id' => $download?->id, 'user_id' => $download?->user_id, 'event_type' => $type, 'response_time_ms' => $responseTime, 'bytes' => $download?->file_size]);
    }

    private function invalidate(DownloadJob $download, string $message): void
    {
        $download->update([
            'status' => 'expired',
            'expired_at' => now(),
            'error_message' => $message,
            'request_fingerprint' => null,
        ]);
    }
}
