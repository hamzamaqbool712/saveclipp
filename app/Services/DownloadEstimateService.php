<?php

namespace App\Services;

use App\Models\DownloadJob;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class DownloadEstimateService
{
    /**
     * Build estimates only from source metadata and completed engine history.
     * A missing value remains null instead of being replaced with a guess.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{processing_seconds: ?int, speed_bytes: ?int, samples: int, source: ?string}
     */
    public function summary(array $metadata): array
    {
        $history = $this->history((string) ($metadata['platform'] ?? ''), null);

        return [
            'processing_seconds' => $history['processing_seconds'],
            'speed_bytes' => $history['speed_bytes'],
            'samples' => $history['samples'],
            'source' => $history['samples'] > 0 ? 'completed engine history' : null,
        ];
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  array<string, mixed>  $option
     * @return array{estimated_filesize: ?int, estimated_source_filesize: ?int, estimated_processing_seconds: ?int, estimated_transfer_seconds: ?int, estimated_conversion_seconds: ?int, estimated_total_seconds: ?int, estimated_speed_bytes: ?int, estimate_samples: int}
     */
    public function option(array $metadata, array $option, string $format): array
    {
        $sourceFilesize = (int) ($option['source_filesize'] ?? $option['source_filesize_approx'] ?? $option['filesize'] ?? $option['filesize_approx'] ?? 0);
        $filesize = $sourceFilesize;
        if ($format === 'mp3') {
            $duration = (int) ($metadata['duration'] ?? 0);
            $bitrate = (int) ($option['bitrate'] ?? 0);
            // A combined source size includes video bytes, so an MP3 estimate
            // must be based on the selected output bitrate instead.
            $filesize = $duration > 0 && $bitrate > 0
                ? (int) round($duration * $bitrate * 1000 / 8)
                : ($filesize > 0 ? $filesize : 0);
        }

        $history = $this->history((string) ($metadata['platform'] ?? ''), $format);
        $transferSeconds = $sourceFilesize > 0 && $history['speed_bytes'] > 0
            ? max(1, (int) ceil($sourceFilesize / $history['speed_bytes']))
            : null;
        $conversionSeconds = $history['conversion_seconds'];
        $totalSeconds = $transferSeconds !== null || $conversionSeconds !== null
            ? ($transferSeconds ?? 0) + ($conversionSeconds ?? 0)
            : null;

        return [
            'estimated_filesize' => $filesize > 0 ? $filesize : null,
            'estimated_source_filesize' => $sourceFilesize > 0 ? $sourceFilesize : null,
            'estimated_processing_seconds' => $conversionSeconds,
            'estimated_transfer_seconds' => $transferSeconds,
            'estimated_conversion_seconds' => $conversionSeconds,
            'estimated_total_seconds' => $totalSeconds,
            'estimated_speed_bytes' => $history['speed_bytes'],
            'estimate_samples' => $history['samples'],
        ];
    }

    /**
     * @return array{processing_seconds: ?int, speed_bytes: ?int, conversion_seconds: ?int, samples: int}
     */
    private function history(string $platform, ?string $format): array
    {
        if (! Schema::hasTable('download_jobs')) {
            return ['processing_seconds' => null, 'speed_bytes' => null, 'conversion_seconds' => null, 'samples' => 0];
        }

        $query = DownloadJob::query()
            ->select(['source_platform', 'format', 'processing_duration_ms', 'file_size', 'metadata'])
            ->where('status', 'completed')
            ->whereNotNull('completed_at')
            ->where(function ($builder): void {
                $builder->whereNotNull('processing_duration_ms')->orWhereNotNull('file_size');
            })
            ->latest('completed_at')
            ->limit(100);

        $history = $query->when($platform !== '', fn ($builder) => $builder->where('source_platform', $platform))
            ->when($format !== null, fn ($builder) => $builder->where('format', $format))
            ->get();

        if ($history->isEmpty() && ($platform !== '' || $format !== null)) {
            $history = DownloadJob::query()
                ->select(['source_platform', 'format', 'processing_duration_ms', 'file_size', 'metadata'])
                ->where('status', 'completed')
                ->whereNotNull('completed_at')
                ->when($format !== null, fn ($builder) => $builder->where('format', $format))
                ->latest('completed_at')
                ->limit(100)
                ->get();
        }

        return $this->aggregate($history);
    }

    /**
     * @param  Collection<int, DownloadJob>  $history
     * @return array{processing_seconds: ?int, speed_bytes: ?int, conversion_seconds: ?int, samples: int}
     */
    private function aggregate(Collection $history): array
    {
        $durations = $history->map(fn (DownloadJob $job): int => (int) $job->processing_duration_ms)->filter(fn (int $value): bool => $value > 0);
        $speeds = $history->map(function (DownloadJob $job): int {
            $speed = (int) data_get($job->metadata, 'processing.average_speed_bytes', 0);
            $speed = $speed > 0 ? $speed : (int) data_get($job->metadata, 'processing.speed_bytes', 0);
            if ($speed > 0) {
                return $speed;
            }

            $duration = (int) $job->processing_duration_ms;
            $size = (int) $job->file_size;

            return $duration > 0 && $size > 0 ? (int) round($size / ($duration / 1000)) : 0;
        })->filter(fn (int $value): bool => $value > 0);
        $conversion = $history->map(function (DownloadJob $job): int {
            $duration = (int) $job->processing_duration_ms;
            $size = (int) $job->file_size;
            $speed = (int) data_get($job->metadata, 'processing.average_speed_bytes', 0);
            if ($speed < 1 && $duration > 0 && $size > 0) {
                $speed = (int) round($size / ($duration / 1000));
            }
            $transfer = $speed > 0 && $size > 0 ? $size / $speed : 0;

            return $duration > 0 && $transfer > 0
                ? max(0, (int) round(($duration / 1000) - $transfer))
                : 0;
        })->filter(fn (int $value): bool => $value > 0);

        return [
            'processing_seconds' => $durations->isNotEmpty() ? max(1, (int) round($durations->avg() / 1000)) : null,
            'speed_bytes' => $speeds->isNotEmpty() ? (int) round($speeds->avg()) : null,
            'conversion_seconds' => $conversion->isNotEmpty() ? max(1, (int) round($conversion->avg())) : null,
            'samples' => max($durations->count(), $speeds->count()),
        ];
    }
}
