<?php

namespace App\Services;

use App\Contracts\VideoAnalyzer;
use App\Exceptions\VideoAnalysisException;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class YtDlpVideoAnalyzer implements VideoAnalyzer
{
    public function __construct(private readonly UrlSafetyService $urlSafety, private readonly ResolutionLabelService $resolutionLabels, private readonly VideoUrlNormalizer $urls) {}

    public function analyze(string $url): array
    {
        return $this->analyzePlaylistPage($url);
    }

    /** @return array<string, mixed> */
    public function analyzePlaylistPage(string $url, int $playlistOffset = 0, int $playlistLimit = 20): array
    {
        $playlistOffset = max(0, $playlistOffset);
        $playlistLimit = max(1, min(20, $playlistLimit));
        $this->urlSafety->validate($url);
        $binary = $this->resolveExecutable((string) config('viddownloader.analysis.binary'), 'yt-dlp');

        if ($binary === null) {
            throw new VideoAnalysisException('Video analysis is not configured. Set VIDDOWNLOADER_ANALYZER_BINARY to a trusted yt-dlp executable.');
        }

        $arguments = [
            $binary,
            '--dump-single-json',
            '--skip-download',
            '--no-warnings',
            '--ignore-errors',
        ];
        $isPlaylist = $this->urls->isPlaylistUrl($url);
        $arguments[] = $isPlaylist ? '--flat-playlist' : '--no-playlist';
        if ($isPlaylist) {
            $arguments[] = '--playlist-start';
            $arguments[] = (string) ($playlistOffset + 1);
            $arguments[] = '--playlist-end';
            $arguments[] = (string) ($playlistOffset + $playlistLimit);
        }
        $arguments[] = $url;
        $timeout = $this->urls->isPlaylistUrl($url)
            ? max((int) config('viddownloader.analysis.timeout', 25), (int) config('viddownloader.analysis.playlist_timeout', 180))
            : (int) config('viddownloader.analysis.timeout', 25);
        $output = $this->runAnalysisProcess($arguments, $timeout);

        try {
            $payload = json_decode($output, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $exception) {
            report($exception);
            throw new VideoAnalysisException('The analysis service returned an unreadable response. Please try again.');
        }

        if ($this->urls->isPlaylistUrl($url) || ($payload['_type'] ?? null) === 'playlist' || ! empty($payload['entries'])) {
            $entries = is_array($payload['entries'] ?? null) ? $payload['entries'] : [];
            $items = $this->enrichPlaylistItems($this->playlistItems($payload, $url, $playlistOffset));
            $availableItem = collect($items)->first(fn (array $item): bool => ($item['availability_status'] ?? null) === 'available');
            if (! is_array($availableItem)) {
                if ($playlistOffset > 0) {
                    $metadata = $this->playlistFallbackMetadata($payload, $url);
                } else {
                    $codes = collect($items)->pluck('error_code')->filter()->unique()->values();
                    $code = $codes->count() === 1 ? $codes->first() : 'invalid_media_url';
                    $message = match ($code) {
                        'private_video' => 'This playlist only contains private videos.',
                        'restricted_video' => 'This playlist only contains restricted videos.',
                        'source_network_error' => 'The playlist source did not respond. Please try again shortly.',
                        default => 'This playlist did not contain any playable media items.',
                    };
                    throw new VideoAnalysisException($message, codeName: $code);
                }
            } else {
                $metadata = $availableItem['_metadata'] ?? null;
            }

            if (! is_array($metadata)) {
                throw new VideoAnalysisException('This playlist did not contain any playable media items.', codeName: 'invalid_media_url');
            }
            $metadata['is_playlist'] = true;
            $metadata['playlist_id'] = $this->urls->playlistId($url);
            $metadata['playlist_title'] = $this->nullableText($payload['title'] ?? null);
            $metadata['playlist_items'] = array_map(function (array $item): array {
                unset($item['_metadata']);

                return $item;
            }, $items);
            $totalCount = $this->playlistTotalCount($payload, $playlistOffset, count($items));
            $metadata['playlist_count'] = $totalCount;
            $metadata['playlist_total_count'] = $totalCount;
            $metadata['playlist_offset'] = $playlistOffset;
            $metadata['playlist_has_more'] = $playlistOffset + count($entries) < $totalCount;
            $metadata['playlist_available_count'] = collect($items)->where('availability_status', 'available')->count();

            return $metadata;
        }

        return $this->mapMetadata($payload, $url);
    }

    /** @param list<string> $arguments */
    private function runAnalysisProcess(array $arguments, int $timeout): string
    {
        for ($attempt = 0; $attempt < 2; $attempt++) {
            $process = new Process($arguments);
            $process->setTimeout($timeout);
            try {
                $process->run();
            } catch (ProcessTimedOutException $exception) {
                if ($attempt === 0) {
                    continue;
                }

                throw new VideoAnalysisException('The source timed out while the playlist or media was being analyzed.', codeName: 'processing_timeout', previous: $exception);
            }

            if ($process->isSuccessful()) {
                return $process->getOutput();
            }

            $exception = $this->processFailure($this->safeProcessError($process->getErrorOutput()));
            if ($attempt === 0 && in_array($exception->errorCode, ['processing_timeout', 'source_network_error', 'temporary_server_error'], true)) {
                continue;
            }

            report($exception);
            throw $exception;
        }

        throw new VideoAnalysisException('The analysis service could not retrieve this source.', codeName: 'temporary_server_error');
    }

    /** @return list<array<string, mixed>> */
    private function playlistItems(array $payload, string $sourceUrl, int $offset = 0): array
    {
        $host = parse_url($sourceUrl, PHP_URL_HOST) ?: 'www.youtube.com';
        $items = [];
        foreach (is_array($payload['entries'] ?? null) ? $payload['entries'] : [] as $index => $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $id = trim((string) ($entry['id'] ?? ''));
            $itemUrl = trim((string) ($entry['webpage_url'] ?? $entry['original_url'] ?? $entry['url'] ?? ''));
            if ($itemUrl !== '' && ! str_contains($itemUrl, '://') && $id !== '') {
                $itemUrl = 'https://'.$host.'/watch?v='.$id;
            }
            if ($itemUrl === '' && $id !== '' && Str::contains($host, 'youtube')) {
                $itemUrl = 'https://www.youtube.com/watch?v='.$id;
            }
            if ($itemUrl === '') {
                continue;
            }

            $items[] = [
                'index' => $offset + (int) $index + 1,
                'id' => $id,
                'title' => $this->nullableText($entry['title'] ?? null) ?: 'Playlist item '.($offset + (int) $index + 1),
                'url' => $itemUrl,
                'thumbnail' => $this->nullableText($entry['thumbnail'] ?? null),
                'duration' => is_numeric($entry['duration'] ?? null) ? (int) $entry['duration'] : null,
            ];
        }

        return array_values($items);
    }

    private function playlistTotalCount(array $payload, int $offset, int $pageSize): int
    {
        foreach (['playlist_count', 'n_entries'] as $key) {
            if (is_numeric($payload[$key] ?? null) && (int) $payload[$key] >= 0) {
                return (int) $payload[$key];
            }
        }

        return $offset + $pageSize;
    }

    /** @return array<string, mixed> */
    private function playlistFallbackMetadata(array $payload, string $sourceUrl): array
    {
        return [
            'id' => $this->urls->playlistId($sourceUrl) ?: 'playlist',
            'title' => $this->nullableText($payload['title'] ?? null),
            'thumbnail' => $this->nullableText($payload['thumbnail'] ?? null),
            'webpage_url' => $this->nullableText($payload['webpage_url'] ?? null) ?: $sourceUrl,
            'platform' => 'YouTube',
            'duration' => null,
            'duration_label' => null,
            'video_options' => [],
            'audio_options' => [],
            'subtitle_options' => [],
            'audio_available' => false,
        ];
    }

    /** @param list<array<string, mixed>> $items @return list<array<string, mixed>> */
    private function enrichPlaylistItems(array $items): array
    {
        return array_map(function (array $item): array {
            try {
                $metadata = $this->analyzePlaylistItemWithRetry((string) $item['url']);

                return array_merge($item, [
                    'title' => $metadata['title'] ?? $item['title'],
                    'thumbnail' => $metadata['thumbnail'] ?? $item['thumbnail'],
                    'duration' => $metadata['duration'] ?? $item['duration'],
                    'platform' => $metadata['platform'] ?? null,
                    'availability_status' => 'available',
                    'error_code' => null,
                    'error_message' => null,
                    'video_options' => $metadata['video_options'] ?? [],
                    'audio_options' => $metadata['audio_options'] ?? [],
                    'subtitle_options' => $metadata['subtitle_options'] ?? [],
                    'audio_available' => $metadata['audio_available'] ?? false,
                    '_metadata' => $metadata,
                ]);
            } catch (VideoAnalysisException $exception) {
                return array_merge($item, [
                    'availability_status' => 'unavailable',
                    'error_code' => $exception->errorCode ?: 'temporary_server_error',
                    'error_message' => $this->playlistItemErrorMessage($exception),
                    'video_options' => [],
                    'audio_options' => [],
                    'subtitle_options' => [],
                    'audio_available' => false,
                ]);
            }
        }, $items);
    }

    /** @return array<string, mixed> */
    private function analyzePlaylistItemWithRetry(string $url): array
    {
        $attempts = 0;
        do {
            try {
                return $this->analyze($url);
            } catch (VideoAnalysisException $exception) {
                $attempts++;
                if ($attempts >= 2 || ! in_array($exception->errorCode, ['engine_unavailable', 'source_network_error', 'source_rate_limited', 'processing_timeout', 'temporary_server_error'], true)) {
                    throw $exception;
                }
            }
        } while ($attempts < 2);

        throw new VideoAnalysisException('The playlist item could not be analyzed.', codeName: 'temporary_server_error');
    }

    private function playlistItemErrorMessage(VideoAnalysisException $exception): string
    {
        return match ($exception->errorCode) {
            'private_video' => 'Private or unavailable to this downloader.',
            'restricted_video', 'age_restricted' => 'Restricted by the source or active content rules.',
            'unsupported_platform' => 'Unsupported source.',
            'source_network_error' => 'Source timed out or did not respond.',
            'processing_timeout' => 'Analysis timed out.',
            'format_unavailable', 'invalid_media_url' => 'No compatible formats available.',
            default => 'Temporarily unavailable.',
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function mapMetadata(array $payload, string $sourceUrl): array
    {
        $formats = is_array($payload['formats'] ?? null) ? $payload['formats'] : [];
        $videoOptions = $this->videoOptions($formats);
        $audioOptions = $this->audioOptions($formats);
        if ($audioOptions === []) {
            $audioOptions = $this->audioExtractionOptions($formats);
        }
        if ($videoOptions === [] && $audioOptions === []) {
            throw new VideoAnalysisException('No downloadable formats were returned for this video.', codeName: 'format_unavailable');
        }

        $host = parse_url($sourceUrl, PHP_URL_HOST) ?: '';
        $platform = (string) ($payload['extractor_key'] ?? $payload['extractor'] ?? preg_replace('/^www\./', '', $host));

        return [
            'id' => (string) ($payload['id'] ?? ''),
            'title' => $this->nullableText($payload['title'] ?? null),
            'description' => $this->nullableText($payload['description'] ?? null),
            'thumbnail' => $this->nullableText($payload['thumbnail'] ?? null),
            'webpage_url' => (string) ($payload['webpage_url'] ?? $sourceUrl),
            'platform' => $this->humanizePlatform($platform),
            'duration' => is_numeric($payload['duration'] ?? null) ? (int) $payload['duration'] : null,
            'duration_label' => $this->durationLabel($payload['duration'] ?? null),
            'source_format' => data_get($this->highestSourceQuality($videoOptions), 'source_format'),
            'fps' => data_get($this->highestSourceQuality($videoOptions), 'fps'),
            'views' => is_numeric($payload['view_count'] ?? null) ? (int) $payload['view_count'] : null,
            'age_restricted' => (bool) ($payload['age_limit'] ?? 0) >= 18,
            'availability' => $this->nullableText($payload['availability'] ?? null),
            'is_private' => ($payload['availability'] ?? null) === 'private',
            'is_live' => ($payload['is_live'] ?? false) || ($payload['live_status'] ?? null) === 'is_live',
            'live_status' => $this->nullableText($payload['live_status'] ?? null),
            'is_playlist' => ($payload['_type'] ?? null) === 'playlist' || ! empty($payload['entries']),
            'playlist_count' => is_array($payload['entries'] ?? null) ? count($payload['entries']) : 0,
            'has_drm' => (bool) ($payload['has_drm'] ?? false),
            'is_adult' => (bool) ($payload['is_adult'] ?? false),
            'categories' => is_array($payload['categories'] ?? null) ? array_values(array_filter($payload['categories'], 'is_scalar')) : [],
            'tags' => is_array($payload['tags'] ?? null) ? array_values(array_filter($payload['tags'], 'is_scalar')) : [],
            'moderation_status' => $this->nullableText($payload['moderation_status'] ?? null),
            'video_options' => array_values($videoOptions),
            'audio_options' => array_values($audioOptions),
            'audio_available' => $this->hasAudioStream($formats),
            'subtitle_options' => $this->subtitleOptions($payload),
            'source_capabilities' => $this->sourceCapabilities($formats),
            'highest_source_quality' => $this->highestSourceQuality($videoOptions),
        ];
    }

    private function hasAudioStream(array $formats): bool
    {
        return collect($formats)->contains(fn (mixed $format): bool => is_array($format) && $this->hasAudio($format));
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function videoOptions(mixed $formats): array
    {
        $options = [];
        foreach (is_array($formats) ? $formats : [] as $format) {
            if (! is_array($format) || empty($format['format_id']) || empty($format['height'])) {
                continue;
            }

            $videoCodec = $this->codec($format, 'video');
            $extension = (string) ($format['ext'] ?? '');
            if ($videoCodec === 'none' || $extension === '') {
                continue;
            }

            $height = (int) $format['height'];
            $width = is_numeric($format['width'] ?? null) ? (int) $format['width'] : null;
            $option = [
                'value' => (string) $format['format_id'],
                'label' => $this->resolutionLabels->labelFor($height, $width),
                'badge' => $this->resolutionLabels->badgeForHeight($height),
                'width' => $width,
                'height' => $height,
                'video_codec' => $videoCodec,
                'audio_codec' => $this->codec($format, 'audio') ?: 'none',
                'container' => $extension,
                'source_format' => strtoupper($extension),
                'fps' => is_numeric($format['fps'] ?? null) ? (float) $format['fps'] : null,
                'bitrate' => $this->totalBitrate($format),
                'has_audio' => $this->hasAudio($format),
                'size' => $this->fileSizeLabel($format['filesize'] ?? $format['filesize_approx'] ?? null),
                'filesize' => is_numeric($format['filesize'] ?? null) ? (int) $format['filesize'] : null,
                'filesize_approx' => is_numeric($format['filesize_approx'] ?? null) ? (int) $format['filesize_approx'] : null,
            ];

            $key = ($width ?: 0).'x'.$height;
            $existing = $options[$key] ?? null;
            if ($existing === null || ($option['filesize'] ?? 0) > ($existing['filesize'] ?? 0)) {
                $options[$key] = $option;
            }
        }

        uasort($options, fn (array $left, array $right): int => [(int) ($left['height'] ?? 0), (int) ($left['width'] ?? 0)] <=> [(int) ($right['height'] ?? 0), (int) ($right['width'] ?? 0)]);

        return $options;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function audioOptions(mixed $formats): array
    {
        $options = [];
        foreach (is_array($formats) ? $formats : [] as $format) {
            if (! is_array($format) || empty($format['format_id']) || $this->codec($format, 'video') !== 'none' || ! $this->hasAudio($format)) {
                continue;
            }

            $bitrate = $this->audioBitrate($format);
            $key = $bitrate ? (string) $bitrate : (string) $format['format_id'];
            $option = [
                'value' => (string) $format['format_id'],
                'label' => $bitrate ? $bitrate.' kbps' : 'Audio',
                'badge' => null,
                'bitrate' => $bitrate,
                'audio_codec' => $this->codec($format, 'audio'),
                'container' => (string) ($format['ext'] ?? ''),
                'source_format' => strtoupper((string) ($format['ext'] ?? '')),
                'sample_rate' => is_numeric($format['asr'] ?? null) ? (int) $format['asr'] : null,
                'channels' => is_numeric($format['audio_channels'] ?? null) ? (int) $format['audio_channels'] : null,
                'size' => $this->fileSizeLabel($format['filesize'] ?? $format['filesize_approx'] ?? null),
                'filesize' => is_numeric($format['filesize'] ?? null) ? (int) $format['filesize'] : null,
                'filesize_approx' => is_numeric($format['filesize_approx'] ?? null) ? (int) $format['filesize_approx'] : null,
            ];

            $existing = $options[$key] ?? null;
            if ($existing === null || ($option['filesize'] ?? 0) > ($existing['filesize'] ?? 0)) {
                $options[$key] = $option;
            }
        }

        uasort($options, fn (array $a, array $b) => ($a['bitrate'] ?? 0) <=> ($b['bitrate'] ?? 0));

        return $options;
    }

    /**
     * Some sources expose audio only on combined video streams. The local
     * downloader can extract MP3 from those streams, so keep that capability
     * visible instead of incorrectly reporting audio as unavailable.
     *
     * @return list<array<string, mixed>>
     */
    private function audioExtractionOptions(mixed $formats): array
    {
        $source = collect(is_array($formats) ? $formats : [])
            ->filter(fn (mixed $format): bool => is_array($format)
                && ! empty($format['format_id'])
                && $this->codec($format, 'video') !== 'none'
                && $this->hasAudio($format))
            ->sortByDesc(fn (array $format): array => [(int) ($format['height'] ?? 0), (int) ($format['width'] ?? 0)])
            ->first();

        if (! is_array($source)) {
            return [];
        }

        $bitrate = $this->audioBitrate($source);

        return [[
            'value' => (string) $source['format_id'],
            'label' => $bitrate ? $bitrate.' kbps' : 'Audio extraction',
            'badge' => null,
            'bitrate' => $bitrate,
            'audio_codec' => $this->codec($source, 'audio'),
            'has_audio' => true,
            'sample_rate' => is_numeric($source['asr'] ?? null) ? (int) $source['asr'] : null,
            'channels' => is_numeric($source['audio_channels'] ?? null) ? (int) $source['audio_channels'] : null,
            'size' => $this->fileSizeLabel($source['filesize'] ?? $source['filesize_approx'] ?? null),
            'filesize' => is_numeric($source['filesize'] ?? null) ? (int) $source['filesize'] : null,
            'processing_mode' => 'extract_audio',
            'source_format_id' => (string) $source['format_id'],
            'source_filesize' => is_numeric($source['filesize'] ?? null) ? (int) $source['filesize'] : null,
            'source_filesize_approx' => is_numeric($source['filesize_approx'] ?? null) ? (int) $source['filesize_approx'] : null,
        ]];
    }

    /** @return array<string, mixed> */
    private function sourceCapabilities(mixed $formats): array
    {
        $formats = is_array($formats) ? array_values(array_filter($formats, 'is_array')) : [];
        $video = collect($formats)->filter(fn (array $format): bool => $this->codec($format, 'video') !== 'none' && is_numeric($format['height'] ?? null));
        $audio = collect($formats)->filter(fn (array $format): bool => $this->hasAudio($format));

        return [
            'video_resolutions' => $video->map(fn (array $format): array => ['width' => (int) ($format['width'] ?? 0), 'height' => (int) ($format['height'] ?? 0), 'fps' => is_numeric($format['fps'] ?? null) ? (float) $format['fps'] : null, 'codec' => $this->codec($format, 'video'), 'container' => $format['ext'] ?? null])->unique(fn (array $item): string => $item['width'].'x'.$item['height'].'|'.$item['codec'].'|'.$item['container'])->values()->all(),
            'video_codecs' => $video->map(fn (array $format): string => $this->codec($format, 'video'))->filter()->unique()->values()->all(),
            'video_containers' => $video->pluck('ext')->filter()->unique()->values()->all(),
            'audio_codecs' => $audio->map(fn (array $format): string => $this->codec($format, 'audio'))->filter()->unique()->values()->all(),
            'audio_bitrates' => $audio->map(fn (array $format): ?int => $this->audioBitrate($format))->filter()->unique()->sort()->values()->all(),
        ];
    }

    private function resolveExecutable(string $configured, string $fallback): ?string
    {
        $candidate = $configured !== '' ? $configured : $fallback;
        if (str_contains($candidate, DIRECTORY_SEPARATOR)) {
            return is_executable($candidate) ? $candidate : null;
        }

        return (new ExecutableFinder)->find($candidate);
    }

    private function codec(array $format, string $type): string
    {
        $keys = $type === 'audio' ? ['acodec', 'audio_codec'] : ['vcodec', 'video_codec'];
        $fallback = 'none';
        foreach ($keys as $key) {
            if (array_key_exists($key, $format) && filled($format[$key])) {
                $codec = strtolower(trim((string) $format[$key]));
                if ($codec !== '' && $codec !== 'none') {
                    return $codec;
                }
                $fallback = 'none';
            }
        }

        return $fallback;
    }

    private function hasAudio(array $format): bool
    {
        return in_array($format['has_audio'] ?? false, [true, 1, '1', 'true'], true)
            || in_array($format['audio_available'] ?? false, [true, 1, '1', 'true'], true)
            || (filled($format['audio_ext'] ?? null) && strtolower(trim((string) $format['audio_ext'])) !== 'none')
            || $this->codec($format, 'audio') !== 'none';
    }

    private function audioBitrate(array $format): ?int
    {
        foreach (['abr', 'audio_bitrate', 'bitrate'] as $key) {
            if (is_numeric($format[$key] ?? null)) {
                return (int) round((float) $format[$key]);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array<string, mixed>>
     */
    private function subtitleOptions(array $payload): array
    {
        $options = [];
        foreach ([['manual', $payload['subtitles'] ?? []], ['automatic', $payload['automatic_captions'] ?? []]] as [$sourceType, $languages]) {
            if (! is_array($languages)) {
                continue;
            }

            foreach ($languages as $language => $tracks) {
                $tracks = is_array($tracks) ? $tracks : [];
                $extensions = collect($tracks)
                    ->map(fn (mixed $track): ?string => is_array($track) ? strtolower((string) ($track['ext'] ?? '')) : null)
                    ->filter(fn (?string $extension): bool => in_array($extension, ['srt', 'vtt'], true))
                    ->unique()
                    ->values();
                if ($extensions->isEmpty()) {
                    continue;
                }

                $languageName = collect($tracks)
                    ->map(fn (mixed $track): ?string => is_array($track) ? $this->nullableText($track['name'] ?? $track['language'] ?? null) : null)
                    ->filter()
                    ->first() ?: strtoupper((string) $language);
                foreach ($extensions->push('txt') as $extension) {
                    $track = collect($tracks)->first(fn (mixed $candidate): bool => is_array($candidate) && strtolower((string) ($candidate['ext'] ?? '')) === $extension);
                    $options[] = [
                        'value' => sprintf('%s__%s__%s', preg_replace('/[^A-Za-z0-9_-]/', '', (string) $language) ?: 'und', $sourceType, $extension),
                        'language' => (string) $language,
                        'language_name' => $languageName,
                        'source_type' => $sourceType,
                        'source_label' => $sourceType === 'automatic' ? 'Automatic captions' : 'Manual captions',
                        'extension' => $extension,
                        'filesize' => is_array($track) && is_numeric($track['filesize'] ?? null) ? (int) $track['filesize'] : null,
                        'filesize_approx' => is_array($track) && is_numeric($track['filesize_approx'] ?? null) ? (int) $track['filesize_approx'] : null,
                        'label' => sprintf('%s · %s · %s', $languageName, strtoupper($extension), $sourceType === 'automatic' ? 'Auto' : 'Manual'),
                    ];
                }
            }
        }

        return $options;
    }

    /** @param array<string, array<string, mixed>> $options */
    private function highestSourceQuality(array $options): ?array
    {
        $highest = collect($options)->sortByDesc(fn (array $option): array => [(int) ($option['height'] ?? 0), (int) ($option['width'] ?? 0)])->first();
        if (! $highest) {
            return null;
        }

        return [
            'label' => $highest['label'] ?? $this->resolutionLabels->labelFor((int) ($highest['height'] ?? 0), (int) ($highest['width'] ?? 0)),
            'badge' => $highest['badge'] ?? null,
            'width' => $highest['width'] ?? null,
            'height' => $highest['height'] ?? null,
            'fps' => $highest['fps'] ?? null,
            'video_codec' => $highest['video_codec'] ?? null,
            'audio_codec' => $highest['audio_codec'] ?? null,
            'container' => $highest['container'] ?? null,
            'source_format' => $highest['source_format'] ?? $highest['container'] ?? null,
        ];
    }

    private function durationLabel(mixed $duration): ?string
    {
        if (! is_numeric($duration)) {
            return null;
        }

        $seconds = max(0, (int) $duration);

        return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
    }

    private function totalBitrate(array $format): ?int
    {
        $bitrate = is_numeric($format['tbr'] ?? null)
            ? (float) $format['tbr']
            : (is_numeric($format['vbr'] ?? null) ? (float) $format['vbr'] : 0.0);
        if (($format['acodec'] ?? 'none') !== 'none' && is_numeric($format['abr'] ?? null)) {
            $bitrate += (float) $format['abr'];
        }

        return $bitrate > 0 ? (int) round($bitrate) : null;
    }

    private function fileSizeLabel(mixed $bytes): ?string
    {
        if (! is_numeric($bytes) || (int) $bytes <= 0) {
            return null;
        }

        $bytes = (int) $bytes;
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        while ($bytes >= 1024 && $index < count($units) - 1) {
            $bytes /= 1024;
            $index++;
        }

        return number_format($bytes, $index === 0 ? 0 : 1).' '.$units[$index];
    }

    private function nullableText(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function humanizePlatform(string $platform): string
    {
        return trim(preg_replace('/([a-z])([A-Z])/', '$1 $2', $platform) ?: $platform);
    }

    private function safeProcessError(string $error): string
    {
        $error = trim(preg_replace('/\s+/', ' ', $error) ?: '');

        return mb_substr($error, 0, 180);
    }

    private function processFailure(string $error): VideoAnalysisException
    {
        $normalized = Str::lower($error);
        $code = match (true) {
            Str::contains($normalized, ['sign in to confirm', 'not a bot', 'cookies-from-browser', 'platform session']) => 'source_authentication_required',
            Str::contains($normalized, ['private', 'sign in to confirm', 'members-only']) => 'private_video',
            Str::contains($normalized, ['age-restricted', 'age restricted', 'confirm your age']) => 'age_restricted',
            Str::contains($normalized, ['copyright', 'not available', 'unavailable', 'restricted', 'blocked']) => 'restricted_video',
            Str::contains($normalized, ['timed out', 'timeout', 'time limit']) => 'processing_timeout',
            Str::contains($normalized, ['network', 'connection', 'unable to download']) => 'source_network_error',
            Str::contains($normalized, ['unsupported', 'no suitable extractor']) => 'unsupported_platform',
            default => 'temporary_server_error',
        };

        $message = match ($code) {
            'source_authentication_required' => 'The source requires an authorized platform session. This service cannot bypass platform authentication.',
            'private_video' => 'Private or unavailable to this downloader.',
            'age_restricted' => 'This video is age-restricted.',
            'restricted_video' => 'This video is unavailable or restricted.',
            'processing_timeout' => 'The source timed out while being analyzed.',
            'source_network_error' => 'The source did not respond. Please try again shortly.',
            'unsupported_platform' => 'This source is not supported.',
            default => 'The video service could not analyze this source.',
        };

        return new VideoAnalysisException($message, codeName: $code);
    }
}
