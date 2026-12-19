<?php

namespace App\Services;

use App\Exceptions\VideoAnalysisException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

class DownloadEngineClient
{
    public function __construct(private readonly DownloadEngineConfigurationService $configuration) {}

    /** @return array<string, mixed> */
    public function analyze(string $url, int $playlistOffset = 0, int $playlistLimit = 20): array
    {
        try {
            return $this->request((int) $this->configuration->current()['timeout'])->retry(2, 250, fn (mixed $exception): bool => $exception instanceof ConnectionException || ($exception instanceof RequestException && $exception->response?->status() >= 500))->post('/api/v1/analyze', ['url' => $url, 'playlist_offset' => max(0, $playlistOffset), 'playlist_limit' => max(1, min(20, $playlistLimit))])->throw()->json();
        } catch (ConnectionException $exception) {
            Log::warning('Download engine analysis connection failed.', ['host' => parse_url($this->configuration->current()['url'], PHP_URL_HOST)]);
            throw new VideoAnalysisException('Video processing is temporarily unavailable.', codeName: 'engine_unavailable', previous: $exception);
        } catch (RequestException $exception) {
            $code = (string) ($exception->response?->json('error.code') ?? 'engine_error');
            Log::warning('Download engine rejected an analysis request.', ['status' => $exception->response?->status(), 'code' => $code, 'message' => $exception->response?->json('error.message')]);
            throw new VideoAnalysisException($this->analysisErrorMessage($code), codeName: match ($code) {
                'invalid_url', 'private_network', 'unresolved_host' => 'invalid_url',
                'unsupported_platform' => 'unsupported_platform',
                'restricted_content', 'restricted_video' => 'restricted_video',
                'source_authentication_required' => 'source_authentication_required',
                'dynamic_mix_unsupported' => 'dynamic_mix_unsupported',
                'private_video' => 'private_video',
                'rate_limited' => 'source_rate_limited',
                'unauthorized' => 'engine_authentication_failed',
                'extractor_unavailable' => 'dependency_missing',
                'source_network_error' => 'source_network_error',
                'analysis_timeout', 'timeout' => 'processing_timeout',
                'format_unavailable' => 'format_unavailable',
                'no_usable_formats', 'invalid_media_url' => 'invalid_media_url',
                default => 'temporary_server_error',
            }, previous: $exception);
        }
    }

    /** @return array<string, mixed> */
    public function subtitlePreview(string $url, string $formatId): array
    {
        try {
            return $this->request((int) $this->configuration->current()['timeout'])
                ->retry(1, 250, fn (mixed $exception): bool => $exception instanceof ConnectionException || ($exception instanceof RequestException && $exception->response?->serverError()))
                ->post('/api/v1/subtitles/preview', ['url' => $url, 'format_id' => $formatId])
                ->throw()
                ->json();
        } catch (ConnectionException $exception) {
            Log::error('Download engine connection failed during subtitle preview.', ['host' => parse_url($this->configuration->current()['url'], PHP_URL_HOST)]);
            throw new RuntimeException('The subtitle engine could not be reached. Please try again shortly.', previous: $exception);
        } catch (RequestException $exception) {
            $message = (string) ($exception->response?->json('error.message') ?? 'The subtitle engine could not retrieve this transcript.');
            Log::warning('Download engine rejected a subtitle preview request.', ['status' => $exception->response?->status(), 'code' => $exception->response?->json('error.code'), 'message' => $message]);
            throw new RuntimeException($message, previous: $exception);
        }
    }

    public function subtitlePackage(string $url, array $formatIds, string $extension, bool $subtitleTimestamps = true, string $subtitleLineBreaks = 'preserve'): Response
    {
        try {
            return $this->request((int) $this->configuration->current()['timeout'] + 15)
                ->retry(1, 250, fn (mixed $exception): bool => $exception instanceof ConnectionException || ($exception instanceof RequestException && $exception->response?->serverError()))
                ->post('/api/v1/subtitles/package', ['url' => $url, 'format_ids' => array_values($formatIds), 'extension' => $extension, 'subtitle_timestamps' => $subtitleTimestamps, 'subtitle_line_breaks' => $subtitleLineBreaks])
                ->throw();
        } catch (ConnectionException $exception) {
            Log::error('Download engine connection failed during subtitle packaging.', ['host' => parse_url($this->configuration->current()['url'], PHP_URL_HOST)]);
            throw new RuntimeException('The subtitle engine could not be reached. Please try again shortly.', previous: $exception);
        } catch (RequestException $exception) {
            $message = (string) ($exception->response?->json('error.message') ?? 'The subtitle package could not be prepared.');
            Log::warning('Download engine rejected a subtitle package request.', ['status' => $exception->response?->status(), 'code' => $exception->response?->json('error.code'), 'message' => $message]);
            throw new RuntimeException($message, previous: $exception);
        }
    }

    /**
     * @param  callable(float, string, array<string, mixed>): void  $onProgress
     * @return array<string, mixed>
     */
    public function download(string $jobId, string $url, string $format, string $formatId, callable $onProgress, ?int $audioBitrate = null, ?int $audioSampleRate = null, ?int $audioChannels = null, bool $audioNormalize = false, bool $subtitleTimestamps = true, string $subtitleLineBreaks = 'preserve', ?int $sourceHeight = null, ?int $sourceWidth = null, ?array $sourceMetadata = null): array
    {
        try {
            $payload = ['job_id' => $jobId, 'url' => $url, 'format' => $format, 'format_id' => $formatId];
            if ($audioBitrate && $audioBitrate > 0) {
                $payload['audio_bitrate'] = $audioBitrate;
            }
            if ($audioSampleRate && $audioSampleRate > 0) {
                $payload['audio_sample_rate'] = $audioSampleRate;
            }
            if ($audioChannels && $audioChannels > 0) {
                $payload['audio_channels'] = $audioChannels;
            }
            if ($audioNormalize) {
                $payload['audio_normalize'] = true;
            }
            if ($sourceHeight && $sourceHeight > 0) {
                $payload['source_height'] = $sourceHeight;
            }
            if ($sourceWidth && $sourceWidth > 0) {
                $payload['source_width'] = $sourceWidth;
            }
            if ($sourceMetadata) {
                $payload['source_metadata'] = $sourceMetadata;
            }
            if (in_array($format, ['srt', 'vtt', 'txt'], true)) {
                $payload['subtitle_timestamps'] = $subtitleTimestamps;
                $payload['subtitle_line_breaks'] = $subtitleLineBreaks;
            }
            $response = $this->request((int) $this->configuration->current()['timeout'] + 60)->withOptions(['stream' => true])->post('/api/v1/downloads', $payload);
            $response->throw();
        } catch (ConnectionException $exception) {
            Log::error('Download engine connection failed during processing.', ['job_id' => $jobId, 'host' => parse_url($this->configuration->current()['url'], PHP_URL_HOST)]);
            throw new RuntimeException('The download engine could not be reached. Please try again shortly.', previous: $exception);
        } catch (RequestException $exception) {
            $code = (string) ($exception->response?->json('error.code') ?? '');
            $message = (string) ($exception->response?->json('error.message') ?? 'The download engine rejected the job.');
            Log::warning('Download engine rejected a processing request.', ['job_id' => $jobId, 'status' => $exception->response?->status(), 'code' => $code]);
            throw new RuntimeException($this->safeDownloadError($message, $code), previous: $exception);
        }
        $body = $response->toPsrResponse()->getBody();
        $buffer = '';
        $terminal = null;

        while (! $body->eof()) {
            $buffer .= $body->read(8192);
            while (($lineEnd = strpos($buffer, "\n")) !== false) {
                $line = trim(substr($buffer, 0, $lineEnd));
                $buffer = substr($buffer, $lineEnd + 1);
                if ($line === '') {
                    continue;
                }

                $event = json_decode($line, true);
                if (! is_array($event)) {
                    continue;
                }
                $state = (string) ($event['status'] ?? '');
                $onProgress((float) ($event['progress'] ?? 0), $state, $event);
                if (in_array($state, ['completed', 'failed', 'cancelled'], true)) {
                    $terminal = $event;
                    break 2;
                }
            }
        }

        if (! is_array($terminal)) {
            throw new RuntimeException('The download engine closed the progress stream unexpectedly.');
        }
        if (($terminal['status'] ?? '') !== 'completed') {
            $message = (string) ($terminal['error'] ?? 'The download engine failed to complete the file.');
            $code = (string) ($terminal['code'] ?? '');
            if ($code !== '') {
                throw new VideoAnalysisException($message, codeName: $code);
            }

            throw new RuntimeException($message);
        }

        return $terminal;
    }

    private function safeDownloadError(string $message, string $code = ''): string
    {
        $normalized = strtolower($message);

        return match (true) {
            $code === 'source_authentication_required' => $message,
            str_contains($normalized, 'format') => 'The selected format is no longer available. Analyze the video again.',
            str_contains($normalized, 'size') => 'The selected file exceeds the configured size limit.',
            str_contains($normalized, 'duration') => 'The video exceeds the configured duration limit.',
            str_contains($normalized, 'cancel') => 'The download was cancelled.',
            default => $message,
        };
    }

    /** @param array<string, int> $settings */
    public function configure(array $settings): void
    {
        $this->request()->put('/api/v1/config', $settings)->throw();
    }

    /** @return array<string, mixed> */
    public function file(string $jobId): ResponseInterface
    {
        return $this->request((int) $this->configuration->current()['timeout'] + 60)->withOptions(['stream' => true])->get('/api/v1/downloads/'.$jobId.'/file')->throw()->toPsrResponse();
    }

    public function cancel(string $jobId): void
    {
        $this->request()->post('/api/v1/downloads/'.$jobId.'/cancel')->throw();
    }

    /** @return array<string, mixed> */
    public function health(): array
    {
        return $this->request()->get('/api/v1/health')->throw()->json();
    }

    public function isConfigured(): bool
    {
        $config = $this->configuration->current();

        return $config['enabled'] && $config['url'] !== '' && $config['secret'] !== '';
    }

    private function analysisErrorMessage(string $code): string
    {
        return match ($code) {
            'invalid_url', 'private_network', 'unresolved_host' => 'Enter a valid public video URL.',
            'unsupported_platform' => 'This platform is not currently supported.',
            'restricted_content', 'restricted_video' => 'This video is unavailable or restricted.',
            'source_authentication_required' => 'The source requires an authorized platform session. This service cannot bypass platform authentication.',
            'dynamic_mix_unsupported' => 'This YouTube Mix could not be loaded as a playlist snapshot. Please try again.',
            'private_video' => 'This video is private or unavailable to this downloader.',
            'extractor_unavailable' => 'The video extractor is unavailable.',
            'unauthorized' => 'Video processing is temporarily unavailable.',
            'source_network_error' => 'The authorized source did not respond.',
            'processing_timeout' => 'The source took too long to respond.',
            'source_rate_limited' => 'The source is temporarily rate-limited.',
            'format_unavailable' => 'No compatible download formats were found for this video.',
            'no_usable_formats', 'invalid_media_url' => 'This link did not resolve to an individual video or audio file.',
            'analysis_failed', 'file_not_ready' => 'The configured video extractor could not analyze this URL.',
            'rate_limited' => 'The video service is busy. Please try again shortly.',
            default => 'The video service could not analyze this URL.',
        };
    }

    private function request(?int $timeout = null): PendingRequest
    {
        $config = $this->configuration->current();

        return Http::baseUrl($config['url'])
            ->withHeaders(['X-Engine-Secret' => $config['secret'], 'Accept' => 'application/json'])
            ->connectTimeout((int) config('download_engine.connect_timeout', 3))
            ->timeout($timeout ?? (int) config('download_engine.timeout', 15));
    }
}
