<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessDownloadJob;
use App\Models\AdminActivityLog;
use App\Models\DownloadErrorLog;
use App\Models\DownloadJob;
use App\Models\RestrictedVideoUrl;
use App\Models\SupportedSite;
use App\Services\ContentRestrictionService;
use App\Services\DownloadEngineClient;
use App\Services\DownloadProviderManager;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DownloadController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->boolean('show_failed')) {
            return redirect()->route('admin.downloads.failed-requests', $request->except('show_failed'));
        }

        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $downloads = DownloadJob::query()->with('user:id,name,email')->when($search, fn ($query) => $query->where(fn ($inner) => $inner->where('title', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%")->orWhereHas('user', fn ($user) => $user->where('email', 'like', "%{$search}%"))))->when(in_array($status, ['pending', 'analyzing', 'queued', 'downloading', 'processing', 'completed', 'failed', 'cancelled', 'expired'], true), fn ($query) => $query->where('status', $status))->latest()->paginate(15)->withQueryString();
        $failedErrorCount = DownloadErrorLog::query()->count();
        $errorLogs = DownloadErrorLog::query()->latest()->limit(5)->get();

        return view('admin.downloads.index', compact('downloads', 'search', 'status', 'errorLogs', 'failedErrorCount'));
    }

    public function failedRequests(Request $request): View
    {
        $query = DownloadErrorLog::query()->with('user:id,name,email');
        $search = trim($request->string('q')->toString());
        $platform = trim($request->string('platform')->toString());
        $errorCode = trim($request->string('error_code')->toString());

        $query->when($search, fn ($builder) => $builder->where(fn ($inner) => $inner->where('source_platform', 'like', "%{$search}%")->orWhere('error_code', 'like', "%{$search}%")->orWhere('message', 'like', "%{$search}%")->orWhere('url', 'like', "%{$search}%")))
            ->when($platform, fn ($builder) => $builder->where('source_platform', $platform))
            ->when($errorCode, fn ($builder) => $builder->where('error_code', $errorCode))
            ->when($request->filled('from'), fn ($builder) => $builder->whereDate('created_at', '>=', $request->date('from')))
            ->when($request->filled('to'), fn ($builder) => $builder->whereDate('created_at', '<=', $request->date('to')));

        return view('admin.downloads.failed-requests', [
            'failedRequests' => $query->latest()->paginate(25)->withQueryString(),
            'search' => $search,
            'platform' => $platform,
            'errorCode' => $errorCode,
            'platforms' => DownloadErrorLog::query()->whereNotNull('source_platform')->distinct()->orderBy('source_platform')->pluck('source_platform'),
            'errorCodes' => DownloadErrorLog::query()->distinct()->orderBy('error_code')->pluck('error_code'),
            'stats' => [
                'total' => DownloadErrorLog::query()->count(),
                'today' => DownloadErrorLog::query()->whereDate('created_at', today())->count(),
                'network' => DownloadErrorLog::query()->whereIn('error_code', ['network_error', 'source_network_error', 'engine_unavailable'])->count(),
                'restricted' => DownloadErrorLog::query()->whereIn('error_code', ['restricted_video', 'private_video'])->count(),
                'unsupported' => DownloadErrorLog::query()->whereIn('error_code', ['unsupported_platform', 'format_unavailable'])->count(),
            ],
        ]);
    }

    public function failedRequest(DownloadErrorLog $errorLog): View
    {
        return view('admin.downloads.failed-request-show', [
            'errorLog' => $errorLog->load('user:id,name,email'),
            'metadata' => collect($errorLog->metadata ?? [])->except(['token', 'secret', 'api_key'])->all(),
        ]);
    }

    public function exportFailedRequests(Request $request): StreamedResponse
    {
        $query = DownloadErrorLog::query()->latest();

        return response()->streamDownload(function () use ($query): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'Source platform', 'URL', 'User', 'Error code', 'Context', 'Reason', 'Received']);
            $query->lazyById(500)->each(function (DownloadErrorLog $error) use ($handle): void {
                fputcsv($handle, [$error->id, $error->source_platform, $error->url, $error->user_id ?: 'Guest', $error->error_code, $error->context, $error->message, $error->created_at?->toIso8601String()]);
            });
            fclose($handle);
        }, 'saveclipp-failed-requests.csv', ['Content-Type' => 'text/csv']);
    }

    public function retryFailedRequest(DownloadErrorLog $errorLog, Request $request): RedirectResponse
    {
        abort_unless((bool) data_get($errorLog->metadata, 'retryable'), 422, 'This failed request is not safe to retry automatically.');
        $downloadId = data_get($errorLog->metadata, 'download_job_id');
        $download = $downloadId ? DownloadJob::query()->find($downloadId) : null;
        abort_unless($download?->status === 'failed', 422, 'This request has no failed download job available for retry.');

        $this->retry($download, $request);

        return back()->with('notice', 'The recoverable request was queued again.');
    }

    public function show(DownloadJob $download): View
    {
        $download->load(['user:id,name,email', 'user.subscriptions.plan:id,name']);
        $fileDisk = $this->fileDisk($download);
        $fileAvailable = $fileDisk !== null;
        $metadata = $download->metadata ?? [];
        $sourceHost = $this->normalizeHost((string) parse_url((string) $download->url, PHP_URL_HOST));
        $platform = SupportedSite::query()
            ->where(function ($query) use ($download, $sourceHost): void {
                $query->where('name', $download->source_platform)
                    ->orWhere('domain', $sourceHost);
            })
            ->first();
        $processingLogs = collect($metadata['processing_logs'] ?? [])->filter(fn ($log): bool => is_array($log))->map(fn (array $log): array => $this->redactLog($log))->values();
        $fileExpired = $download->status === 'expired' || $download->file_expires_at?->isPast();
        $sourcePreview = $this->sourcePreview($download, $metadata);
        $timeline = collect([
            ['label' => 'Download requested', 'at' => $download->created_at, 'icon' => 'download'],
            ['label' => 'Source validated', 'at' => $metadata['source_validated_at'] ?? null, 'icon' => 'shield-check'],
            ['label' => 'Metadata retrieved', 'at' => $metadata['metadata_retrieved_at'] ?? null, 'icon' => 'file-search'],
            ['label' => 'Added to queue', 'at' => $download->queued_at, 'icon' => 'list-plus'],
            ['label' => 'Processing started', 'at' => $download->processing_started_at, 'icon' => 'loader-circle'],
            ['label' => 'Processing completed', 'at' => $download->completed_at, 'icon' => 'check-circle-2'],
            ['label' => 'File delivered', 'at' => $metadata['file_delivered_at'] ?? null, 'icon' => 'file-down'],
            ['label' => 'File expired or removed', 'at' => $download->expired_at, 'icon' => 'file-x-2'],
            ['label' => 'Moderation action', 'at' => $download->moderated_at, 'icon' => 'shield-alert'],
        ])->filter(fn (array $event): bool => $event['at'] !== null)->values();

        return view('admin.downloads.show', [
            'download' => $download,
            'platform' => $platform,
            'fileAvailable' => $fileAvailable,
            'fileMissing' => $download->status === 'completed' && ! $fileAvailable,
            'fileExpired' => $fileExpired,
            'sourcePreview' => $sourcePreview,
            'thumbnailUrl' => filter_var($download->thumbnail_url ?: ($metadata['thumbnail'] ?? null), FILTER_VALIDATE_URL) ? ($download->thumbnail_url ?: $metadata['thumbnail']) : null,
            'metadata' => $metadata,
            'processingLogs' => $processingLogs,
            'timeline' => $timeline,
            'canStream' => $fileAvailable && ! $download->isModerationBlocked(),
        ]);
    }

    public function file(Request $request, DownloadJob $download, DownloadEngineClient $engine): Response|StreamedResponse
    {
        $this->assertDeliverable($download);
        $disk = $this->fileDisk($download);
        $name = $this->downloadName($download);

        if ($disk !== null) {
            return $this->streamLocalFile($request, $download, $disk, $request->boolean('preview'));
        }

        try {
            $response = $engine->file((string) $download->id);
            $body = $response->getBody();

            return response()->streamDownload(function () use ($body): void {
                while (! $body->eof()) {
                    echo $body->read(1024 * 1024);
                }
            }, $name, ['Content-Type' => $response->getHeaderLine('Content-Type') ?: 'application/octet-stream']);
        } catch (\Throwable $exception) {
            report($exception);
        }

        abort(404, 'The processed file is no longer available.');
    }

    public function media(Request $request, DownloadJob $download, DownloadEngineClient $engine): Response|StreamedResponse
    {
        $this->assertDeliverable($download);
        $disk = $this->fileDisk($download);

        if ($disk !== null) {
            return $this->streamLocalFile($request, $download, $disk, true);
        }

        try {
            $response = $engine->file((string) $download->id);
            $body = $response->getBody();

            return response()->stream(function () use ($body): void {
                while (! $body->eof()) {
                    echo $body->read(1024 * 1024);
                }
            }, 200, [
                'Content-Type' => $response->getHeaderLine('Content-Type') ?: $this->mimeFor($download),
                'Content-Disposition' => 'inline',
                'Cache-Control' => 'private, no-store',
            ]);
        } catch (\Throwable $exception) {
            report($exception);
        }

        abort(404, 'The preview file is no longer available.');
    }

    public function cancel(DownloadJob $download, DownloadEngineClient $engine, Request $request): RedirectResponse
    {
        abort_unless(in_array($download->status, ['pending', 'analyzing', 'queued', 'downloading', 'processing'], true), 422, 'Only active downloads can be cancelled.');

        $download->update(['status' => 'cancelled', 'cancelled_at' => now(), 'request_fingerprint' => null, 'error_message' => 'Cancelled by an administrator.']);
        try {
            $engine->cancel((string) $download->id);
        } catch (\Throwable $exception) {
            report($exception);
        }
        $this->log($request, 'download.cancelled', $download);

        return back()->with('notice', 'Download processing cancelled.');
    }

    public function refreshMetadata(DownloadJob $download, DownloadProviderManager $providers, ContentRestrictionService $restrictions, Request $request): RedirectResponse
    {
        abort_unless(! in_array($download->status, ['cancelled', 'expired'], true), 422, 'Metadata cannot be refreshed for this record.');
        $metadata = $providers->analyze($download->url);
        $restrictions->assertAllowed($download->url, $metadata, true);
        unset($metadata['_engine_provider_id']);
        $download->update([
            'title' => $metadata['title'] ?? $download->title,
            'thumbnail_url' => $metadata['thumbnail'] ?? $download->thumbnail_url,
            'source_platform' => $metadata['platform'] ?? $download->source_platform,
            'metadata' => array_merge($download->metadata ?? [], $metadata),
        ]);
        $this->log($request, 'download.metadata_refreshed', $download);

        return back()->with('notice', 'Video metadata refreshed.');
    }

    public function moderate(Request $request, DownloadJob $download, ContentRestrictionService $restrictions, DownloadEngineClient $engine, EmailTemplateService $emails): RedirectResponse
    {
        $data = $request->validate([
            'reason' => ['required', Rule::in(['adult', 'copyright', 'illegal', 'violent', 'spam', 'privacy', 'other'])],
            'notes' => ['nullable', 'string', 'max:5000'],
            'scope' => ['required', Rule::in(['video', 'channel', 'domain'])],
            'permanent' => ['sometimes', 'boolean'],
            'expires_at' => ['nullable', 'date', 'after:now'],
            'remove_file' => ['sometimes', 'boolean'],
            'notify_customer' => ['sometimes', 'boolean'],
            'scope_confirmation' => ['sometimes', 'accepted'],
        ]);
        $isPermanent = $request->boolean('permanent');
        if (! $isPermanent && empty($data['expires_at'])) {
            return back()->withErrors(['expires_at' => 'A temporary restriction needs an expiry date.'])->withInput();
        }
        if ($data['scope'] !== 'video' && ! $request->boolean('scope_confirmation')) {
            return back()->withErrors(['scope_confirmation' => 'Confirm the wider restriction scope before continuing.'])->withInput();
        }

        $metadata = $download->metadata ?? [];
        $creatorIdentifier = $restrictions->creatorIdentifier($metadata);
        if ($data['scope'] === 'channel' && $creatorIdentifier === null) {
            return back()->withErrors(['scope' => 'The source channel identifier is unavailable for this record.'])->withInput();
        }

        $restrictionKey = match ($data['scope']) {
            'video' => $restrictions->normalizeUrl($download->url),
            'domain' => $restrictions->normalizeHost((string) parse_url($download->url, PHP_URL_HOST)),
            'channel' => 'channel:'.$creatorIdentifier,
        };
        $existing = RestrictedVideoUrl::query()->where('scope', $data['scope'])->where('normalized_url', $restrictionKey)->where('is_enabled', true)->first();
        abort_if($existing, 422, 'An active restriction already exists for this scope.');

        $restriction = DB::transaction(function () use ($data, $download, $request, $restrictionKey, $creatorIdentifier, $isPermanent): RestrictedVideoUrl {
            $restriction = RestrictedVideoUrl::create([
                'url' => $download->url,
                'normalized_url' => $restrictionKey,
                'scope' => $data['scope'],
                'source_platform' => $download->source_platform,
                'video_identifier' => $this->videoIdentifier($download),
                'creator_identifier' => $creatorIdentifier,
                'reason' => $data['reason'].($data['notes'] ? ': '.$data['notes'] : ''),
                'is_enabled' => true,
                'restriction_expires_at' => $isPermanent ? null : $data['expires_at'],
                'created_by' => $request->user('admin')->id,
            ]);
            $download->update([
                'moderation_status' => 'banned',
                'moderation_reason' => $data['reason'],
                'moderation_notes' => $data['notes'] ?? null,
                'moderation_scope' => $data['scope'],
                'moderation_expires_at' => $isPermanent ? null : $data['expires_at'],
                'moderated_by' => $request->user('admin')->id,
                'moderated_at' => now(),
                'moderation_restriction_type' => RestrictedVideoUrl::class,
                'moderation_restriction_id' => $restriction->id,
            ]);

            return $restriction;
        });

        if ($request->boolean('remove_file')) {
            $this->removeStoredFile($download);
        }
        if ($download->user && $request->boolean('notify_customer')) {
            $email = $emails->queue('admin_user_message', $download->user->email, [
                'user_name' => $download->user->name,
                'email_subject' => 'Your download has been restricted',
                'message' => 'An administrator restricted the download “'.($download->title ?: 'your video').'” because it violated the site content policy. Contact support if you need more information.',
                'company_name' => config('app.name'),
                'support_email' => config('mail.from.address'),
            ], 'Moderation · video restricted');
            $this->log($request, 'download.customer_notification_queued', $download, ['customer_id' => $download->user_id, 'email_queued' => $email !== null]);
        }
        if (in_array($download->status, ['pending', 'analyzing', 'queued', 'downloading', 'processing'], true)) {
            $download->update(['status' => 'cancelled', 'cancelled_at' => now(), 'request_fingerprint' => null, 'error_message' => 'Cancelled because the content was restricted.']);
            try {
                $engine->cancel((string) $download->id);
            } catch (\Throwable $exception) {
                report($exception);
            }
        }
        $this->log($request, 'download.moderated', $download, ['restriction_id' => $restriction->id, 'scope' => $data['scope'], 'reason' => $data['reason']]);

        return back()->with('notice', 'Video restriction saved and future requests are blocked.');
    }

    public function unban(DownloadJob $download, Request $request): RedirectResponse
    {
        if ($download->moderation_restriction_type === RestrictedVideoUrl::class && $download->moderation_restriction_id) {
            RestrictedVideoUrl::query()->whereKey($download->moderation_restriction_id)->update(['is_enabled' => false]);
        }
        $download->update(['moderation_status' => 'not_reviewed', 'moderation_reason' => null, 'moderation_notes' => null, 'moderation_scope' => null, 'moderation_expires_at' => null, 'moderated_by' => $request->user('admin')->id, 'moderated_at' => now()]);
        $this->log($request, 'download.unbanned', $download);

        return back()->with('notice', 'Video restriction removed.');
    }

    public function review(Request $request, DownloadJob $download): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', Rule::in(['approved', 'flagged', 'restricted'])], 'notes' => ['nullable', 'string', 'max:5000']]);
        $download->update(['moderation_status' => $data['status'], 'moderation_reason' => null, 'moderation_notes' => $data['notes'] ?? null, 'moderated_by' => $request->user('admin')->id, 'moderated_at' => now()]);
        $this->log($request, 'download.reviewed', $download, ['status' => $data['status']]);

        return back()->with('notice', 'Moderation status updated.');
    }

    public function deleteFile(DownloadJob $download, Request $request): RedirectResponse
    {
        abort_unless($this->fileDisk($download) !== null, 404, 'The stored file is no longer available.');
        $this->removeStoredFile($download);
        $this->log($request, 'download.file_deleted', $download);

        return back()->with('notice', 'Stored file deleted. The historical download record was retained.');
    }

    public function destroy(DownloadJob $download, Request $request): RedirectResponse
    {
        $id = $download->id;
        $this->removeStoredFile($download);
        $this->log($request, 'download.record_deleted', $download, ['record_id' => $id]);
        $download->delete();

        return redirect()->route('admin.downloads.index')->with('notice', 'Download record deleted.');
    }

    public function retry(DownloadJob $download, Request $request): RedirectResponse
    {
        abort_unless($download->status === 'failed', 422, 'Only failed downloads can be retried.');

        $download->update([
            'status' => 'queued',
            'progress' => 0,
            'error_message' => null,
            'processing_started_at' => null,
            'downloading_at' => null,
            'processing_at' => null,
            'completed_at' => null,
            'processing_duration_ms' => null,
            'retry_attempts' => 0,
            'last_heartbeat_at' => now(),
        ]);
        ProcessDownloadJob::dispatch($download->fresh());
        $this->log($request, 'download.retry_queued', $download);

        return back()->with('notice', 'Download retry queued.');
    }

    public function export(Request $request): StreamedResponse
    {
        $query = DownloadJob::query()->with('user:id,email')->latest();

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['ID', 'User', 'Source', 'Title', 'Format', 'Quality', 'Status', 'Created At']);
            $query->lazyById(500)->each(function (DownloadJob $download) use ($handle) {
                fputcsv($handle, [$download->id, $download->user?->email, $download->source_platform, $download->title, $download->format, $download->quality, $download->status, $download->created_at?->toIso8601String()]);
            });
            fclose($handle);
        }, 'viddownloader-downloads.csv', ['Content-Type' => 'text/csv']);
    }

    private function assertDeliverable(DownloadJob $download): void
    {
        abort_unless($download->status === 'completed', 409, 'The download is not ready for playback or download.');
        if ($download->file_expires_at?->isPast()) {
            $download->update(['status' => 'expired', 'expired_at' => now(), 'error_message' => 'The download file has expired.', 'request_fingerprint' => null]);
            abort(404, 'The processed file has expired.');
        }
        abort_if($download->isModerationBlocked(), 403, 'This video is restricted and cannot be delivered.');
    }

    private function streamLocalFile(Request $request, DownloadJob $download, string $disk, bool $inline): StreamedResponse
    {
        $path = (string) $download->file_path;
        $absolutePath = Storage::disk($disk)->path($path);
        abort_unless(is_file($absolutePath) && is_readable($absolutePath), 404, 'The processed file is no longer available.');

        $size = filesize($absolutePath) ?: 0;
        $start = 0;
        $end = max(0, $size - 1);
        $status = 200;
        $range = $request->header('Range');
        if ($range && preg_match('/bytes=(\d*)-(\d*)/i', $range, $matches)) {
            if ($matches[1] === '' && $matches[2] === '') {
                return response('', 416, ['Content-Range' => 'bytes */'.$size]);
            }
            if ($matches[1] === '') {
                $suffixLength = min((int) $matches[2], $size);
                $start = max(0, $size - $suffixLength);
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
        fseek($handle, $start);
        $name = $this->downloadName($download);
        $headers = [
            'Accept-Ranges' => 'bytes',
            'Content-Length' => (string) $length,
            'Content-Type' => $this->mimeFor($download, $absolutePath),
            'Content-Disposition' => ($inline ? 'inline' : 'attachment').'; filename="'.$name.'"',
            'Cache-Control' => 'private, no-store',
        ];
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

    private function mimeFor(DownloadJob $download, ?string $absolutePath = null): string
    {
        return ($absolutePath ? (mime_content_type($absolutePath) ?: null) : null)
            ?: match (Str::lower((string) $download->format)) {
                'mp3' => 'audio/mpeg',
                'webm' => 'video/webm',
                default => 'video/mp4',
            };
    }

    private function downloadName(DownloadJob $download): string
    {
        $base = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $download->title ?: 'viddownloader-'.$download->id), '-.');

        return ($base ?: 'viddownloader-'.$download->id).'.'.($download->format ?: 'mp4');
    }

    private function removeStoredFile(DownloadJob $download): void
    {
        foreach (['public', 'local'] as $disk) {
            if ($download->file_path && Storage::disk($disk)->exists($download->file_path)) {
                Storage::disk($disk)->delete($download->file_path);
            }
        }
        $download->update(['file_path' => null, 'file_size' => null]);
    }

    private function videoIdentifier(DownloadJob $download): ?string
    {
        $metadata = $download->metadata ?? [];
        foreach (['video_id', 'id', 'source_id', 'video_identifier'] as $key) {
            if (isset($metadata[$key]) && is_scalar($metadata[$key]) && trim((string) $metadata[$key]) !== '') {
                return trim((string) $metadata[$key]);
            }
        }

        return null;
    }

    /**
     * Build a source-backed preview descriptor without touching the processed file.
     *
     * @param  array<string, mixed>  $metadata
     * @return array{can_embed: bool, embed_url: ?string, open_url: ?string, provider: ?string, video_id: ?string}
     */
    private function sourcePreview(DownloadJob $download, array $metadata): array
    {
        $sourceUrl = filter_var($download->url, FILTER_VALIDATE_URL) ? (string) $download->url : null;
        $parsed = $sourceUrl ? parse_url($sourceUrl) : false;
        $host = $this->normalizeHost((string) ($parsed['host'] ?? ''));
        $path = trim((string) ($parsed['path'] ?? ''), '/');
        $videoId = $this->videoIdentifier($download);
        $query = [];
        parse_str((string) ($parsed['query'] ?? ''), $query);

        if (! $this->validVideoIdentifier($videoId)) {
            $videoId = null;
        }

        if (! $videoId && in_array($host, ['youtube.com', 'm.youtube.com'], true)) {
            $videoId = is_string($query['v'] ?? null) ? $query['v'] : null;
        }
        if (! $videoId && $host === 'youtu.be') {
            $videoId = Str::before($path, '/');
        }

        if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be'], true) && $this->validVideoIdentifier($videoId)) {
            return [
                'can_embed' => true,
                'embed_url' => 'https://www.youtube-nocookie.com/embed/'.rawurlencode($videoId).'?autoplay=1&controls=1&modestbranding=1&playsinline=1&rel=0',
                'open_url' => $sourceUrl,
                'provider' => 'YouTube',
                'video_id' => $videoId,
            ];
        }

        if ($host === 'vimeo.com' && preg_match('/^\d+$/', $path) === 1) {
            return [
                'can_embed' => true,
                'embed_url' => 'https://player.vimeo.com/video/'.$path.'?title=0&byline=0&portrait=0',
                'open_url' => $sourceUrl,
                'provider' => 'Vimeo',
                'video_id' => $path,
            ];
        }

        $storedEmbedUrl = $metadata['preview_embed_url'] ?? $metadata['embed_url'] ?? null;
        if (is_string($storedEmbedUrl) && $this->isAllowedSourceEmbed($storedEmbedUrl)) {
            return [
                'can_embed' => true,
                'embed_url' => $storedEmbedUrl,
                'open_url' => $sourceUrl,
                'provider' => $download->source_platform ?: null,
                'video_id' => $videoId,
            ];
        }

        return [
            'can_embed' => false,
            'embed_url' => null,
            'open_url' => $sourceUrl,
            'provider' => $download->source_platform ?: null,
            'video_id' => $videoId,
        ];
    }

    private function validVideoIdentifier(?string $videoId): bool
    {
        return is_string($videoId) && preg_match('/^[A-Za-z0-9_-]{6,32}$/', $videoId) === 1;
    }

    private function isAllowedSourceEmbed(string $url): bool
    {
        $host = $this->normalizeHost((string) parse_url($url, PHP_URL_HOST));

        return filter_var($url, FILTER_VALIDATE_URL) !== false
            && parse_url($url, PHP_URL_SCHEME) === 'https'
            && in_array($host, ['youtube.com', 'youtube-nocookie.com', 'player.vimeo.com'], true);
    }

    /** @param array<string, mixed> $log */
    private function redactLog(array $log): array
    {
        return collect($log)->map(function ($value) {
            if (is_array($value)) {
                return $this->redactLog($value);
            }
            if (! is_string($value)) {
                return $value;
            }

            return preg_replace([
                '/(?:Bearer\s+)[A-Za-z0-9._-]+/i',
                '/((?:token|secret|password|api[_-]?key))\s*[:=]\s*[^\s,;]+/i',
                '/(?:\/Users\/|\/home\/|[A-Za-z]:\\\\)[^\s]+/i',
            ], ['Bearer [redacted]', '$1[redacted]', '[private path redacted]'], $value) ?? '[redacted]';
        })->all();
    }

    /** @param array<string, mixed> $metadata */
    private function log(Request $request, string $action, DownloadJob $download, array $metadata = []): void
    {
        AdminActivityLog::create([
            'admin_user_id' => $request->user('admin')->id,
            'action' => $action,
            'target_type' => DownloadJob::class,
            'target_id' => $download->id,
            'ip_address' => $request->ip(),
            'metadata' => $metadata,
        ]);
    }

    private function fileDisk(DownloadJob $download): ?string
    {
        if (! $download->file_path) {
            return null;
        }

        foreach (['public', 'local'] as $disk) {
            if (Storage::disk($disk)->exists($download->file_path)) {
                return $disk;
            }
        }

        return null;
    }

    private function normalizeHost(string $host): string
    {
        return Str::lower(trim(preg_replace('/^www\./i', '', $host) ?: ''));
    }
}
