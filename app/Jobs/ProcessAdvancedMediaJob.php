<?php

namespace App\Jobs;

use App\Exceptions\VideoAnalysisException;
use App\Models\AdvancedMediaJob as AdvancedMediaJobModel;
use App\Models\AdvancedMediaUsage;
use App\Services\AdvancedMediaProbeService;
use App\Services\AdvancedMediaProcessor;
use App\Services\AdvancedMediaSourceService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ProcessAdvancedMediaJob implements ShouldQueue
{
    use InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout;

    public function __construct(public int $advancedMediaJobId)
    {
        $this->onQueue('media-tools');
        $this->timeout = (int) config('advanced_media.ffmpeg_timeout', 3600);
    }

    public function handle(AdvancedMediaProcessor $processor, AdvancedMediaSourceService $sources, AdvancedMediaProbeService $probe): void
    {
        $job = AdvancedMediaJobModel::query()->with('tool')->findOrFail($this->advancedMediaJobId);
        if ($job->status === 'cancelled') {
            return;
        }
        $job->update(['status' => 'processing', 'stage' => 'analyzing', 'progress' => 1, 'progress_metadata' => ['stage' => 'analyzing', 'queue_wait_ms' => $job->created_at ? max(0, now()->diffInMilliseconds($job->created_at)) : null], 'started_at' => now()]);
        $job->logs()->create(['level' => 'info', 'stage' => 'starting', 'message' => 'Advanced media processing started.']);

        try {
            $job = $this->prepareInput($job, $sources, $probe);
            $result = $processor->process($job, function (float $progress, string $stage, array $metrics = []) use ($job): void {
                if ($job->fresh()?->status === 'cancelled') {
                    throw new \RuntimeException('The media job was cancelled.');
                }
                $current = $job->fresh();
                $startedAt = $current?->started_at;
                $payload = array_filter([
                    'stage' => $stage,
                    'downloaded_bytes' => $metrics['downloaded_bytes'] ?? null,
                    'total_bytes' => $metrics['total_bytes'] ?? null,
                    'speed_bytes' => $metrics['speed_bytes'] ?? null,
                    'eta_seconds' => $metrics['eta_seconds'] ?? null,
                    'processing_speed' => $metrics['processing_speed'] ?? null,
                    'queue_wait_ms' => $metrics['queue_wait_ms'] ?? null,
                    'source_retrieval_ms' => $metrics['source_retrieval_ms'] ?? null,
                    'ffprobe_ms' => $metrics['ffprobe_ms'] ?? null,
                    'ffmpeg_ms' => $metrics['ffmpeg_ms'] ?? null,
                    'elapsed_seconds' => $startedAt ? max(0, now()->diffInSeconds($startedAt)) : null,
                ], static fn (mixed $value): bool => $value !== null);
                $payload = array_merge((array) $current?->progress_metadata, $payload);
                $job->update(['progress' => min(99, max((float) ($current?->progress ?? 0), round($progress, 2))), 'stage' => $stage, 'progress_metadata' => $payload]);
            });
            $job->update(['status' => 'completed', 'progress' => 100, 'stage' => 'ready', 'progress_metadata' => array_merge((array) $job->fresh()?->progress_metadata, ['stage' => 'ready', 'elapsed_seconds' => $job->started_at ? max(0, now()->diffInSeconds($job->started_at)) : null]), 'output_path' => $result['path'] ?: null, 'output_metadata' => $result['metadata'], 'file_size' => $result['path'] ? Storage::disk('local')->size($result['path']) : null, 'duration_seconds' => $job->duration_seconds ?: (int) round((float) data_get($result['metadata'], 'duration', 0)), 'completed_at' => now(), 'expires_at' => now()->addHours((int) config('advanced_media.retention_hours', 24))]);
            $job->logs()->create(['level' => 'info', 'stage' => 'completed', 'message' => 'Advanced media processing completed.']);
            try {
                $usage = AdvancedMediaUsage::query()->firstOrCreate(['user_id' => $job->user_id, 'advanced_media_tool_id' => $job->advanced_media_tool_id, 'usage_date' => today()]);
                $usage->increment('job_count');
                if ($job->file_size) {
                    $usage->increment('processed_bytes', $job->file_size);
                }
            } catch (Throwable $exception) {
                Log::warning('Advanced media usage accounting failed after successful processing.', [
                    'job_id' => $job->id,
                    'tool' => $job->tool?->slug,
                    'message' => $exception->getMessage(),
                ]);
            }
        } catch (Throwable $exception) {
            if ($job->fresh()?->status === 'cancelled') {
                return;
            }
            $message = trim((string) $exception->getMessage());
            $message = $message !== '' ? mb_substr($message, 0, 500) : 'The media could not be processed. Please check the file and settings.';
            $errorCode = $exception instanceof VideoAnalysisException && $exception->errorCode
                ? $exception->errorCode
                : 'processing_failed';
            $job->update(['status' => 'failed', 'stage' => 'failed', 'progress' => min(99, (float) $job->fresh()->progress), 'error_code' => $errorCode, 'error_message' => $message]);
            $context = ['exception' => $exception::class, 'trace' => mb_substr($exception->getTraceAsString(), 0, 4000)];
            $job->logs()->create(['level' => 'error', 'stage' => 'failed', 'message' => $message, 'context' => $context]);
            Log::error('Advanced media processing failed.', ['job_id' => $job->id, 'tool' => $job->tool?->slug, 'message' => $message, ...$context]);
            report($exception);
            throw $exception;
        } finally {
            if ($job->input_path && Storage::disk('local')->exists($job->input_path)) {
                Storage::disk('local')->delete($job->input_path);
            }
            $subtitlePath = data_get($job->settings, 'subtitle_path');
            if (is_string($subtitlePath) && Storage::disk('local')->exists($subtitlePath)) {
                Storage::disk('local')->delete($subtitlePath);
            }
        }
    }

    public function failed(Throwable $exception): void
    {
        $job = AdvancedMediaJobModel::query()->with('tool')->find($this->advancedMediaJobId);
        if (! $job || in_array($job->status, ['completed', 'cancelled'], true)) {
            return;
        }

        $message = trim((string) $exception->getMessage());
        $message = $message !== '' ? mb_substr($message, 0, 500) : 'The media processing job stopped unexpectedly.';
        $job->update([
            'status' => 'failed',
            'stage' => 'failed',
            'progress' => min(99, (float) $job->progress),
            'error_code' => 'queue_failed',
            'error_message' => $message,
        ]);
        $job->logs()->create([
            'level' => 'error',
            'stage' => 'failed',
            'message' => $message,
            'context' => ['exception' => $exception::class, 'trace' => mb_substr($exception->getTraceAsString(), 0, 4000)],
        ]);
        Log::error('Advanced media queue job failed outside the processing handler.', [
            'job_id' => $job->id,
            'tool' => $job->tool?->slug,
            'message' => $message,
            'exception' => $exception::class,
        ]);
    }

    private function prepareInput(AdvancedMediaJobModel $job, AdvancedMediaSourceService $sources, AdvancedMediaProbeService $probe): AdvancedMediaJobModel
    {
        $settings = is_array($job->settings) ? $job->settings : [];
        $sourceUrl = trim((string) ($settings['source_url'] ?? ''));
        $startedAt = $job->started_at;

        if ($sourceUrl !== '') {
            $this->updateProgress($job, 5, 'retrieving', $startedAt);
            $retrievalStarted = microtime(true);
            $source = $sources->acquire($sourceUrl, $job->tool, (int) ($settings['source_max_bytes'] ?? config('advanced_media.max_upload_bytes', 1073741824)), function (float $progress, string $stage, array $metrics = []) use ($job, $startedAt): void {
                $this->updateProgress($job, min(35, 5 + ($progress * .3)), $stage === 'downloading' ? 'retrieving' : $stage, $startedAt, $metrics);
            });
            $this->updateProgress($job, 35, 'retrieving', $startedAt, ['source_retrieval_ms' => (int) round((microtime(true) - $retrievalStarted) * 1000)]);
            $job->update([
                'input_path' => $source['path'],
                'input_format' => $source['extension'],
                'original_filename' => $source['original_filename'],
                'input_metadata' => $source['metadata'],
                'duration_seconds' => (int) round((float) ($source['metadata']['duration'] ?? 0)),
            ]);
            $job = $job->fresh('tool') ?? $job;
        } elseif ($job->input_path && Storage::disk('local')->exists($job->input_path)) {
            $this->updateProgress($job, 5, 'analyzing', $startedAt);
            $probeStarted = microtime(true);
            $metadata = $job->input_metadata ?: $probe->probe(Storage::disk('local')->path($job->input_path));
            $probeDuration = (int) round((microtime(true) - $probeStarted) * 1000);
            $job->update(['input_metadata' => $metadata, 'duration_seconds' => (int) round((float) ($metadata['duration'] ?? 0))]);
            $this->updateProgress($job, 12, 'analyzing', $startedAt, ['ffprobe_ms' => $probeDuration]);
        }

        if (! $job->input_path || ! Storage::disk('local')->exists($job->input_path)) {
            throw new \RuntimeException('The media input is no longer available.');
        }

        $this->updateProgress($job, 15, 'analyzing', $startedAt);

        return $job->fresh('tool') ?? $job;
    }

    /** @param array<string, mixed> $metrics */
    private function updateProgress(AdvancedMediaJobModel $job, float $progress, string $stage, mixed $startedAt, array $metrics = []): void
    {
        $payload = array_filter([
            'stage' => $stage,
            'downloaded_bytes' => $metrics['downloaded_bytes'] ?? null,
            'total_bytes' => $metrics['total_bytes'] ?? null,
            'speed_bytes' => $metrics['speed_bytes'] ?? null,
            'eta_seconds' => $metrics['eta_seconds'] ?? null,
            'elapsed_seconds' => $startedAt ? max(0, now()->diffInSeconds($startedAt)) : null,
        ], static fn (mixed $value): bool => $value !== null);
        $job->update(['progress' => min(99, max((float) $job->progress, round($progress, 2))), 'stage' => $stage, 'progress_metadata' => array_merge((array) $job->progress_metadata, $payload, $metrics)]);
    }
}
