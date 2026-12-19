<?php

namespace App\Jobs;

use App\Exceptions\VideoAnalysisException;
use App\Models\AdvancedMediaBatch;
use App\Models\AdvancedMediaBatchItem;
use App\Models\DownloadJob as DownloadRecord;
use App\Models\SiteSetting;
use App\Services\DownloadEngineConfigurationService;
use App\Services\DownloadEntitlementService;
use App\Services\DownloadErrorPresenter;
use App\Services\DownloadProviderManager;
use App\Services\MediaValidationService;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

class ProcessDownloadJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public int $timeout = 3600;

    public int $uniqueFor = 3600;

    public function __construct(public DownloadRecord $download)
    {
        $this->tries = (int) config('download_engine.retry_limit', 2) + 1;
        $configuredTimeout = (int) app(DownloadEngineConfigurationService::class)->current()['timeout'];
        $globalTimeout = max(
            1,
            (int) (SiteSetting::query()->where('key', 'processing_timeout')->value('value') ?? 3600),
            $configuredTimeout,
        ) + 60;
        $planTimeout = app(DownloadEntitlementService::class)->processingTimeoutSeconds($download->user);
        $this->timeout = $planTimeout ? min($globalTimeout, $planTimeout) : $globalTimeout;
        $this->onQueue('downloads');
    }

    public function backoff(): array
    {
        return [10, 30, 60];
    }

    public function uniqueId(): string
    {
        return (string) ($this->download->reuse_fingerprint ?: $this->download->id);
    }

    public function handle(DownloadProviderManager $providers, DownloadEntitlementService $entitlements, MediaValidationService $media): void
    {
        $download = DownloadRecord::query()->find($this->download->id);
        if (! $download || in_array($download->status, ['completed', 'cancelled', 'expired'], true)) {
            return;
        }

        $retentionMinutes = $download->user_id
            ? $entitlements->fileRetentionMinutes($download->user)
            : null;
        $configuredRetention = (int) SiteSetting::query()->where('key', 'download_processed_file_retention')->value('value');

        $metadata = $download->metadata ?? [];
        $metadata['processing'] = array_merge((array) ($metadata['processing'] ?? []), ['stage' => 'Preparing download', 'processing_timeout_seconds' => $this->timeout, 'updated_at' => now()->toIso8601String()]);

        $download->update([
            'status' => 'analyzing',
            'analyzing_at' => now(),
            'processing_started_at' => $download->processing_started_at ?: now(),
            'retry_attempts' => $this->job?->attempts() ?? $download->retry_attempts,
            'last_heartbeat_at' => now(),
            'metadata' => $metadata,
        ]);

        $resourceLimits = $entitlements->processingResourceLimits($download->user);
        if ($resourceLimits['memory_mb'] || $resourceLimits['cpu_percent']) {
            $metadata = $download->metadata ?? [];
            $metadata['processing']['resource_limits'] = $resourceLimits;
            $download->update(['metadata' => $metadata]);
        }

        $startedAt = now();
        $result = $providers->download($download, function (float $progress, string $state, array $event = []) use ($download): void {
            $current = DownloadRecord::query()->find($download->id);
            if (! $current || $current->status === 'cancelled') {
                throw new RuntimeException('The download was cancelled.');
            }

            $rawProgress = min(100, max(0, $progress));
            $stageProgress = match ($state) {
                'downloading' => min(90, $rawProgress * 0.9),
                'processing' => 90 + min(9, $rawProgress * 0.09),
                default => (float) $current->progress,
            };
            $attributes = [
                'progress' => max((float) $current->progress, min(99, $stageProgress)),
                'last_heartbeat_at' => now(),
            ];
            if ($state === 'downloading') {
                $attributes['status'] = 'downloading';
                $attributes['downloading_at'] = $download->downloading_at ?: now();
            } elseif ($state === 'processing') {
                $attributes['status'] = 'processing';
                $attributes['processing_at'] = $download->processing_at ?: now();
            }
            $metadata = $download->metadata ?? [];
            $metadata['processing'] = array_merge((array) ($metadata['processing'] ?? []), [
                'stage' => $this->stageLabel($state),
                'downloaded_bytes' => $event['downloaded_bytes'] ?? data_get($metadata, 'processing.downloaded_bytes'),
                'total_bytes' => $event['total_bytes'] ?? data_get($metadata, 'processing.total_bytes'),
                'speed_bytes' => $event['speed_bytes'] ?? data_get($metadata, 'processing.speed_bytes'),
                'eta_seconds' => $event['eta_seconds'] ?? data_get($metadata, 'processing.eta_seconds'),
                'elapsed_seconds' => $event['elapsed_seconds'] ?? data_get($metadata, 'processing.elapsed_seconds'),
                'average_speed_bytes' => $event['average_speed_bytes'] ?? data_get($metadata, 'processing.average_speed_bytes'),
                'updated_at' => now()->toIso8601String(),
            ]);
            $attributes['metadata'] = $metadata;
            $download->update($attributes);
            $this->syncBatchItem($download, (float) $attributes['progress'], (string) ($attributes['status'] ?? 'processing'));
        });

        $download->refresh();
        if ($download->status === 'cancelled') {
            if (($result['path'] ?? null) && Storage::disk('local')->exists((string) $result['path'])) {
                Storage::disk('local')->delete((string) $result['path']);
            }

            return;
        }

        $filePath = $result['path'] ?? null;
        $validatedMedia = is_array($result['media'] ?? null) ? $result['media'] : null;
        if ($filePath) {
            $disk = Storage::disk('local');
            if (! $disk->exists($filePath)) {
                throw new RuntimeException('The download completed without producing a stored file.');
            }

            $validatedMedia = $media->validate(
                $disk->path($filePath),
                (string) $download->format,
                (int) ($result['filesize'] ?? 0),
                (string) $download->format === 'mp3' ? (int) data_get($download->metadata, 'processing.audio_bitrate', 0) : null,
            );
        } elseif (($result['validated'] ?? false) !== true) {
            throw new RuntimeException('The remote download engine did not validate the completed media.');
        }

        $processing = is_array(data_get($download->metadata, 'processing')) ? data_get($download->metadata, 'processing') : [];
        if (is_array($validatedMedia)) {
            $media->assertResolution($validatedMedia, $processing);
        }

        $outputLimit = $download->user_id ? $entitlements->outputSizeLimit($download->user) : null;
        if ($outputLimit && (int) ($result['filesize'] ?? 0) > $outputLimit) {
            if ($filePath) {
                Storage::disk('local')->delete($filePath);
            }
            throw new RuntimeException('The processed file exceeds the output size allowed by the subscription.');
        }

        $download->update([
            'status' => 'completed',
            'progress' => 100,
            'file_size' => $result['filesize'] ?? null,
            'file_path' => $result['path'] ?? $download->file_path,
            'engine_provider_id' => $result['provider_id'] ?? $download->engine_provider_id,
            'completed_at' => now(),
            'processing_duration_ms' => (int) ($result['processing_duration_ms'] ?? $startedAt->diffInMilliseconds(now())),
            'file_expires_at' => now()->addMinutes($retentionMinutes ?: ($configuredRetention > 0 ? $configuredRetention : (int) config('download_engine.file_expiration', 60))),
            'last_heartbeat_at' => now(),
            'request_fingerprint' => null,
            'metadata' => array_merge($download->metadata ?? [], [
                'engine_result' => $result,
                'media_validated' => true,
                'processing' => array_merge((array) data_get($download->metadata, 'processing'), [
                    'stage' => 'Completed',
                    'elapsed_seconds' => $result['elapsed_seconds'] ?? data_get($download->metadata, 'processing.elapsed_seconds'),
                    'average_speed_bytes' => $result['average_speed_bytes'] ?? data_get($download->metadata, 'processing.average_speed_bytes'),
                ]),
            ]),
        ]);
        $this->syncBatchItem($download, 100, 'completed');
    }

    public function failed(?Throwable $exception): void
    {
        $download = DownloadRecord::query()->find($this->download->id);
        if (! $download || in_array($download->status, ['completed', 'cancelled', 'expired'], true)) {
            return;
        }

        $rawMessage = $exception?->getMessage() ?: 'The download failed after the retry limit was reached.';
        $explicitCode = $exception instanceof VideoAnalysisException ? $exception->errorCode : null;
        $error = app(DownloadErrorPresenter::class)->present($rawMessage, 'download', $explicitCode);
        $metadata = $download->metadata ?? [];
        $metadata['error'] = $error;
        $metadata['failure'] = [
            'job_id' => $download->id,
            'platform' => $download->source_platform,
            'source_url' => $download->url,
            'requested_format' => $download->format,
            'requested_quality' => $download->quality,
            'estimated_filesize' => data_get($metadata, 'processing.estimated_filesize'),
            'processing_duration_ms' => $download->processing_duration_ms,
            'engine_provider' => $download->engine_provider_id,
            'error_code' => $error['code'],
            'error_message' => $rawMessage,
            'retry_count' => $this->tries,
            'failed_at' => now()->toIso8601String(),
        ];
        $metadata['processing_logs'][] = [
            'status' => 'failed',
            'result' => 'failed',
            'error_code' => $error['code'],
            'message' => $error['description'],
            'started_at' => now()->toIso8601String(),
        ];

        $download->update([
            'status' => 'failed',
            'error_message' => $error['description'],
            'retry_attempts' => $this->tries,
            'last_heartbeat_at' => now(),
            'request_fingerprint' => null,
            'metadata' => $metadata,
        ]);
        $this->syncBatchItem($download, (float) $download->progress, 'failed', $error['description']);
    }

    private function syncBatchItem(DownloadRecord $download, float $progress, string $status, ?string $error = null): void
    {
        $itemId = data_get($download->metadata, 'advanced_batch_item_id');
        if (! $itemId) {
            return;
        }

        $item = AdvancedMediaBatchItem::query()->find($itemId);
        if (! $item) {
            return;
        }

        $item->update(['status' => in_array($status, ['downloading', 'processing'], true) ? 'processing' : $status, 'progress' => min(100, max(0, $progress)), 'error_message' => $error]);
        $batch = AdvancedMediaBatch::query()->find($item->advanced_media_batch_id);
        if (! $batch) {
            return;
        }

        $items = $batch->items()->whereNotIn('status', ['removed'])->get();
        $completed = $items->where('status', 'completed')->count();
        $failed = $items->where('status', 'failed')->count();
        $batch->update(['status' => $completed === $items->count() ? 'completed' : ($items->whereIn('status', ['queued', 'processing'])->isNotEmpty() ? 'processing' : 'partial'), 'completed_items' => $completed, 'failed_items' => $failed, 'progress' => round((float) $items->avg(fn (AdvancedMediaBatchItem $entry): float => (float) $entry->progress), 2)]);
    }

    private function stageLabel(string $state): string
    {
        return match ($state) {
            'analyzing' => 'Preparing download',
            'downloading' => 'Retrieving video',
            'processing' => 'Finalizing download',
            default => ucfirst($state),
        };
    }
}
