<?php

namespace App\Services;

use App\Models\DownloadPerformanceEvent;
use App\Models\SiteSetting;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class VideoMetadataCache
{
    private ?bool $cachedEnabled = null;

    private ?int $cachedLifetime = null;

    public function __construct(private readonly VideoUrlNormalizer $urls) {}

    /** @return array{metadata: array<string, mixed>, hit: bool} */
    public function remember(string $url, Closure $resolver): array
    {
        if (! $this->enabled()) {
            return ['metadata' => $resolver(), 'hit' => false];
        }

        $key = $this->key($url);
        $startedAt = microtime(true);
        $hit = Cache::has($key);
        $metadata = Cache::lock($key.':lock', 10)->block(5, function () use ($key, $resolver, &$hit): array {
            $hit = $hit || Cache::has($key);

            return Cache::remember($key, now()->addMinutes($this->lifetime()), fn (): array => $resolver());
        });
        $this->record($hit ? 'metadata_hit' : 'metadata_miss', (int) round((microtime(true) - $startedAt) * 1000));

        return ['metadata' => $metadata, 'hit' => $hit];
    }

    public function key(string $url): string
    {
        return 'video-metadata:v3:'.hash('sha256', $this->urls->sourceIdentity($url));
    }

    /**
     * Store already validated metadata under its canonical source identity.
     *
     * Playlist analysis produces validated item metadata as part of the same
     * request. Keeping those item records lets the subsequent download start
     * reuse the analysis instead of extracting the selected video again.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function store(string $url, array $metadata): void
    {
        if (! $this->enabled()) {
            return;
        }

        Cache::put($this->key($url), $metadata, now()->addMinutes($this->lifetime()));
    }

    public function enabled(): bool
    {
        if ($this->cachedEnabled !== null) {
            return $this->cachedEnabled;
        }

        return $this->cachedEnabled = ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_metadata_cache_enabled')->value('value') !== '0';
    }

    public function lifetime(): int
    {
        if ($this->cachedLifetime !== null) {
            return $this->cachedLifetime;
        }

        return $this->cachedLifetime = max(1, (int) (Schema::hasTable('site_settings') ? (SiteSetting::query()->where('key', 'download_metadata_cache_lifetime')->value('value') ?: 5) : 5));
    }

    private function record(string $type, int $responseTime): void
    {
        if (! Schema::hasTable('download_performance_events')) {
            return;
        }

        DownloadPerformanceEvent::create(['event_type' => $type, 'response_time_ms' => $responseTime]);
    }
}
