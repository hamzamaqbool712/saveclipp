<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use App\Jobs\ProcessDownloadJob;
use App\Models\AdvancedMediaBatch;
use App\Models\AdvancedMediaBatchItem;
use App\Models\AdvancedMediaTool;
use App\Models\DownloadJob;
use App\Models\SupportedSite;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use RuntimeException;

class AdvancedMediaBatchService
{
    public function __construct(
        private readonly DownloadProviderManager $providers,
        private readonly VideoUrlNormalizer $urls,
        private readonly UrlSafetyService $urlSafety,
        private readonly ContentRestrictionService $restrictions,
        private readonly VideoMetadataCache $metadataCache,
        private readonly DownloadEntitlementService $entitlements,
        private readonly DownloadReuseService $reuse,
        private readonly AdvancedMediaToolService $mediaTools,
    ) {}

    /** @return array{batch: AdvancedMediaBatch, items: array<int, array<string, mixed>>} */
    public function analyze(string $rawUrls, ?UploadedFile $import, AdvancedMediaTool $tool, ?User $user): array
    {
        $urls = $this->parseUrls($rawUrls, $import);
        if ($urls === []) {
            throw new RuntimeException('Add at least one public video URL.');
        }

        $batch = AdvancedMediaBatch::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $user?->id, 'status' => 'analyzing', 'total_items' => count($urls)]);
        foreach ($urls as $sourceUrl) {
            $normalized = $this->urls->normalize($sourceUrl);
            $item = $batch->items()->create(['source_url' => $sourceUrl, 'normalized_url' => $normalized, 'fingerprint' => hash('sha256', $normalized), 'status' => 'analyzing']);
            try {
                $site = $this->site($normalized);
                $this->restrictions->assertAllowed($normalized, isSupported: $site !== null);
                if (! $site) {
                    throw new VideoAnalysisException('This platform is not supported.', 'unsupported_platform');
                }
                $this->urlSafety->validate($normalized);
                $metadata = $this->metadataCache->remember($normalized, fn (): array => $this->providers->analyze($normalized, $site))['metadata'];
                $this->restrictions->assertAllowed($normalized, $metadata, true);
                $item->update(['platform' => (string) ($metadata['platform'] ?? $site->name), 'title' => $metadata['title'] ?? null, 'thumbnail_url' => $metadata['thumbnail'] ?? null, 'duration' => (int) ($metadata['duration'] ?? 0), 'metadata' => $metadata, 'status' => 'ready', 'progress' => 0]);
            } catch (\Throwable $exception) {
                $item->update(['platform' => $this->site($normalized)?->name, 'status' => 'failed', 'error_message' => $exception instanceof VideoAnalysisException ? $exception->getMessage() : 'Unable to analyze this URL.']);
            }
        }
        $this->refreshBatch($batch);

        return ['batch' => $batch->fresh(), 'items' => $batch->items()->get()->map(fn (AdvancedMediaBatchItem $item): array => $this->itemPayload($item, $user))->all()];
    }

    /** @param list<int> $itemIds @param array<string, mixed> $commonSettings */
    public function start(AdvancedMediaBatch $batch, array $itemIds, array $commonSettings, ?User $user): array
    {
        $this->assertOwner($batch, $user);
        $jobs = [];
        foreach ($batch->items()->whereIn('id', $itemIds)->where('status', 'ready')->get() as $item) {
            $metadata = $item->metadata ?: [];
            $itemSettings = is_array($commonSettings['items'][$item->id] ?? null) ? $commonSettings['items'][$item->id] : [];
            $format = strtolower((string) ($itemSettings['format'] ?? $commonSettings['format'] ?? 'mp4'));
            $formatId = (string) ($itemSettings['format_id'] ?? $this->defaultOption($metadata, $format)['value'] ?? '');
            $available = $format === 'mp3' ? ($metadata['audio_options'] ?? []) : ($metadata['video_options'] ?? []);
            $selected = collect($available)->first(fn (mixed $option): bool => is_array($option) && (string) ($option['value'] ?? '') === $formatId);
            if (! is_array($selected)) {
                $item->update(['status' => 'failed', 'error_message' => 'The selected format is no longer available. Analyze the URL again.']);

                continue;
            }
            $this->assertDownloadAllowed($item, $metadata, $selected, $format, $user);
            $job = $this->queueItem($batch, $item, $metadata, $format, $formatId, $selected, $commonSettings, $user);
            $jobs[] = $job;
        }
        $batch->update(['status' => $jobs === [] ? 'failed' : 'queued', 'common_settings' => $commonSettings, 'started_at' => now()]);

        return $jobs;
    }

    /** @return array<string, mixed> */
    public function itemPayload(AdvancedMediaBatchItem $item, ?User $user = null): array
    {
        $item->loadMissing('downloadJob');
        $download = $item->downloadJob;
        if ($download && data_get($download->metadata, 'shared_job_id')) {
            $download = DownloadJob::query()->find((int) data_get($download->metadata, 'shared_job_id')) ?: $download;
        }
        if ($download && $item->status !== $download->status && in_array($download->status, ['queued', 'downloading', 'processing', 'completed', 'failed', 'cancelled'], true)) {
            $item->update(['status' => match ($download->status) {
                'downloading', 'processing' => 'processing', 'queued' => 'queued', default => $download->status
            }, 'progress' => (float) $download->progress, 'error_message' => $download->error_message]);
            $item->refresh();
        }
        $metadata = $item->metadata ?: [];

        return ['id' => $item->id, 'url' => $item->source_url, 'platform' => $item->platform, 'title' => $item->title, 'thumbnail' => $item->thumbnail_url, 'duration' => $item->duration, 'status' => $item->status, 'progress' => (float) $item->progress, 'error' => $item->error_message, 'video_options' => $this->entitlements->decorateVideoOptions($metadata['video_options'] ?? [], $user), 'audio_options' => $this->entitlements->decorateAudioOptions($metadata['audio_options'] ?? [], $user), 'job_id' => $item->download_job_id];
    }

    public function assertOwner(AdvancedMediaBatch $batch, ?User $user): void
    {
        abort_unless($batch->user_id === null ? session()->has('advanced_media_batch_'.$batch->uuid) : (int) $batch->user_id === (int) $user?->id, 403);
    }

    public function refreshBatch(AdvancedMediaBatch $batch): void
    {
        $items = $batch->items()->whereNotIn('status', ['removed'])->get();
        $completed = $items->where('status', 'completed')->count();
        $failed = $items->where('status', 'failed')->count();
        $progress = $items->isEmpty() ? 0 : $items->avg(fn (AdvancedMediaBatchItem $item): float => (float) $item->progress);
        $status = $completed === $items->count() && $items->count() > 0 ? 'completed' : ($failed === $items->count() && $items->count() > 0 ? 'failed' : ($items->whereIn('status', ['queued', 'processing'])->isNotEmpty() ? 'processing' : ($items->where('status', 'ready')->isNotEmpty() ? 'ready' : 'partial')));
        $batch->update(['status' => $status, 'completed_items' => $completed, 'failed_items' => $failed, 'progress' => round((float) $progress, 2), 'completed_at' => in_array($status, ['completed', 'failed'], true) ? now() : null]);
    }

    /** @return list<string> */
    private function parseUrls(string $rawUrls, ?UploadedFile $import): array
    {
        $contents = trim($rawUrls);
        if ($import) {
            $contents .= "\n".trim((string) file_get_contents($import->getRealPath()));
        }
        $values = preg_split('/[\r\n,;]+/', $contents) ?: [];
        $result = [];
        foreach ($values as $value) {
            $value = trim((string) $value, " \t\"'");
            if ($value !== '' && filter_var($value, FILTER_VALIDATE_URL)) {
                $result[$this->urls->normalize($value)] = $this->urls->normalize($value);
            }
        }

        return array_values(array_slice($result, 0, 50));
    }

    /** @param array<string, mixed> $metadata @return array<string, mixed> */
    private function defaultOption(array $metadata, string $format): array
    {
        $options = $format === 'mp3' ? ($metadata['audio_options'] ?? []) : ($metadata['video_options'] ?? []);

        return is_array($options) && is_array($options[0] ?? null) ? $options[0] : [];
    }

    /** @param array<string, mixed> $metadata @param array<string, mixed> $selected */
    private function assertDownloadAllowed(AdvancedMediaBatchItem $item, array $metadata, array $selected, string $format, ?User $user): void
    {
        $formatAccess = $this->entitlements->resolve('format.'.$format, $user);
        abort_unless($formatAccess['allowed'], 403, (string) $formatAccess['upgrade_message']);
        $optionKey = $this->entitlements->optionFeatureKey($format, $selected);
        if ($optionKey) {
            $access = $this->entitlements->resolve($optionKey, $user);
            abort_unless($access['allowed'], 403, (string) $access['upgrade_message']);
        }
        $active = $user ? DownloadJob::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->count() : 0;
        if ($user) {
            abort_if($this->entitlements->downloadLimitError($user, $metadata, $selected, $active), 429, 'Your subscription queue is currently at capacity.');
        }
        $this->urlSafety->validate($item->normalized_url);
        $this->restrictions->assertAllowed($item->normalized_url, $metadata, true);
    }

    /** @param array<string, mixed> $metadata @param array<string, mixed> $selected @param array<string, mixed> $settings */
    private function queueItem(AdvancedMediaBatch $batch, AdvancedMediaBatchItem $item, array $metadata, string $format, string $formatId, array $selected, array $settings, ?User $user): DownloadJob
    {
        $reuseFingerprint = $this->reuse->fingerprint($item->normalized_url, $format, $formatId, $selected);
        $existing = DownloadJob::query()->where('reuse_fingerprint', $reuseFingerprint)->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->latest('id')->first();
        if ($existing) {
            $job = (int) $existing->user_id === (int) $user?->id ? $existing : $this->sharedJob($existing, $user, $item, $reuseFingerprint);
            $item->update(['download_job_id' => $job->id, 'selected_format' => $format, 'selected_format_id' => $formatId, 'selected_quality' => $selected['label'] ?? null, 'status' => $job->status === 'queued' ? 'queued' : 'processing']);

            return $job;
        }
        $reusable = DownloadJob::query()->where('reuse_fingerprint', $reuseFingerprint)->where('status', 'completed')->latest('id')->first();
        if ($reusable && $this->reuse->isReusable($reusable)) {
            $job = (int) $reusable->user_id === (int) $user?->id ? $reusable : $this->sharedJob($reusable, $user, $item, $reuseFingerprint);
            $item->update(['download_job_id' => $job->id, 'selected_format' => $format, 'selected_format_id' => $formatId, 'selected_quality' => $selected['label'] ?? null, 'status' => 'completed', 'progress' => 100]);

            return $job;
        }
        $devicePreset = $format === 'mp3' ? null : $this->mediaTools->presets($user)->firstWhere('slug', (string) ($settings['device_preset'] ?? ''));
        $deviceSettings = is_array($devicePreset?->settings) ? $devicePreset->settings : [];
        $processing = ['source_format_id' => (string) ($selected['source_format_id'] ?? $formatId), 'resolution_identifier' => $selected['resolution_identifier'] ?? null, 'target_width' => (int) ($deviceSettings['width'] ?? $selected['target_width'] ?? $selected['width'] ?? 0), 'target_height' => (int) ($deviceSettings['height'] ?? $selected['target_height'] ?? $selected['height'] ?? 0), 'source_width' => (int) ($selected['source_width'] ?? $selected['width'] ?? 0), 'source_height' => (int) ($selected['source_height'] ?? $selected['height'] ?? 0), 'mode' => (string) ($deviceSettings['mode'] ?? $selected['processing_mode'] ?? 'native'), 'device_preset' => $devicePreset?->slug];
        $metadata['processing'] = $processing;
        $metadata['advanced_batch_item_id'] = $item->id;
        $job = DownloadJob::query()->create(['user_id' => $user?->id, 'engine_provider_id' => $metadata['_engine_provider_id'] ?? null, 'url' => $item->normalized_url, 'source_platform' => $item->platform, 'title' => $item->title, 'thumbnail_url' => $item->thumbnail_url, 'format' => $format, 'quality' => $selected['label'] ?? null, 'format_id' => $formatId, 'status' => 'queued', 'queued_at' => now(), 'retry_limit' => (int) config('download_engine.retry_limit', 2), 'reuse_fingerprint' => $reuseFingerprint, 'request_fingerprint' => hash('sha256', implode('|', [$user?->id ?: 'guest', $reuseFingerprint])), 'metadata' => $metadata]);
        $item->update(['download_job_id' => $job->id, 'selected_format' => $format, 'selected_format_id' => $formatId, 'selected_quality' => $selected['label'] ?? null, 'status' => 'queued']);
        ProcessDownloadJob::dispatch($job);

        return $job;
    }

    private function sharedJob(DownloadJob $source, ?User $user, AdvancedMediaBatchItem $item, string $reuseFingerprint): DownloadJob
    {
        return DownloadJob::query()->create(['user_id' => $user?->id, 'engine_provider_id' => $source->engine_provider_id, 'url' => $source->url, 'source_platform' => $source->source_platform, 'title' => $source->title, 'thumbnail_url' => $source->thumbnail_url, 'format' => $source->format, 'quality' => $source->quality, 'format_id' => $source->format_id, 'file_size' => $source->file_size, 'status' => $source->status, 'progress' => $source->progress, 'completed_at' => $source->completed_at, 'file_path' => $source->file_path, 'file_expires_at' => $source->file_expires_at, 'reuse_fingerprint' => $reuseFingerprint, 'metadata' => array_merge($source->metadata ?? [], ['shared_job_id' => $source->id, 'advanced_batch_item_id' => $item->id])]);
    }

    private function site(string $url): ?SupportedSite
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $host = preg_replace('/^www\./', '', $host) ?: $host;

        return SupportedSite::query()->where('is_enabled', true)->whereNull('archived_at')->get()->first(fn (SupportedSite $site): bool => $site->matchesHost($host));
    }
}
