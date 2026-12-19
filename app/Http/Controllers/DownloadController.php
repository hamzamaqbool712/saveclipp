<?php

namespace App\Http\Controllers;

use App\Exceptions\VideoAnalysisException;
use App\Http\Requests\AnalyzeVideoRequest;
use App\Jobs\ProcessDownloadJob;
use App\Models\DownloadJob;
use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Models\User;
use App\Services\ContentRestrictionService;
use App\Services\CustomerSubscriptionService;
use App\Services\DownloadEngineClient;
use App\Services\DownloadEngineConfigurationService;
use App\Services\DownloadEntitlementService;
use App\Services\DownloadErrorLogger;
use App\Services\DownloadErrorPresenter;
use App\Services\DownloadEstimateService;
use App\Services\DownloadProviderManager;
use App\Services\DownloadReuseService;
use App\Services\MediaSignedUrlService;
use App\Services\MediaValidationService;
use App\Services\PlatformLogoService;
use App\Services\UrlSafetyService;
use App\Services\VideoMetadataCache;
use App\Services\VideoUrlNormalizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Process\Process;

class DownloadController extends Controller
{
    public function analyze(AnalyzeVideoRequest $request, DownloadProviderManager $providers, UrlSafetyService $urlSafety, ContentRestrictionService $restrictions, VideoUrlNormalizer $urls, VideoMetadataCache $metadataCache, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates): RedirectResponse|JsonResponse
    {
        $url = $urls->normalize($request->validated('url'));
        if ($this->restrictedUser()) {
            return $this->analysisError($request, 'This account is currently restricted.', 403, 'This account is currently restricted.', 'restricted_video', $url);
        }

        $site = $this->supportedSite($url);

        try {
            $restrictions->assertAllowed($url, isSupported: $site !== null);
            if (! $site) {
                return $this->analysisError($request, 'That source is not enabled yet. Choose a supported platform or check the URL and try again.', 422, 'unsupported_platform', 'unsupported_platform', $url);
            }
            if (! $urls->isLikelyMediaUrl($url) && ! $urls->isPlaylistUrl($url)) {
                return $this->analysisError($request, 'This link points to a website rather than an individual video or audio file. Please copy a direct media link and try again.', 422, 'This link points to a website rather than an individual video or audio file.', 'invalid_media_url', $url, $site['name'] ?? '');
            }
            $urlSafety->validate($url);
            $metadata = $metadataCache->remember($url, fn (): array => $providers->analyze($url, $this->supportedSiteModel($url)))['metadata'];
            $restrictions->assertAllowed($url, $metadata, true);
            $metadata = $this->applyPlaylistRestrictions($metadata, $restrictions);
            if (($metadata['is_playlist'] ?? false) === true) {
                foreach ($metadata['playlist_items'] ?? [] as $item) {
                    if (is_array($item) && filled($item['url'] ?? null) && ($item['availability_status'] ?? 'available') === 'available') {
                        $metadataCache->store((string) $item['url'], $item);
                    }
                }
            }
            $this->assertUsableAnalysis($metadata);
        } catch (\Throwable $exception) {
            if (! $exception instanceof VideoAnalysisException) {
                report($exception);
            }

            $rawMessage = $exception->getMessage();

            return $this->analysisError($request, $exception instanceof VideoAnalysisException ? $this->publicAnalysisMessage($rawMessage) : 'Unable to retrieve video information. Please try again.', 422, $rawMessage, $exception instanceof VideoAnalysisException ? $exception->errorCode : null, $url, $site['name'] ?? '');
        }

        $publicMetadata = $metadata;
        unset($publicMetadata['_engine_provider_id']);
        $publicMetadata['platform_icon_url'] = app(PlatformLogoService::class)->resolve($site);
        $publicMetadata['platform_icon'] = $site['icon'] ?? null;
        $publicMetadata = $this->decorateMetadata($publicMetadata, $entitlements, $estimates, auth('web')->user());
        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'data' => $publicMetadata]);
        }

        return back()->with('download_notice', "{$site['name']} is supported. Choose a format and quality to continue.");
    }

    public function playlistItems(Request $request, DownloadProviderManager $providers, UrlSafetyService $urlSafety, ContentRestrictionService $restrictions, VideoUrlNormalizer $urls, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'playlist_offset' => ['integer', 'min:0'],
            'playlist_limit' => ['integer', 'min:1', 'max:20'],
        ]);
        $url = $urls->normalize((string) $validated['url']);
        $offset = (int) ($validated['playlist_offset'] ?? 0);
        $limit = (int) ($validated['playlist_limit'] ?? 20);
        $site = $this->supportedSite($url);

        try {
            if (! $site || ! $urls->isPlaylistUrl($url)) {
                throw new VideoAnalysisException('Enter a supported YouTube playlist or Mix URL.', codeName: 'invalid_media_url');
            }
            $restrictions->assertAllowed($url, isSupported: true);
            $urlSafety->validate($url);
            $metadata = $providers->analyze($url, $this->supportedSiteModel($url), $offset, $limit);
            $restrictions->assertAllowed($url, $metadata, true);
            $metadata = $this->applyPlaylistRestrictions($metadata, $restrictions);
            if ($offset === 0) {
                $this->assertUsableAnalysis($metadata);
            }
            $metadata = $this->decorateMetadata($metadata, $entitlements, $estimates, auth('web')->user());
            unset($metadata['_engine_provider_id']);

            return response()->json(['status' => 'success', 'data' => $metadata]);
        } catch (\Throwable $exception) {
            if (! $exception instanceof VideoAnalysisException) {
                report($exception);
            }

            $message = $exception instanceof VideoAnalysisException ? $this->publicAnalysisMessage($exception->getMessage()) : 'Unable to load more playlist videos. Please try again.';

            return response()->json(['status' => 'error', 'message' => $message, 'error' => ['code' => $exception instanceof VideoAnalysisException ? $exception->errorCode : 'temporary_server_error']], 422);
        }
    }

    public function subtitlePreview(Request $request, DownloadProviderManager $providers, DownloadEngineClient $engine, UrlSafetyService $urlSafety, ContentRestrictionService $restrictions, VideoUrlNormalizer $urls, VideoMetadataCache $metadataCache, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates): JsonResponse
    {
        $data = $request->validate(['url' => ['required', 'url', 'max:2048'], 'format_id' => ['required', 'string', 'max:200']]);
        $url = $urls->normalize($data['url']);
        $site = $this->supportedSite($url);
        abort_unless($site, 422, 'That source is not enabled yet.');
        $restrictions->assertAllowed($url, isSupported: true);
        $urlSafety->validate($url);
        $metadata = $metadataCache->remember($url, fn (): array => $providers->analyze($url, $this->supportedSiteModel($url)))['metadata'];
        $restrictions->assertAllowed($url, $metadata, true);
        $metadata = $this->decorateMetadata($metadata, $entitlements, $estimates, auth('web')->user());
        $access = $entitlements->resolve('format.subtitle', auth('web')->user());
        abort_unless($access['allowed'], 403, $access['upgrade_message']);
        $option = collect($metadata['subtitle_options'] ?? [])->first(fn (mixed $candidate): bool => is_array($candidate) && (string) ($candidate['value'] ?? '') === $data['format_id']);
        abort_unless(is_array($option), 422, 'That caption track is no longer available. Analyze the media again.');
        abort_unless(data_get($option, 'access.allowed', true), 403, data_get($option, 'access.upgrade_message', 'This caption track requires an eligible plan.'));

        $parts = explode('__', (string) $option['value']);
        $language = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($parts[0] ?? '')) ?: 'und';
        $sourceType = ($parts[1] ?? 'manual') === 'automatic' ? 'automatic' : 'manual';
        if ($engine->isConfigured()) {
            try {
                $payload = $engine->subtitlePreview($url, (string) $option['value']);
            } catch (RuntimeException $exception) {
                return response()->json(['status' => 'error', 'message' => $exception->getMessage()], 503);
            }
            $content = (string) data_get($payload, 'data.content', '');
            abort_if($content === '', 422, 'A transcript could not be retrieved for this caption track.');
            $preview = $this->parseSubtitlePreview($content);

            return response()->json(['status' => 'success', 'data' => ['language' => $option['language'], 'language_name' => $option['language_name'], 'source_label' => $option['source_label'], 'cues' => $preview['cues'], 'text' => $preview['text'], 'duration_seconds' => $preview['duration_seconds'], 'filesize' => (int) data_get($payload, 'data.filesize', strlen($content))]]);
        }

        $binary = (string) config('viddownloader.analysis.binary');
        abort_unless($binary !== '' && is_executable($binary), 503, 'The subtitle engine is not configured.');
        $directory = storage_path('app/private/subtitle-previews');
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            abort(503, 'The subtitle preview directory could not be created.');
        }
        $prefix = $directory.'/'.Str::uuid();
        $arguments = [$binary, '--no-playlist', '--skip-download', '--no-warnings', '--socket-timeout', '30', $sourceType === 'automatic' ? '--write-auto-subs' : '--write-subs', '--sub-langs', $language, '--sub-format', 'srt/vtt', '-o', $prefix.'.%(ext)s', $url];
        $process = new Process($arguments);
        $process->setTimeout((int) config('viddownloader.analysis.timeout', 25));
        try {
            $process->run();
            $candidate = collect(glob($prefix.'.*') ?: [])->first(fn (string $path): bool => in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['srt', 'vtt'], true));
            if (! $process->isSuccessful() || ! $candidate || ! is_file($candidate)) {
                abort(422, 'A transcript could not be retrieved for this caption track.');
            }
            $preview = $this->parseSubtitlePreview((string) file_get_contents($candidate));

            return response()->json(['status' => 'success', 'data' => ['language' => $option['language'], 'language_name' => $option['language_name'], 'source_label' => $option['source_label'], 'cues' => $preview['cues'], 'text' => $preview['text'], 'duration_seconds' => $preview['duration_seconds'], 'filesize' => filesize($candidate) ?: 0]]);
        } finally {
            foreach (glob($prefix.'.*') ?: [] as $path) {
                @unlink($path);
            }
        }
    }

    public function subtitlePackage(Request $request, DownloadProviderManager $providers, DownloadEngineClient $engine, UrlSafetyService $urlSafety, ContentRestrictionService $restrictions, VideoUrlNormalizer $urls, VideoMetadataCache $metadataCache, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates): StreamedResponse|JsonResponse
    {
        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'format_ids' => ['required', 'array', 'min:1', 'max:20'],
            'format_ids.*' => ['required', 'string', 'max:200'],
            'extension' => ['required', 'in:srt,vtt,txt'],
            'subtitle_timestamps' => ['sometimes', 'boolean'],
            'subtitle_line_breaks' => ['sometimes', 'in:preserve,wrap,remove'],
        ]);
        $url = $urls->normalize($data['url']);
        $site = $this->supportedSite($url);
        abort_unless($site, 422, 'That source is not enabled yet.');
        $restrictions->assertAllowed($url, isSupported: true);
        $urlSafety->validate($url);
        $metadata = $metadataCache->remember($url, fn (): array => $providers->analyze($url, $this->supportedSiteModel($url)))['metadata'];
        $restrictions->assertAllowed($url, $metadata, true);
        $metadata = $this->decorateMetadata($metadata, $entitlements, $estimates, auth('web')->user());
        $access = $entitlements->resolve('format.subtitle', auth('web')->user());
        abort_unless($access['allowed'], 403, $access['upgrade_message']);
        $options = collect($metadata['subtitle_options'] ?? [])->keyBy('value');
        $selected = collect($data['format_ids'])->map(fn (string $id): mixed => $options->get($id))->filter()->values();
        abort_if($selected->count() !== count($data['format_ids']), 422, 'One or more selected caption tracks are no longer available. Analyze the media again.');
        abort_if($selected->contains(fn (array $option): bool => data_get($option, 'access.allowed', true) === false), 403, 'One or more selected caption tracks require an eligible plan.');
        abort_unless($engine->isConfigured(), 503, 'The subtitle engine is not configured.');
        try {
            $response = $engine->subtitlePackage($url, $selected->pluck('value')->all(), (string) $data['extension'], $request->boolean('subtitle_timestamps', true), (string) ($data['subtitle_line_breaks'] ?? 'preserve'));
        } catch (RuntimeException $exception) {
            return response()->json(['status' => 'error', 'message' => $exception->getMessage()], 503);
        }

        return response()->streamDownload(function () use ($response): void {
            echo $response->body();
        }, 'saveclipp-subtitles.zip', ['Content-Type' => 'application/zip']);
    }

    public function start(Request $request, DownloadProviderManager $providers, CustomerSubscriptionService $subscriptions, UrlSafetyService $urlSafety, ContentRestrictionService $restrictions, VideoUrlNormalizer $urls, VideoMetadataCache $metadataCache, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates, DownloadReuseService $reuse, MediaSignedUrlService $signedUrls): JsonResponse
    {
        if ($this->restrictedUser()) {
            return $this->structuredError($request, 'This account is currently restricted.', 'This account is currently restricted.', 'restricted_video', (string) $request->input('url'), '', 403, 'download');
        }

        $request->merge(['url' => $urls->normalize((string) $request->input('url'))]);
        $validated = $request->validate([
            'url' => ['required', 'url', 'max:2048'],
            'format' => ['required', 'in:mp4,mp3,webm,srt,vtt,txt'],
            'format_id' => ['required', 'string', 'max:80'],
            'audio_sample_rate' => ['nullable', 'integer', 'min:8000', 'max:192000'],
            'audio_channels' => ['nullable', 'integer', 'in:1,2'],
            'audio_normalize' => ['sometimes', 'boolean'],
            'subtitle_timestamps' => ['sometimes', 'boolean'],
            'subtitle_line_breaks' => ['sometimes', 'in:preserve,wrap,remove'],
        ]);

        if ($limitError = $this->downloadLimitError($request, $subscriptions)) {
            $limitPayload = $limitError->getData(true);

            return $this->structuredError($request, (string) ($limitPayload['message'] ?? 'The downloader is temporarily at capacity.'), (string) ($limitPayload['message'] ?? 'The downloader is temporarily at capacity.'), 'rate_limited', (string) $validated['url'], '', $limitError->getStatusCode(), 'download');
        }

        $site = $this->supportedSite($validated['url']);

        try {
            $restrictions->assertAllowed($validated['url'], isSupported: $site !== null);
            if (! $site) {
                return $this->structuredError($request, 'That source is not enabled yet.', 'unsupported_platform', 'unsupported_platform', $validated['url'], '', 422, 'download');
            }
            if (! $urls->isLikelyMediaUrl($validated['url']) && ! $urls->isPlaylistUrl($validated['url'])) {
                return $this->structuredError($request, 'This link points to a website rather than an individual video or audio file. Please copy a direct media link and try again.', 'This link points to a website rather than an individual media item.', 'invalid_media_url', $validated['url'], $site['name'] ?? '', 422, 'download');
            }
            $urlSafety->validate($validated['url']);
            $metadata = $metadataCache->remember($validated['url'], fn (): array => $providers->analyze($validated['url'], $this->supportedSiteModel($validated['url'])))['metadata'];
            $restrictions->assertAllowed($validated['url'], $metadata, true);
            $metadata = $this->applyPlaylistRestrictions($metadata, $restrictions);
            $metadata = $this->decorateMetadata($metadata, $entitlements, $estimates, auth('web')->user());
            $this->assertUsableAnalysis($metadata);
        } catch (\Throwable $exception) {
            if (! $exception instanceof VideoAnalysisException) {
                report($exception);
            }

            $rawMessage = $exception->getMessage();

            return $this->structuredError($request, $exception instanceof VideoAnalysisException ? $this->publicAnalysisMessage($rawMessage) : 'Unable to prepare your download. Please try again.', $rawMessage, $exception instanceof VideoAnalysisException ? $exception->errorCode : 'processing_failure', $validated['url'], $site['name'] ?? '', 422, 'download');
        }

        $available = match ($validated['format']) {
            'mp3' => $metadata['audio_options'] ?? [],
            'srt', 'vtt', 'txt' => collect($metadata['subtitle_options'] ?? [])->where('extension', $validated['format'])->values()->all(),
            default => $metadata['video_options'] ?? [],
        };
        if (! collect($available)->contains(fn (array $option): bool => (string) ($option['value'] ?? '') === $validated['format_id'] || (string) ($option['source_format_id'] ?? '') === $validated['format_id'])) {
            return $this->structuredError($request, 'That format is no longer available. Analyze the video again.', 'format_unavailable', 'format_unavailable', $validated['url'], $site['name'] ?? '', 200, 'download');
        }

        $selected = collect($available)->first(fn (array $option): bool => (string) ($option['value'] ?? '') === $validated['format_id'] || (string) ($option['source_format_id'] ?? '') === $validated['format_id']);
        if ($validated['format'] === 'mp3') {
            $selected['audio_sample_rate'] = isset($validated['audio_sample_rate']) ? (int) $validated['audio_sample_rate'] : null;
            $selected['audio_channels'] = isset($validated['audio_channels']) ? (int) $validated['audio_channels'] : null;
            $selected['audio_normalize'] = $request->boolean('audio_normalize');
        }
        $engineLimits = app(DownloadEngineConfigurationService::class)->current();
        $estimatedFilesize = (int) ($selected['estimated_filesize'] ?? $selected['filesize'] ?? $selected['filesize_approx'] ?? 0);
        $estimatedDuration = (int) ($metadata['duration'] ?? 0);
        if ($estimatedFilesize > 0 && $engineLimits['max_file_size'] > 0 && $estimatedFilesize > $engineLimits['max_file_size'] * 1024 * 1024) {
            return $this->structuredError($request, 'This file is larger than the configured processing limit. Choose a smaller available quality.', 'file_size_limit', 'file_size_limit', $validated['url'], $site['name'] ?? '', 422, 'download');
        }
        if ($estimatedDuration > 0 && $engineLimits['max_duration'] > 0 && $estimatedDuration > $engineLimits['max_duration']) {
            return $this->structuredError($request, 'This video is longer than the configured processing limit.', 'processing_timeout', 'processing_timeout', $validated['url'], $site['name'] ?? '', 422, 'download');
        }
        $user = auth('web')->user();
        if ($user) {
            $activeDownloads = DownloadJob::query()->where('user_id', $user->id)->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->count();
            if ($limitError = $entitlements->downloadLimitError($user, $metadata, $selected ?: [], $activeDownloads)) {
                return $this->structuredError($request, $limitError, $limitError, 'rate_limited', $validated['url'], $site['name'] ?? '', 429, 'download');
            }
        }
        $formatAccess = $entitlements->resolve(in_array($validated['format'], ['srt', 'vtt', 'txt'], true) ? 'format.subtitle' : 'format.'.$validated['format'], $user);
        if (! $formatAccess['allowed']) {
            return response()->json(['status' => 'error', 'code' => 'feature_locked', 'feature' => $formatAccess, 'message' => $formatAccess['upgrade_message']], 403);
        }
        $optionFeatureKey = $entitlements->optionFeatureKey($validated['format'], $selected ?: []);
        $optionAccess = $optionFeatureKey ? $entitlements->resolve($optionFeatureKey, $user) : $formatAccess;
        if (! $optionAccess['allowed']) {
            return response()->json(['status' => 'error', 'code' => 'feature_locked', 'feature' => $optionAccess, 'message' => $optionAccess['upgrade_message']], 403);
        }
        $engineProviderId = $metadata['_engine_provider_id'] ?? null;
        $sourceFormatId = (string) ($selected['source_format_id'] ?? $validated['format_id']);
        $processing = [
            'mode' => (string) ($selected['processing_mode'] ?? 'native'),
            'resolution_identifier' => $selected['resolution_identifier'] ?? null,
            'target_width' => (int) ($selected['target_width'] ?? 0),
            'target_height' => (int) ($selected['target_height'] ?? 0),
            'source_height' => (int) ($selected['source_height'] ?? $selected['height'] ?? 0),
            'source_width' => (int) ($selected['source_width'] ?? $selected['width'] ?? 0),
            'feature_key' => $optionFeatureKey,
            'source_format_id' => $sourceFormatId,
            'source_has_audio' => $this->optionHasAudio($selected),
            'audio_bitrate' => (int) ($selected['bitrate'] ?? 0),
            'audio_sample_rate' => (int) ($selected['audio_sample_rate'] ?? 0) ?: null,
            'audio_channels' => (int) ($selected['audio_channels'] ?? 0) ?: null,
            'audio_normalize' => (bool) ($selected['audio_normalize'] ?? false),
            'subtitle_timestamps' => $request->boolean('subtitle_timestamps', true),
            'subtitle_line_breaks' => (string) ($validated['subtitle_line_breaks'] ?? 'preserve'),
            'estimated_filesize' => $estimatedFilesize,
            'duration_seconds' => (int) ($metadata['duration'] ?? 0),
            'subtitle_language' => $selected['language'] ?? null,
            'subtitle_source_type' => $selected['source_type'] ?? null,
            'subtitle_extension' => $selected['extension'] ?? null,
        ];
        if ($validated['format'] === 'mp3' && (int) $processing['audio_bitrate'] < 1) {
            return $this->structuredError($request, 'Choose an available MP3 bitrate before downloading.', 'audio_bitrate_required', 'audio_bitrate_required', $validated['url'], $site['name'] ?? '', 422, 'download');
        }
        unset($metadata['_engine_provider_id']);
        $reuseFingerprint = $reuse->fingerprint($validated['url'], $validated['format'], $validated['format_id'], $selected ?: []);
        $requestFingerprint = $reuse->requestFingerprint($reuseFingerprint, $user?->id);

        try {
            $transaction = function () use ($validated, $metadata, $site, $selected, $processing, $reuseFingerprint, $requestFingerprint, $engineProviderId, $entitlements, $reuse, $user): array {
                $userId = auth('web')->id();
                if ($userId) {
                    DB::table('users')->where('id', $userId)->lockForUpdate()->first();
                }

                $existing = DownloadJob::query()->where('request_fingerprint', $requestFingerprint)->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->latest('id')->first();
                if ($existing) {
                    return [$existing, false, false];
                }

                if ($reuse->duplicatePreventionEnabled()) {
                    $active = DownloadJob::query()->where('reuse_fingerprint', $reuseFingerprint)->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->latest('id')->first();
                    if ($active) {
                        $waiting = DownloadJob::create([
                            'user_id' => $userId,
                            'engine_provider_id' => $engineProviderId,
                            'url' => $validated['url'],
                            'source_platform' => $metadata['platform'] ?? $site['name'],
                            'title' => $metadata['title'] ?? null,
                            'thumbnail_url' => $metadata['thumbnail'] ?? null,
                            'format' => $validated['format'],
                            'quality' => $selected['label'] ?? null,
                            'format_id' => $validated['format_id'],
                            'status' => $active->status,
                            'progress' => $active->progress,
                            'request_fingerprint' => $requestFingerprint,
                            'reuse_fingerprint' => $reuseFingerprint,
                            'metadata' => array_merge($metadata, ['shared_job_id' => $active->id, 'processing' => $processing]),
                        ]);
                        $reuse->record('duplicate_wait', $waiting);

                        return [$waiting, false, false];
                    }
                }

                $reuseAllowed = $reuse->enabled() && $entitlements->can('download.reuse', $user);
                $reusableQuery = DownloadJob::query()->where('reuse_fingerprint', $reuseFingerprint)->where('status', 'completed')->latest('id');
                if (! $reuse->sharedReuseEnabled() || ! $reuse->canShare($metadata)) {
                    $userId ? $reusableQuery->where('user_id', $userId) : $reusableQuery->whereNull('user_id');
                }
                $reusable = $reuseAllowed ? $reusableQuery->first() : null;
                if ($reusable && $reuse->isReusable($reusable)) {
                    $sameOwner = (int) $reusable->user_id === (int) $userId || ($reusable->user_id === null && $userId === null);
                    if ($sameOwner) {
                        $reuse->record('reuse_hit', $reusable);

                        return [$reusable, false, true];
                    }

                    $reusedJob = DownloadJob::create([
                        'user_id' => $userId,
                        'engine_provider_id' => $reusable->engine_provider_id,
                        'url' => $validated['url'],
                        'source_platform' => $reusable->source_platform,
                        'title' => $reusable->title,
                        'thumbnail_url' => $reusable->thumbnail_url,
                        'format' => $reusable->format,
                        'quality' => $reusable->quality,
                        'format_id' => $reusable->format_id,
                        'file_size' => $reusable->file_size,
                        'status' => 'completed',
                        'progress' => 100,
                        'completed_at' => $reusable->completed_at,
                        'file_path' => $reusable->file_path,
                        'file_expires_at' => $reusable->file_expires_at,
                        'request_fingerprint' => $requestFingerprint,
                        'reuse_fingerprint' => $reuseFingerprint,
                        'metadata' => array_merge($reusable->metadata ?? [], ['reused_from_job_id' => $reusable->id]),
                    ]);
                    $reuse->record('reuse_hit', $reusedJob);

                    return [$reusedJob, false, true];
                }

                $job = DownloadJob::create([
                    'user_id' => $userId,
                    'engine_provider_id' => $engineProviderId,
                    'url' => $validated['url'],
                    'source_platform' => $metadata['platform'] ?? $site['name'],
                    'title' => $metadata['title'] ?? null,
                    'thumbnail_url' => $metadata['thumbnail'] ?? null,
                    'format' => $validated['format'],
                    'quality' => $selected['label'] ?? null,
                    'format_id' => $validated['format_id'],
                    'status' => 'queued',
                    'queued_at' => now(),
                    'progress' => 0,
                    'retry_limit' => (int) config('download_engine.retry_limit', 2),
                    'request_fingerprint' => $requestFingerprint,
                    'reuse_fingerprint' => $reuseFingerprint,
                    'metadata' => array_merge($metadata, ['engine_job_id' => null, 'canonical_source_identity' => app(VideoUrlNormalizer::class)->sourceIdentity($validated['url']), 'processing' => $processing]),
                ]);
                $job->update(['metadata' => array_merge($job->metadata ?? [], ['engine_job_id' => (string) $job->id])]);

                $reuse->record('new_processing', $job);

                return [$job, true, false];
            };
            $transaction = $reuse->duplicatePreventionEnabled()
                ? fn (): array => Cache::lock('download-processing:'.$reuseFingerprint, 30)->block(5, fn (): array => DB::transaction($transaction))
                : fn (): array => DB::transaction($transaction);
            [$job, $created, $reused] = $transaction();

            if ($created) {
                ProcessDownloadJob::dispatch($job);
            }
        } catch (\Throwable $exception) {
            report($exception);

            return $this->structuredError($request, 'The download could not be queued. Please try again later.', 'temporary_server_error', 'temporary_server_error', $validated['url'], $site['name'] ?? '', 503, 'download');
        }

        return response()->json([
            'status' => 'success',
            'job_id' => $job->id,
            'engine_job_id' => (string) $job->id,
            'state' => $job->status,
            'reused' => $reused,
            'status_url' => $signedUrls->temporary('downloads.status', now()->addHours(2), ['download' => $job]),
            'download_url' => $signedUrls->temporary('downloads.file', now()->addHours(2), ['download' => $job]),
            'preview_url' => $signedUrls->temporary('downloads.preview', now()->addHours(2), ['download' => $job]),
            'cancel_url' => $signedUrls->temporary('downloads.cancel', now()->addHours(2), ['download' => $job]),
            'filename' => $this->outputFilename($job),
            'filesize' => $job->file_size,
            'average_speed_bytes' => data_get($job->metadata, 'processing.average_speed_bytes'),
            'processing_duration_ms' => $job->processing_duration_ms,
        ]);
    }

    public function status(DownloadJob $download, MediaValidationService $media, MediaSignedUrlService $signedUrls): JsonResponse
    {
        abort_if($this->isUnauthorizedDownload($download), 403, 'You cannot access this download.');
        $download = $this->syncSharedDownload($download);
        abort_if($download->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');

        if (in_array($download->status, ['pending', 'queued'], true)
            && $download->created_at?->lte(now()->subSeconds(max(30, (int) config('download_engine.stale_queue_seconds', 120))))) {
            $download->update([
                'status' => 'failed',
                'error_message' => 'The download worker did not start this job. Please try again.',
                'request_fingerprint' => null,
                'last_heartbeat_at' => now(),
                'metadata' => array_merge($download->metadata ?? [], [
                    'error' => [
                        'code' => 'queue_stalled',
                        'description' => 'The download worker did not start this job. Please try again.',
                        'retryable' => true,
                    ],
                ]),
            ]);
            $download->refresh();
        }

        if ($download->status === 'completed' && $download->file_expires_at?->isPast()) {
            $download->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The download file has expired.', 'request_fingerprint' => null]);
            $download->refresh();
        }
        if ($download->status === 'completed' && $download->file_path) {
            $disk = Storage::disk('local');
            $valid = $disk->exists($download->file_path)
                && $media->isValid($disk->path($download->file_path), (string) $download->format, $download->file_size ? (int) $download->file_size : null);
            if (! $valid) {
                $download->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The stored media failed validation.', 'request_fingerprint' => null]);
                $download->refresh();
            }
        }
        if ($download->status === 'completed' && ! $download->file_path && data_get($download->metadata, 'engine_result.validated') !== true) {
            $download->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The remote media was completed without validation.', 'request_fingerprint' => null]);
            $download->refresh();
        }

        $downloadUrl = $download->status === 'completed'
            ? $signedUrls->temporary('downloads.file', now()->addHours(2), ['download' => $download])
            : null;

        $previewUrl = $download->status === 'completed'
            ? $signedUrls->temporary('downloads.preview', now()->addHours(2), ['download' => $download])
            : null;

        $processing = is_array(data_get($download->metadata, 'processing')) ? data_get($download->metadata, 'processing') : [];

        return response()->json(['status' => 'success', 'data' => [
            'job_id' => (string) $download->id,
            'status' => $download->status,
            'progress' => (float) $download->progress,
            'filesize' => $download->file_size,
            'filename' => $this->outputFilename($download),
            'error' => $download->error_message,
            'error_details' => data_get($download->metadata, 'error'),
            'stage' => $processing['stage'] ?? $download->status,
            'downloaded_bytes' => $processing['downloaded_bytes'] ?? null,
            'total_bytes' => $processing['total_bytes'] ?? null,
            'speed_bytes' => $processing['speed_bytes'] ?? null,
            'average_speed_bytes' => $processing['average_speed_bytes'] ?? null,
            'eta_seconds' => $processing['eta_seconds'] ?? null,
            'elapsed_seconds' => $processing['elapsed_seconds'] ?? ($download->processing_duration_ms ? round($download->processing_duration_ms / 1000, 2) : null),
            'processing_duration_ms' => $download->processing_duration_ms,
            'download_url' => $downloadUrl,
            'preview_url' => $previewUrl,
        ]]);
    }

    public function file(DownloadJob $download, DownloadEngineClient $engine, DownloadEntitlementService $entitlements, MediaValidationService $media): StreamedResponse|JsonResponse
    {
        abort_if($this->isUnauthorizedDownload($download), 403, 'You cannot access this download.');
        $download = $this->syncSharedDownload($download);
        $sourceDownload = $this->sharedSource($download) ?? $download;
        abort_if($download->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');
        abort_if($sourceDownload->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');

        $user = auth('web')->user();
        $downloadFormat = (string) ($download->format ?: 'mp4');
        $formatAccess = $entitlements->resolve(in_array($downloadFormat, ['srt', 'vtt', 'txt'], true) ? 'format.subtitle' : 'format.'.$downloadFormat, $user);
        abort_unless($formatAccess['allowed'], 403, $formatAccess['upgrade_message']);
        $qualityFeature = data_get($download->metadata, 'processing.feature_key')
            ?: $entitlements->optionFeatureKey((string) ($download->format ?: 'mp4'), ['label' => $download->quality]);
        if ($qualityFeature) {
            $qualityAccess = $entitlements->resolve($qualityFeature, $user);
            abort_unless($qualityAccess['allowed'], 403, $qualityAccess['upgrade_message']);
        }

        if ($sourceDownload->status === 'completed' && $sourceDownload->file_expires_at?->isPast()) {
            $sourceDownload->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The download file has expired.', 'request_fingerprint' => null]);
        }
        if ($sourceDownload->status !== 'completed') {
            return response()->json(['status' => 'error', 'message' => 'The download is not ready yet.'], 409);
        }
        if (! $sourceDownload->file_path && data_get($sourceDownload->metadata, 'engine_result.validated') !== true) {
            return response()->json(['status' => 'error', 'message' => 'The remote download failed media validation. Please download it again.'], 409);
        }

        if ($sourceDownload->file_path && Storage::disk('local')->exists($sourceDownload->file_path)) {
            if (! $media->isValid(Storage::disk('local')->path($sourceDownload->file_path), (string) $sourceDownload->format, $sourceDownload->file_size ? (int) $sourceDownload->file_size : null)) {
                $sourceDownload->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The stored media failed validation.', 'request_fingerprint' => null]);

                return response()->json(['status' => 'error', 'message' => 'The download file failed media validation. Please download it again.'], 409);
            }

            return Storage::disk('local')->download($sourceDownload->file_path, $this->outputFilename($sourceDownload), [
                'Content-Type' => $this->mediaType($sourceDownload, Storage::disk('local')->path($sourceDownload->file_path)),
                'Cache-Control' => 'private, no-store',
            ]);
        }

        try {
            $response = $engine->file((string) $sourceDownload->id);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['status' => 'error', 'message' => 'The download file is temporarily unavailable.'], 503);
        }

        $body = $response->getBody();
        $filename = $this->outputFilename($download, basename((string) $response->getHeaderLine('Content-Disposition')));

        $headers = ['Content-Type' => $response->getHeaderLine('Content-Type') ?: 'application/octet-stream', 'Cache-Control' => 'private, no-store'];
        if ($response->getHeaderLine('Content-Length') !== '') {
            $headers['Content-Length'] = $response->getHeaderLine('Content-Length');
        }

        return response()->streamDownload(function () use ($body): void {
            while (! $body->eof()) {
                echo $body->read(1024 * 1024);
            }
        }, $filename, $headers);
    }

    public function preview(Request $request, DownloadJob $download, DownloadEngineClient $engine, DownloadEntitlementService $entitlements, MediaValidationService $media): StreamedResponse|JsonResponse
    {
        abort_if($this->isUnauthorizedDownload($download), 403, 'You cannot access this download.');
        $download = $this->syncSharedDownload($download);
        $sourceDownload = $this->sharedSource($download) ?? $download;
        abort_if($download->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');
        abort_if($sourceDownload->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');

        $feature = $download->format === 'mp3' ? 'preview.audio' : 'preview.video';
        if (SiteSetting::query()->where('key', 'download_preview_enabled')->value('value') === '0') {
            return response()->json(['status' => 'error', 'message' => 'Preview is currently unavailable.'], 403);
        }
        if (! $entitlements->can($feature, auth('web')->user())) {
            return response()->json(['status' => 'error', 'message' => $entitlements->resolve($feature, auth('web')->user())['upgrade_message']], 403);
        }
        if ($sourceDownload->status === 'completed' && $sourceDownload->file_expires_at?->isPast()) {
            $sourceDownload->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The download file has expired.', 'request_fingerprint' => null]);
        }
        if ($sourceDownload->status !== 'completed') {
            return response()->json(['status' => 'error', 'message' => 'The download is not ready for preview.'], 409);
        }
        if (! $sourceDownload->file_path && data_get($sourceDownload->metadata, 'engine_result.validated') !== true) {
            return response()->json(['status' => 'error', 'message' => 'The remote preview failed media validation. Please download it again.'], 409);
        }

        if ($sourceDownload->file_path && Storage::disk('local')->exists($sourceDownload->file_path)) {
            $absolutePath = Storage::disk('local')->path($sourceDownload->file_path);
            if (! $media->isValid($absolutePath, (string) $sourceDownload->format, $sourceDownload->file_size ? (int) $sourceDownload->file_size : null)) {
                $sourceDownload->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The stored media failed validation.', 'request_fingerprint' => null]);

                return response()->json(['status' => 'error', 'message' => 'The preview file failed media validation. Please download it again.'], 409);
            }

            $size = filesize($absolutePath) ?: 0;
            $start = 0;
            $end = max(0, $size - 1);
            $status = 200;
            if ($range = $request->header('Range')) {
                if (! preg_match('/bytes=(\d*)-(\d*)/i', $range, $matches)) {
                    return response('', 416, ['Content-Range' => 'bytes */'.$size]);
                }
                if ($matches[1] === '') {
                    $start = max(0, $size - min((int) $matches[2], $size));
                } else {
                    $start = (int) $matches[1];
                    $end = $matches[2] === '' ? $end : (int) $matches[2];
                }
                if ($start > $end || $start >= $size) {
                    return response('', 416, ['Content-Range' => 'bytes */'.$size]);
                }
                $end = min($end, $size - 1);
                $status = 206;
            }
            $length = $end - $start + 1;
            $handle = fopen($absolutePath, 'rb');
            if ($handle === false) {
                return response()->json(['status' => 'error', 'message' => 'The preview file is temporarily unavailable.'], 503);
            }
            fseek($handle, $start);
            $headers = ['Accept-Ranges' => 'bytes', 'Content-Length' => (string) $length, 'Content-Type' => $this->mediaType($sourceDownload, $absolutePath), 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store'];
            if ($status === 206) {
                $headers['Content-Range'] = 'bytes '.$start.'-'.$end.'/'.$size;
            }

            return response()->stream(function () use ($handle, $length): void {
                $remaining = $length;
                while ($remaining > 0 && ! feof($handle)) {
                    $chunk = fread($handle, min(1024 * 1024, $remaining));
                    if ($chunk === false || $chunk === '') {
                        break;
                    }
                    echo $chunk;
                    $remaining -= strlen($chunk);
                    flush();
                }
                fclose($handle);
            }, $status, $headers);
        }

        try {
            $response = $engine->file((string) $sourceDownload->id);
            $body = $response->getBody();

            $headers = ['Content-Type' => $response->getHeaderLine('Content-Type') ?: $this->mediaType($sourceDownload), 'Content-Disposition' => 'inline', 'Cache-Control' => 'private, no-store'];
            if ($response->getHeaderLine('Content-Length') !== '') {
                $headers['Content-Length'] = $response->getHeaderLine('Content-Length');
            }

            return response()->stream(function () use ($body): void {
                while (! $body->eof()) {
                    echo $body->read(1024 * 1024);
                }
            }, 200, $headers);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json(['status' => 'error', 'message' => 'The preview file is temporarily unavailable.'], 503);
        }
    }

    public function cancel(DownloadJob $download, DownloadEngineClient $engine): JsonResponse
    {
        abort_if($this->isUnauthorizedDownload($download), 403, 'You cannot access this download.');

        if ($this->sharedSource($download)) {
            $download->update(['status' => 'cancelled', 'cancelled_at' => now(), 'request_fingerprint' => null, 'error_message' => 'Cancelled by the requester.']);

            return response()->json(['status' => 'success', 'message' => 'Download cancelled.']);
        }

        if (in_array($download->status, ['completed', 'failed', 'cancelled', 'expired'], true)) {
            return response()->json(['status' => 'error', 'message' => 'This download cannot be cancelled.'], 409);
        }

        $download->update(['status' => 'cancelled', 'cancelled_at' => now(), 'request_fingerprint' => null, 'error_message' => 'Cancelled by the requester.']);
        try {
            $engine->cancel((string) $download->id);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return response()->json(['status' => 'success', 'message' => 'Download cancelled.']);
    }

    private function analysisError(Request $request, string $message, int $status = 422, ?string $sourceMessage = null, ?string $explicitCode = null, string $url = '', string $platform = ''): RedirectResponse|JsonResponse
    {
        return $this->structuredError($request, $message, $sourceMessage ?: $message, $explicitCode, $url, $platform, $status);
    }

    private function structuredError(Request $request, string $message, string $sourceMessage, ?string $explicitCode, string $url, string $platform, int $status = 422, string $context = 'analysis'): RedirectResponse|JsonResponse
    {
        $error = app(DownloadErrorPresenter::class)->present($sourceMessage, $context, $explicitCode);
        if (Schema::hasTable('download_error_logs')) {
            app(DownloadErrorLogger::class)->record($request, $url, $platform, $error, $context, $error['description'] ?? null, $status);
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => $message, 'error' => $error, 'code' => $error['code']], $status);
        }

        return back()->withInput()->with('download_error', $message);
    }

    private function supportedSite(string $url): ?array
    {
        $host = preg_replace('/^www\./', '', Str::lower((string) parse_url($url, PHP_URL_HOST)));
        $hasConfiguredSites = Schema::hasTable('supported_sites') && SupportedSite::query()->whereNull('archived_at')->exists();
        $sites = $hasConfiguredSites
            ? SupportedSite::query()->where('is_enabled', true)->whereNull('archived_at')->get(['name', 'domain', 'domain_aliases', 'icon', 'logo_path', 'tone'])->map(fn (SupportedSite $site): array => ['name' => $site->name, 'domain' => $site->domain, 'domain_aliases' => $site->domain_aliases ?: [], 'icon' => $site->icon, 'logo_path' => $site->logo_path, 'tone' => $site->tone])->all()
            : config('viddownloader.supported_sites', []);

        return collect($sites)->first(fn (array $site): bool => VideoUrlNormalizer::matchesDomain($host, (string) $site['domain']) || collect($site['domain_aliases'] ?? [])->contains(fn (string $alias): bool => VideoUrlNormalizer::matchesDomain($host, $alias)));
    }

    private function supportedSiteModel(string $url): ?SupportedSite
    {
        $host = preg_replace('/^www\./', '', Str::lower((string) parse_url($url, PHP_URL_HOST)));

        return Schema::hasTable('supported_sites')
            ? SupportedSite::query()->where('is_enabled', true)->whereNull('archived_at')->get()->first(fn (SupportedSite $site): bool => $site->matchesHost($host))
            : null;
    }

    private function analysisCacheKey(string $url): string
    {
        $viewer = auth('web')->id() ?: 'guest';

        return 'video-analysis:'.$viewer.':'.hash('sha256', Str::lower(trim($url)));
    }

    private function sharedSource(DownloadJob $download): ?DownloadJob
    {
        $sourceId = data_get($download->metadata, 'shared_job_id');

        return $sourceId ? DownloadJob::query()->find((int) $sourceId) : null;
    }

    private function syncSharedDownload(DownloadJob $download): DownloadJob
    {
        $source = $this->sharedSource($download);
        if (! $source || (int) $source->id === (int) $download->id) {
            return $download;
        }

        $download->update([
            'status' => $source->status,
            'progress' => $source->progress,
            'file_size' => $source->file_size,
            'file_path' => $source->file_path,
            'completed_at' => $source->completed_at,
            'file_expires_at' => $source->file_expires_at,
            'error_message' => $source->error_message,
        ]);

        return $download->refresh();
    }

    private function publicAnalysisMessage(string $message): string
    {
        $message = Str::lower($message);

        if (Str::contains($message, ['dynamic youtube mix', 'dynamic mix'])) {
            return 'This YouTube Mix could not be loaded as a playlist snapshot. Please try again.';
        }
        if (Str::contains($message, ['temporarily unavailable', 'engine is unavailable', 'processing service'])) {
            return 'Video processing is temporarily unavailable. Please try again shortly.';
        }
        if (Str::contains($message, ['invalid', 'enter a public', 'enter a valid'])) {
            return 'Enter a valid public video URL.';
        }
        if (Str::contains($message, ['unsupported', 'not enabled'])) {
            return 'This platform is not currently supported.';
        }
        if (Str::contains($message, ['restricted', 'prohibited', 'not permitted'])) {
            return 'This video is unavailable or restricted.';
        }
        if (Str::contains($message, ['private video', 'removed', 'unavailable'])) {
            return 'This video is unavailable or restricted.';
        }
        if (Str::contains($message, ['format', 'downloadable'])) {
            return 'No compatible download formats were found for this video.';
        }
        if (Str::contains($message, ['engine', 'extractor', 'provider', 'executable', 'configured', 'timeout'])) {
            return 'The video service is temporarily unavailable. Please try again shortly.';
        }

        return 'Unable to retrieve video information. Please try again.';
    }

    /** @param array<string, mixed> $metadata */
    private function applyPlaylistRestrictions(array $metadata, ContentRestrictionService $restrictions): array
    {
        if (($metadata['is_playlist'] ?? false) !== true || ! is_array($metadata['playlist_items'] ?? null)) {
            return $metadata;
        }

        foreach ($metadata['playlist_items'] as $index => $item) {
            if (! is_array($item) || ($item['availability_status'] ?? 'available') === 'unavailable' || ! filled($item['url'] ?? null)) {
                continue;
            }

            try {
                $restrictions->assertAllowed((string) $item['url'], isSupported: true);
            } catch (VideoAnalysisException $exception) {
                $metadata['playlist_items'][$index]['availability_status'] = 'unavailable';
                $metadata['playlist_items'][$index]['error_code'] = $exception->errorCode ?: 'restricted_video';
                $metadata['playlist_items'][$index]['error_message'] = match ($exception->errorCode) {
                    'private_video' => 'Private or unavailable to this downloader.',
                    'age_restricted' => 'Age-restricted by the source or active content rules.',
                    default => 'Restricted by the source or active content rules.',
                };
                $metadata['playlist_items'][$index]['video_options'] = [];
                $metadata['playlist_items'][$index]['audio_options'] = [];
                $metadata['playlist_items'][$index]['subtitle_options'] = [];
            }
        }

        $availableItem = collect($metadata['playlist_items'])->first(fn (mixed $item): bool => is_array($item) && ($item['availability_status'] ?? null) === 'available' && (! empty($item['video_options']) || ! empty($item['audio_options'])));
        if (is_array($availableItem)) {
            $metadata['video_options'] = $availableItem['video_options'] ?? $metadata['video_options'] ?? [];
            $metadata['audio_options'] = $availableItem['audio_options'] ?? $metadata['audio_options'] ?? [];
            $metadata['subtitle_options'] = $availableItem['subtitle_options'] ?? $metadata['subtitle_options'] ?? [];
        } else {
            $metadata['video_options'] = [];
            $metadata['audio_options'] = [];
            $metadata['subtitle_options'] = [];
        }
        $metadata['playlist_available_count'] = collect($metadata['playlist_items'])->filter(fn (mixed $item): bool => is_array($item) && ($item['availability_status'] ?? null) === 'available' && (! empty($item['video_options']) || ! empty($item['audio_options'])))->count();

        return $metadata;
    }

    /** @param array<string, mixed> $metadata */
    private function assertUsableAnalysis(array $metadata): void
    {
        if (($metadata['is_playlist'] ?? false) === true) {
            if (empty($metadata['playlist_items'])) {
                throw new VideoAnalysisException('This playlist did not return any entries.', codeName: 'invalid_media_url');
            }

            return;
        }

        if (empty($metadata['video_options']) && empty($metadata['audio_options']) && empty($metadata['subtitle_options'])) {
            throw new VideoAnalysisException('This link did not resolve to an individual media item with usable formats.', codeName: 'invalid_media_url');
        }
    }

    private function downloadLimitError(Request $request, CustomerSubscriptionService $subscriptions): ?JsonResponse
    {
        $user = auth('web')->user();
        if (! Schema::hasTable('site_settings')) {
            return null;
        }

        $settings = SiteSetting::query()->whereIn('key', ['allow_guest_downloads', 'free_download_limit', 'max_concurrent_downloads'])->pluck('value', 'key');
        if (! $user && ($settings['allow_guest_downloads'] ?? '1') !== '1') {
            return response()->json(['status' => 'error', 'message' => 'Guest downloads are disabled. Please sign in to continue.'], 401);
        }

        if (Schema::hasTable('download_jobs')) {
            $activeDownloads = DownloadJob::query()->whereIn('status', ['pending', 'analyzing', 'queued', 'downloading', 'processing'])->count();
            $concurrentLimit = max(1, (int) ($settings['max_concurrent_downloads'] ?? 2));
            if ($activeDownloads >= $concurrentLimit) {
                return response()->json(['status' => 'error', 'message' => 'The downloader is at its current capacity. Please try again shortly.'], 429);
            }
        }

        if (! $user || ! Schema::hasTable('download_jobs')) {
            return null;
        }

        $subscription = $subscriptions->activeSubscription($user);
        $limit = $subscription?->plan?->download_limit;
        if ($subscription?->plan?->slug === 'free') {
            $limit = (int) ($settings['free_download_limit'] ?? $limit ?? 5);
        }
        if ($limit === null) {
            return null;
        }

        $today = today();
        $used = $user->downloads()
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $today->copy()->addDay())
            ->count();
        if ($used < $limit) {
            return null;
        }

        return response()->json(['status' => 'error', 'message' => 'Your daily download limit has been reached. Upgrade your plan or try again tomorrow.'], 429);
    }

    private function restrictedUser(): bool
    {
        $user = auth('web')->user();

        return $user !== null && $user->isRestricted();
    }

    private function isUnauthorizedDownload(DownloadJob $download): bool
    {
        $user = auth('web')->user();

        return $download->user_id !== null && ($user === null || (int) $download->user_id !== (int) $user->id);
    }

    /** @return array{cues: list<array{start: float, end: float, timestamp: string, text: string}>, text: string, duration_seconds: float} */
    private function parseSubtitlePreview(string $content): array
    {
        $cues = [];
        $blocks = preg_split('/\R{2,}/', trim($content)) ?: [];
        foreach ($blocks as $block) {
            $lines = array_values(array_filter(preg_split('/\R/', trim($block)) ?: [], fn (string $line): bool => trim($line) !== ''));
            $timingIndex = null;
            foreach ($lines as $index => $line) {
                if (preg_match('/((?:\d{2}:)?\d{2}:\d{2}[,.]\d{3})\s+-->\s+((?:\d{2}:)?\d{2}:\d{2}[,.]\d{3})/', $line, $matches)) {
                    $timingIndex = $index;
                    break;
                }
            }
            if ($timingIndex === null || ! isset($matches[1], $matches[2])) {
                continue;
            }
            $text = trim(strip_tags(implode(' ', array_slice($lines, $timingIndex + 1))));
            if ($text === '') {
                continue;
            }
            $start = $this->subtitleTimestampSeconds($matches[1]);
            $end = $this->subtitleTimestampSeconds($matches[2]);
            $cues[] = ['start' => $start, 'end' => $end, 'timestamp' => $this->subtitleTimestampLabel($start), 'text' => $text];
        }

        return ['cues' => $cues, 'text' => implode("\n", array_column($cues, 'text')), 'duration_seconds' => $cues === [] ? 0 : (float) max(array_column($cues, 'end'))];
    }

    private function subtitleTimestampSeconds(string $timestamp): float
    {
        $parts = explode(':', str_replace(',', '.', $timestamp));
        $seconds = (float) array_pop($parts);
        $minutes = (float) array_pop($parts);

        return (count($parts) ? (float) array_pop($parts) * 3600 : 0) + ($minutes * 60) + $seconds;
    }

    private function subtitleTimestampLabel(float $seconds): string
    {
        $whole = max(0, (int) floor($seconds));
        $hours = intdiv($whole, 3600);
        $minutes = intdiv($whole % 3600, 60);

        return sprintf('%02d:%02d:%02d', $hours, $minutes, $whole % 60);
    }

    private function mediaType(DownloadJob $download, ?string $absolutePath = null): string
    {
        return ($absolutePath ? (mime_content_type($absolutePath) ?: null) : null)
            ?: match (Str::lower((string) $download->format)) {
                'mp3' => 'audio/mpeg',
                'webm' => 'video/webm',
                'srt', 'vtt', 'txt' => 'text/plain; charset=utf-8',
                default => 'video/mp4',
            };
    }

    private function outputFilename(DownloadJob $download, ?string $fallback = null): string
    {
        $title = trim((string) ($download->title ?: 'download'));
        $title = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $title), '-.');
        $title = $title !== '' ? $title : 'download';
        $format = Str::lower((string) ($download->format ?: 'mp4'));
        $processing = is_array(data_get($download->metadata, 'processing')) ? data_get($download->metadata, 'processing') : [];
        $media = is_array(data_get($download->metadata, 'engine_result.media')) ? data_get($download->metadata, 'engine_result.media') : [];
        $video = collect($media['streams'] ?? [])->first(fn (mixed $stream): bool => is_array($stream) && ($stream['codec_type'] ?? null) === 'video');
        $height = (int) ($video['height'] ?? $processing['source_height'] ?? $processing['target_height'] ?? 0);
        $audioBitrate = (int) ($processing['audio_bitrate'] ?? 0);
        $descriptor = in_array($format, ['srt', 'vtt', 'txt'], true)
            ? 'subtitles'
            : ($format === 'mp3'
            ? ($audioBitrate > 0 ? $audioBitrate.'kbps' : 'audio')
            : ($height > 0 ? $height.'p' : 'video'));
        $extension = in_array($format, ['mp3', 'mp4', 'webm', 'srt', 'vtt', 'txt'], true) ? $format : pathinfo((string) $fallback, PATHINFO_EXTENSION);

        return $title.'-'.$descriptor.'.'.($extension ?: 'mp4');
    }

    /** @param array<string, mixed> $metadata */
    private function decorateMetadata(array $metadata, DownloadEntitlementService $entitlements, DownloadEstimateService $estimates, ?User $user): array
    {
        $metadata['audio_available'] = in_array($metadata['audio_available'] ?? false, [true, 1, '1', 'true'], true)
            || collect($metadata['audio_options'] ?? [])->isNotEmpty()
            || collect($metadata['video_options'] ?? [])->contains(fn (array $option): bool => $this->optionHasAudio($option))
            || collect(data_get($metadata, 'source_capabilities.audio_codecs', []))->filter(fn (mixed $codec): bool => filled($codec) && $codec !== 'none')->isNotEmpty();

        if (empty($metadata['highest_source_quality'])) {
            $metadata['highest_source_quality'] = collect($metadata['video_options'] ?? [])->sortByDesc(fn (array $option): array => [(int) ($option['height'] ?? 0), (int) ($option['width'] ?? 0)])->first();
        }

        foreach (['mp4', 'mp3', 'webm', 'srt', 'vtt', 'txt'] as $format) {
            $metadata['format_access'][$format] = $entitlements->resolve('format.'.$format, $user);
        }
        $subtitleAccess = $entitlements->resolve('format.subtitle', $user);
        foreach ($metadata['subtitle_options'] ?? [] as $index => $option) {
            if (is_array($option)) {
                $metadata['subtitle_options'][$index]['feature_key'] = 'format.subtitle';
                $metadata['subtitle_options'][$index]['access'] = $subtitleAccess;
            }
        }
        $metadata['configured_formats'] = $entitlements->publicFormatOptions($user);
        $metadata['estimates'] = $estimates->summary($metadata);

        if (($metadata['is_playlist'] ?? false) && is_array($metadata['playlist_items'] ?? null)) {
            $metadata['playlist_items'] = array_map(function (array $item) use ($entitlements, $estimates, $subtitleAccess, $user): array {
                if (($item['availability_status'] ?? 'available') !== 'available') {
                    return $item;
                }

                $itemMetadata = [
                    'duration' => $item['duration'] ?? null,
                    'video_options' => is_array($item['video_options'] ?? null) ? $item['video_options'] : [],
                    'audio_options' => is_array($item['audio_options'] ?? null) ? $item['audio_options'] : [],
                ];
                $videoOptions = $entitlements->decorateVideoOptions($itemMetadata['video_options'], $user);
                $audioOptions = $entitlements->decorateAudioOptions($itemMetadata['audio_options'], $user);
                $item['video_options'] = collect($videoOptions)->map(function (array $option) use ($entitlements, $estimates, $itemMetadata, $user): array {
                    $featureKey = $entitlements->optionFeatureKey('mp4', $option);
                    $option['feature_key'] = $featureKey;
                    $option['access'] = $featureKey ? $entitlements->resolve($featureKey, $user) : $entitlements->resolve('format.mp4', $user);

                    return array_merge($option, $estimates->option($itemMetadata, $option, 'mp4'));
                })->values()->all();
                $item['audio_options'] = collect($audioOptions)->map(function (array $option) use ($entitlements, $estimates, $itemMetadata, $user): array {
                    $featureKey = $entitlements->optionFeatureKey('mp3', $option);
                    $option['feature_key'] = $featureKey;
                    $option['access'] = $featureKey ? $entitlements->resolve($featureKey, $user) : $entitlements->resolve('format.mp3', $user);

                    return array_merge($option, $estimates->option($itemMetadata, $option, 'mp3'));
                })->values()->all();
                $item['subtitle_options'] = collect($item['subtitle_options'] ?? [])->map(function (array $option) use ($subtitleAccess): array {
                    $option['feature_key'] = 'format.subtitle';
                    $option['access'] = $subtitleAccess;

                    return $option;
                })->values()->all();
                $item['audio_available'] = $item['audio_options'] !== [] || (bool) ($item['audio_available'] ?? false);

                return $item;
            }, $metadata['playlist_items']);
        }

        // Some engines return only combined video/audio streams. Promote the
        // best such stream to an extraction source before decorating audio
        // options, so configured MP3 bitrate features are exposed uniformly.
        if (($metadata['audio_options'] ?? []) === []) {
            $audioSource = collect($metadata['video_options'] ?? [])->first(fn (array $option): bool => $this->optionHasAudio($option)
                && (string) ($option['value'] ?? '') !== ''
            );
            if ($audioSource) {
                $metadata['audio_options'] = [[
                    'value' => (string) $audioSource['value'],
                    'label' => 'Audio extraction',
                    'bitrate' => isset($audioSource['bitrate']) ? (int) $audioSource['bitrate'] : null,
                    'audio_codec' => $audioSource['audio_codec'],
                    'has_audio' => true,
                    'sample_rate' => $audioSource['sample_rate'] ?? null,
                    'channels' => $audioSource['channels'] ?? null,
                    'container' => $audioSource['container'] ?? $audioSource['extension'] ?? null,
                    'source_format' => $audioSource['source_format'] ?? $audioSource['container'] ?? $audioSource['extension'] ?? null,
                    'size' => $audioSource['size'] ?? null,
                    'filesize' => $audioSource['filesize'] ?? null,
                    'filesize_approx' => $audioSource['filesize_approx'] ?? null,
                    'source_filesize' => $audioSource['source_filesize'] ?? $audioSource['filesize'] ?? null,
                    'source_filesize_approx' => $audioSource['source_filesize_approx'] ?? $audioSource['filesize_approx'] ?? null,
                    'channels' => $audioSource['channels'] ?? null,
                    'processing_mode' => 'extract_audio',
                    'source_format_id' => (string) $audioSource['value'],
                ]];
            }
        }

        foreach (['video_options', 'audio_options'] as $key) {
            $format = $key === 'audio_options' ? 'mp3' : 'mp4';
            $options = $key === 'video_options'
                ? $entitlements->decorateVideoOptions($metadata[$key] ?? [], $user)
                : $entitlements->decorateAudioOptions($metadata[$key] ?? [], $user);
            $metadata[$key] = collect($options)->map(function (array $option) use ($format, $entitlements, $estimates, $metadata, $user): array {
                $featureKey = $entitlements->optionFeatureKey($format, $option);
                $option['feature_key'] = $featureKey;
                $option['access'] = $featureKey ? $entitlements->resolve($featureKey, $user) : $entitlements->resolve('format.'.$format, $user);
                $option = array_merge($option, $estimates->option($metadata, $option, $format));

                return $option;
            })->values()->all();
        }

        $metadata['audio_available'] = $metadata['audio_available'] || collect($metadata['audio_options'] ?? [])->isNotEmpty();

        $previewAccess = $entitlements->resolve('preview.video', $user);
        $previewEnabled = ! Schema::hasTable('site_settings') || SiteSetting::query()->where('key', 'download_preview_enabled')->value('value') !== '0';
        if ($previewEnabled && ($previewAccess['allowed'] ?? false)) {
            $metadata['preview_embed_url'] = $this->previewEmbedUrl((string) ($metadata['webpage_url'] ?? ''));
        }

        return $metadata;
    }

    /** @param array<string, mixed> $option */
    private function optionHasAudio(array $option): bool
    {
        $codec = collect([$option['audio_codec'] ?? null, $option['acodec'] ?? null])
            ->map(fn (mixed $value): string => strtolower(trim((string) $value)))
            ->first(fn (string $value): bool => $value !== '' && $value !== 'none')
            ?: '';

        return in_array($option['has_audio'] ?? false, [true, 1, '1', 'true'], true)
            || ($codec !== '' && $codec !== 'none');
    }

    private function previewEmbedUrl(string $sourceUrl): ?string
    {
        $parsed = parse_url($sourceUrl);
        $host = Str::lower((string) ($parsed['host'] ?? ''));
        $path = trim((string) ($parsed['path'] ?? ''), '/');
        $videoId = null;

        parse_str((string) ($parsed['query'] ?? ''), $query);

        if (in_array($host, ['youtube.com', 'www.youtube.com', 'm.youtube.com'], true)) {
            if (in_array(Str::before($path, '/'), ['shorts', 'live', 'embed'], true)) {
                $videoId = Str::after($path, '/');
            } else {
                $videoId = $query['v'] ?? null;
            }
        } elseif (in_array($host, ['youtu.be', 'www.youtu.be'], true)) {
            $videoId = Str::before($path, '/');
        } elseif (in_array($host, ['vimeo.com', 'www.vimeo.com'], true) && preg_match('/^\d+$/', $path)) {
            return 'https://player.vimeo.com/video/'.$path.'?title=0&byline=0&portrait=0';
        }

        if (! is_string($videoId) || ! preg_match('/^[A-Za-z0-9_-]{6,32}$/', $videoId)) {
            return null;
        }

        return 'https://www.youtube.com/embed/'.rawurlencode($videoId).'?autoplay=1&controls=1&modestbranding=1&playsinline=1&rel=0';
    }
}
