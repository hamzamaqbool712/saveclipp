<?php

namespace App\Services;

use App\Models\EngineProvider;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class ExternalEngineProvider
{
    public function __construct(private readonly UrlSafetyService $urlSafety, private readonly MediaValidationService $media, private readonly ResolutionLabelService $resolutionLabels) {}

    /** @return array<string, mixed> */
    public function analyze(EngineProvider $provider, string $url): array
    {
        $payload = $this->request($provider, 'analysis', ['url' => $url]);
        $mapping = $provider->response_mapping ?? [];
        $videoOptions = $this->options($this->mapped($payload, $mapping['video_options'] ?? 'video_options', $payload['formats'] ?? []), false);
        $audioOptions = $this->options($this->mapped($payload, $mapping['audio_options'] ?? 'audio_options', []), true);

        if ($videoOptions === [] && $audioOptions === []) {
            throw new RuntimeException('The provider returned no downloadable formats.');
        }

        return [
            'id' => (string) $this->mapped($payload, $mapping['id'] ?? 'id', ''),
            'title' => $this->text($this->mapped($payload, $mapping['title'] ?? 'title', 'Untitled video')),
            'thumbnail' => $this->text($this->mapped($payload, $mapping['thumbnail'] ?? 'thumbnail', '')),
            'duration' => is_numeric($this->mapped($payload, $mapping['duration'] ?? 'duration', null)) ? (int) $this->mapped($payload, $mapping['duration'] ?? 'duration', null) : null,
            'platform' => $this->text($this->mapped($payload, $mapping['platform'] ?? 'platform', parse_url($url, PHP_URL_HOST) ?: 'External provider')),
            'video_options' => $videoOptions,
            'audio_options' => $audioOptions,
            'audio_available' => in_array($this->mapped($payload, $mapping['audio_available'] ?? 'audio_available', false), [true, 1, '1', 'true'], true)
                || $audioOptions !== []
                || collect($videoOptions)->contains(fn (array $option): bool => ($option['audio_codec'] ?? 'none') !== 'none'),
            'webpage_url' => $url,
            'highest_source_quality' => collect($videoOptions)->sortByDesc(fn (array $option): array => [(int) ($option['height'] ?? 0), (int) ($option['width'] ?? 0)])->first(),
        ];
    }

    /** @return array{path: string, filesize: int, media: array<string, mixed>} */
    public function download(EngineProvider $provider, string $url, string $format, string $formatId, string $jobId, callable $onProgress): array
    {
        $payload = $this->request($provider, 'download', ['url' => $url, 'format' => $format, 'format_id' => $formatId]);
        $mapping = $provider->response_mapping ?? [];
        $downloadUrl = $this->mapped($payload, $mapping['download_url'] ?? 'download_url', null);
        if (! is_string($downloadUrl) || ! filter_var($downloadUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('The provider did not return a valid download URL.');
        }

        $this->urlSafety->validate($downloadUrl);
        $directory = storage_path('app/private/downloads');
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            throw new RuntimeException('The private download directory could not be created.');
        }
        $extension = $format === 'mp3' ? 'mp3' : ($format === 'webm' ? 'webm' : 'mp4');
        $prefix = preg_replace('/[^A-Za-z0-9_-]/', '', $jobId) ?: 'download';
        $path = $directory.'/'.$prefix.'.'.$extension;
        $temporaryPath = $directory.'/.'.$prefix.'-processing.'.$extension;
        $response = Http::timeout((int) $provider->timeout_seconds)->withHeaders($this->headers($provider))->withOptions(['stream' => true])->get($downloadUrl);
        $response->throw();
        $body = $response->toPsrResponse()->getBody();
        $handle = fopen($temporaryPath, 'wb');
        if ($handle === false) {
            throw new RuntimeException('The private download file could not be opened.');
        }
        $length = (int) ($response->header('Content-Length') ?: 0);
        $written = 0;
        try {
            $onProgress(0, 'downloading');
            while (! $body->eof()) {
                $chunk = $body->read(1024 * 1024);
                if ($chunk === '') {
                    continue;
                }
                fwrite($handle, $chunk);
                $written += strlen($chunk);
                $onProgress($length > 0 ? min(99, ($written / $length) * 100) : 0, 'downloading');
            }
        } finally {
            fclose($handle);
        }
        if ($length > 0 && $written !== $length) {
            @unlink($temporaryPath);
            throw new RuntimeException('The provider returned an incomplete media file.');
        }
        try {
            $probe = $this->media->validate($temporaryPath, $format, $written);
        } catch (\Throwable $exception) {
            @unlink($temporaryPath);
            throw new RuntimeException('The provider returned an invalid media file.', previous: $exception);
        }
        if (! rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('The validated media file could not be finalized.');
        }
        $onProgress(100, 'processing');

        return ['path' => 'downloads/'.basename($path), 'filesize' => $probe['size'], 'media' => $probe];
    }

    public function testConnection(EngineProvider $provider): void
    {
        $this->urlSafety->validate($provider->base_url);
        $response = $this->requestBuilder($provider)->get(rtrim($provider->base_url, '/'));
        if ($response->status() >= 400) {
            throw new RuntimeException($response->status() === 401 || $response->status() === 403 ? 'Provider authentication failed.' : 'Provider connection failed.');
        }
    }

    /** @param array<string, mixed> $fields */
    private function request(EngineProvider $provider, string $operation, array $fields): array
    {
        $this->urlSafety->validate($provider->base_url);
        $endpoint = $operation === 'analysis' ? $provider->analysis_endpoint : $provider->download_endpoint;
        if (! $endpoint) {
            throw new RuntimeException('The provider endpoint is not configured.');
        }
        $mapping = $provider->request_mapping ?? [];
        $payload = [];
        foreach ($fields as $key => $value) {
            $payload[$mapping[$key] ?? $key] = $value;
        }
        $response = $this->requestBuilder($provider)->send(strtoupper($provider->http_method), $this->endpoint($provider->base_url, $endpoint), $provider->http_method === 'GET' ? ['query' => $payload] : ['json' => $payload]);
        if ($response->status() === 401 || $response->status() === 403) {
            throw new RuntimeException('Provider authentication failed.');
        }
        $response->throw();
        $json = $response->json();
        if (! is_array($json)) {
            throw new RuntimeException('The provider returned an unreadable response.');
        }

        return $json;
    }

    private function requestBuilder(EngineProvider $provider): PendingRequest
    {
        $headers = $this->headers($provider);

        return Http::timeout((int) $provider->timeout_seconds)->withHeaders($headers)->retry((int) $provider->retry_limit + 1, 250, throw: false);
    }

    /** @return array<string, string> */
    private function headers(EngineProvider $provider): array
    {
        $headers = array_map('strval', $provider->request_headers ?? []);
        if ($provider->auth_method === 'bearer' && $provider->api_key) {
            $headers['Authorization'] = 'Bearer '.$provider->api_key;
        } elseif ($provider->auth_method === 'api_key_header' && $provider->api_key) {
            $headers['X-API-Key'] = $provider->api_key;
        } elseif ($provider->auth_method === 'rapidapi' && $provider->api_key) {
            $headers['X-RapidAPI-Key'] = $provider->api_key;
            if ($provider->api_host) {
                $headers['X-RapidAPI-Host'] = $provider->api_host;
            }
        }

        return $headers;
    }

    private function endpoint(string $base, string $endpoint): string
    {
        return rtrim($base, '/').'/'.ltrim($endpoint, '/');
    }

    private function mapped(array $payload, string $path, mixed $default): mixed
    {
        $value = $payload;
        foreach (explode('.', $path) as $part) {
            if (! is_array($value) || ! array_key_exists($part, $value)) {
                return $default;
            }
            $value = $value[$part];
        }

        return $value;
    }

    /** @return list<array<string, mixed>> */
    private function options(mixed $value, bool $audio): array
    {
        if (! is_array($value)) {
            return [];
        }
        $options = [];
        foreach ($value as $item) {
            if (! is_array($item) || ! isset($item['format_id']) && ! isset($item['id'])) {
                continue;
            }
            $id = (string) ($item['format_id'] ?? $item['id']);
            $height = isset($item['height']) && is_numeric($item['height']) ? (int) $item['height'] : null;
            $width = isset($item['width']) && is_numeric($item['width']) ? (int) $item['width'] : null;
            $bitrate = isset($item['bitrate']) && is_numeric($item['bitrate']) ? (int) $item['bitrate'] : null;
            $extension = (string) ($item['ext'] ?? $item['container'] ?? '');
            $filesize = is_numeric($item['filesize'] ?? $item['filesize_approx'] ?? null) ? (int) ($item['filesize'] ?? $item['filesize_approx']) : null;
            $audioCodec = $item['acodec'] ?? $item['audio_codec'] ?? null;
            $hasAudio = in_array($item['has_audio'] ?? false, [true, 1, '1', 'true'], true) || filled($audioCodec) && strtolower((string) $audioCodec) !== 'none';
            $options[] = ['value' => $id, 'source_format_id' => $id, 'label' => $audio ? (($bitrate ?: 0).' kbps') : $this->resolutionLabels->labelFor($height, $width), 'badge' => $audio ? null : $this->resolutionLabels->badgeForHeight($height), 'width' => $width, 'height' => $height, 'bitrate' => $bitrate, 'fps' => is_numeric($item['fps'] ?? $item['frame_rate'] ?? null) ? (float) ($item['fps'] ?? $item['frame_rate']) : null, 'size' => $item['size'] ?? null, 'filesize' => $filesize, 'filesize_approx' => is_numeric($item['filesize_approx'] ?? null) ? (int) $item['filesize_approx'] : null, 'source_filesize' => $filesize, 'source_filesize_approx' => is_numeric($item['filesize_approx'] ?? null) ? (int) $item['filesize_approx'] : null, 'sample_rate' => is_numeric($item['sample_rate'] ?? $item['asr'] ?? null) ? (int) ($item['sample_rate'] ?? $item['asr']) : null, 'channels' => is_numeric($item['channels'] ?? $item['audio_channels'] ?? null) ? (int) ($item['channels'] ?? $item['audio_channels']) : null, 'video_codec' => $item['vcodec'] ?? $item['video_codec'] ?? null, 'audio_codec' => $audioCodec, 'has_audio' => $hasAudio, 'container' => $extension, 'source_format' => strtoupper($extension)];
        }

        return $options;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }
}
