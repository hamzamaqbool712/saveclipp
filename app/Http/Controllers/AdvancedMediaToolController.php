<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessAdvancedMediaJob;
use App\Models\AdvancedMediaBatch;
use App\Models\AdvancedMediaBatchItem;
use App\Models\AdvancedMediaDevicePreset;
use App\Models\AdvancedMediaJob;
use App\Models\AdvancedMediaTool;
use App\Models\DownloadJob;
use App\Services\AdvancedMediaBatchService;
use App\Services\AdvancedMediaToolService;
use App\Services\MediaSignedUrlService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdvancedMediaToolController extends Controller
{
    public function index(AdvancedMediaToolService $tools): View
    {
        return view('marketing.tools.index', ['tools' => $tools->publicTools(), 'settings' => $tools->publicSettings()]);
    }

    public function show(AdvancedMediaTool $tool, AdvancedMediaToolService $tools): View
    {
        abort_unless($tool->is_enabled && $tool->show_on_landing, 404);

        $view = $tool->operation === 'batch' ? 'marketing.tools.batch' : 'marketing.tools.show';

        $presets = $tools->presets(request()->user('web'));
        $settingsSchema = $this->settingsSchema($tool);
        if ($tool->operation === 'device') {
            $settingsSchema['device_preset'] = ['type' => 'select', 'options' => $presets->map(fn (AdvancedMediaDevicePreset $preset): array => ['value' => $preset->slug, 'label' => $preset->name])->values()->all()];
        }

        return view($view, [
            'tool' => $tool,
            'presets' => $presets,
            'presetGroups' => $tools->presetsByType(request()->user('web')),
            'availableFormats' => $tools->allowedFormats($tool, request()->user('web')),
            'canUse' => $tools->canUse($tool, request()->user('web')),
            'requiredPlan' => $tools->requiredPlan($tool),
            'buttonLabel' => $this->buttonLabel($tool),
            'processingLabel' => $this->processingLabel($tool),
            'maxUploadBytes' => $this->maxUploadBytes($tool),
            'relatedTools' => $tools->publicTools()->where('id', '!=', $tool->id)->where('category', $tool->category)->take(3)->values(),
            'settingsSchema' => $settingsSchema,
            'initialSettings' => $this->initialSettings($tool),
        ]);
    }

    public function batchAnalyze(Request $request, AdvancedMediaTool $tool, AdvancedMediaBatchService $batches, AdvancedMediaToolService $tools, MediaSignedUrlService $signedUrls): JsonResponse
    {
        abort_unless($tool->is_enabled && $tool->operation === 'batch', 404);
        abort_unless($tools->canUse($tool, $request->user('web')), 403, 'This tool requires an eligible account plan.');
        $data = $request->validate(['urls' => ['nullable', 'string', 'max:50000'], 'import' => ['nullable', 'file', 'mimes:txt,csv', 'max:1024']]);
        $result = $batches->analyze((string) ($data['urls'] ?? ''), $data['import'] ?? null, $tool, $request->user('web'));
        if (! $request->user('web')) {
            session()->put('advanced_media_batch_'.$result['batch']->uuid, true);
        }

        return response()->json(['batch' => ['uuid' => $result['batch']->uuid, 'status' => $result['batch']->status], 'items' => $result['items'], 'status_url' => $signedUrls->signed('advanced-media.batch.status', ['batch' => $result['batch']->uuid])], 201);
    }

    public function batchStart(Request $request, AdvancedMediaBatchService $batches, MediaSignedUrlService $signedUrls): JsonResponse
    {
        $data = $request->validate(['batch_uuid' => ['required', 'uuid'], 'item_ids' => ['required', 'array', 'min:1', 'max:50'], 'item_ids.*' => ['integer'], 'settings' => ['nullable', 'array'], 'settings.format' => ['nullable', 'in:mp4,mp3,webm'], 'settings.device_preset' => ['nullable', 'string', 'max:80']]);
        $batch = AdvancedMediaBatch::query()->where('uuid', $data['batch_uuid'])->firstOrFail();
        $jobs = $batches->start($batch, array_map('intval', $data['item_ids']), $data['settings'] ?? [], $request->user('web'));

        return response()->json(['message' => 'Selected batch items were queued.', 'jobs' => collect($jobs)->map(fn (DownloadJob $job): array => ['id' => $job->id, 'status' => $job->status])->values(), 'status_url' => $signedUrls->signed('advanced-media.batch.status', ['batch' => $batch->uuid])], 202);
    }

    public function batchStatus(string $uuid, AdvancedMediaBatchService $batches, MediaSignedUrlService $signedUrls): JsonResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));

        return response()->json([
            'batch' => ['uuid' => $batch->uuid, 'status' => $batch->status, 'progress' => (float) $batch->progress, 'completed_items' => $batch->completed_items, 'failed_items' => $batch->failed_items],
            'items' => $batch->items()->with('downloadJob')->whereNotIn('status', ['removed'])->get()->map(fn (AdvancedMediaBatchItem $item): array => $batches->itemPayload($item, request()->user('web')))->values(),
            'status_url' => $signedUrls->signed('advanced-media.batch.status', ['batch' => $batch->uuid]),
            'zip_url' => $signedUrls->signed('advanced-media.batch.zip', ['batch' => $batch->uuid]),
        ]);
    }

    public function batchCancelItem(string $uuid, int $itemId, AdvancedMediaBatchService $batches): JsonResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));
        $item = $batch->items()->whereKey($itemId)->firstOrFail();
        abort_unless(in_array($item->status, ['queued', 'processing', 'ready'], true), 422, 'This item cannot be cancelled.');
        if ($item->downloadJob) {
            $item->downloadJob->update(['status' => 'cancelled', 'cancelled_at' => now(), 'request_fingerprint' => null]);
        }
        $item->update(['status' => 'cancelled', 'error_message' => null]);
        $batches->refreshBatch($batch);

        return response()->json(['message' => 'The batch item was cancelled.']);
    }

    public function batchRetryItem(string $uuid, int $itemId, AdvancedMediaBatchService $batches): JsonResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));
        $item = $batch->items()->whereKey($itemId)->firstOrFail();
        abort_unless($item->status === 'failed', 422, 'Only failed items can be retried.');
        $item->update(['status' => 'ready', 'error_message' => null, 'progress' => 0]);
        $jobs = $batches->start($batch, [$item->id], $batch->common_settings ?: [], request()->user('web'));

        return response()->json(['message' => 'The batch item was queued again.', 'job_id' => $jobs[0]->id ?? null]);
    }

    public function batchRemoveItem(string $uuid, int $itemId, AdvancedMediaBatchService $batches): JsonResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));
        $item = $batch->items()->whereKey($itemId)->firstOrFail();
        abort_unless(in_array($item->status, ['pending', 'ready', 'failed', 'cancelled'], true), 422, 'Complete or active items cannot be removed.');
        $item->update(['status' => 'removed']);
        $batches->refreshBatch($batch);

        return response()->json(['message' => 'The batch item was removed.']);
    }

    public function batchItemFile(string $uuid, int $itemId, AdvancedMediaBatchService $batches, MediaSignedUrlService $signedUrls): RedirectResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));
        $item = $batch->items()->with('downloadJob')->whereKey($itemId)->firstOrFail();
        abort_unless($item->status === 'completed' && $item->downloadJob, 404);

        return redirect()->to($signedUrls->temporary('downloads.file', now()->addHours(2), ['download' => $item->downloadJob]));
    }

    public function batchZip(string $uuid, AdvancedMediaBatchService $batches): BinaryFileResponse
    {
        $batch = AdvancedMediaBatch::query()->where('uuid', $uuid)->firstOrFail();
        $batches->assertOwner($batch, request()->user('web'));
        $items = $batch->items()->with('downloadJob')->where('status', 'completed')->get()->filter(fn (AdvancedMediaBatchItem $item): bool => $item->downloadJob?->file_path && Storage::disk('local')->exists($item->downloadJob->file_path));
        abort_if($items->isEmpty(), 404, 'No completed files are available yet.');
        $path = Storage::disk('local')->path('advanced-media/outputs/batch-'.$batch->uuid.'.zip');
        Storage::disk('local')->makeDirectory('advanced-media/outputs');
        $zip = new \ZipArchive;
        abort_unless($zip->open($path, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) === true, 500, 'The batch archive could not be created.');
        foreach ($items as $item) {
            $download = $item->downloadJob;
            $name = Str::slug($item->title ?: 'video-'.$item->id).'.'.($download->format ?: 'mp4');
            $zip->addFile(Storage::disk('local')->path($download->file_path), $name);
        }
        $zip->close();

        return response()->download($path, 'viddownloader-batch-'.$batch->uuid.'.zip')->deleteFileAfterSend(true);
    }

    public function store(Request $request, AdvancedMediaTool $tool, AdvancedMediaToolService $tools, MediaSignedUrlService $signedUrls): JsonResponse
    {
        abort_unless($tool->is_enabled, 404);
        if (! $tools->canUse($tool, $request->user('web'))) {
            return response()->json(['message' => 'This tool requires an eligible account plan.', 'upgrade_url' => route('pricing')], 403);
        }
        if ($queueError = $tools->queueError($request->user('web'))) {
            return response()->json(['message' => $queueError], 429);
        }
        $maxUploadBytes = $this->maxUploadBytes($tool);
        $hasRemoteSource = $request->filled('source_url');
        $fileRules = $tool->operation === 'batch'
            ? ['required', 'array', 'min:2', 'max:20']
            : ($hasRemoteSource ? ['nullable', 'file', 'max:'.(int) round($maxUploadBytes / 1024)] : ['required', 'file', 'max:'.(int) round($maxUploadBytes / 1024)]);
        $data = $request->validate([
            'media' => $fileRules,
            'media.*' => ['file', 'max:'.(int) round($maxUploadBytes / 1024)],
            'source_url' => ['nullable', 'url', 'max:2048'],
            'subtitle' => ['nullable', 'file', 'max:10240', 'mimes:srt,vtt,ass'],
            'output_format' => ['nullable', 'string', 'max:12', Rule::in(array_values($tool->allowed_formats ?? []))],
            'settings' => ['nullable', 'array'],
            'settings.start' => ['nullable', 'numeric', 'min:0'], 'settings.end' => ['nullable', 'numeric', 'gt:settings.start'],
            'settings.width' => ['nullable', 'integer', 'min:1', 'max:16384'], 'settings.height' => ['nullable', 'integer', 'min:1', 'max:16384'],
            'settings.x' => ['nullable', 'integer', 'min:0', 'max:16384'], 'settings.y' => ['nullable', 'integer', 'min:0', 'max:16384'],
            'settings.speed' => ['nullable', 'numeric', 'min:0.25', 'max:4'], 'settings.volume' => ['nullable', 'numeric', 'min:0', 'max:4'],
            'settings.fps' => ['nullable', 'integer', 'min:1', 'max:240'], 'settings.direction' => ['nullable', Rule::in(['90', '180', '270', 'flip-horizontal', 'flip-vertical'])],
            'settings.timestamp' => ['nullable', 'numeric', 'min:0'], 'settings.duration' => ['nullable', 'numeric', 'min:1', 'max:30'],
            'settings.bitrate' => ['nullable', Rule::in(['64k', '96k', '128k', '192k', '256k', '320k'])],
            'settings.audio_bitrate' => ['nullable', Rule::in(['64k', '96k', '128k', '192k', '256k', '320k'])],
        ]);
        if ($tool->operation === 'batch') {
            return $this->storeBatch($request, $tool, $data, $signedUrls);
        }
        $sourceUrl = $data['source_url'] ?? null;
        if ($sourceUrl && ! isset($data['media'])) {
            $path = null;
            $extension = '';
            $originalFilename = 'remote-media';
            $inputMetadata = null;
        } else {
            $file = $data['media'];
            $extension = strtolower($file->extension());
            abort_unless(in_array($extension, config('advanced_media.allowed_input_extensions', []), true), 422, 'This media type is not supported.');
            abort_if($file->getSize() > $maxUploadBytes, 422, 'This file exceeds the maximum size for your current processing access.');
            $path = $file->store('advanced-media/inputs', 'local');
            $originalFilename = $file->getClientOriginalName();
            $inputMetadata = null;
        }
        $output = strtolower((string) ($data['output_format'] ?? $this->defaultOutput($tool, $extension)));
        if ($tool->operation === 'subtitle' && ! $request->hasFile('subtitle')) {
            return response()->json(['message' => 'Choose a subtitle file to continue.'], 422);
        }
        if ($tool->operation === 'subtitle') {
            $subtitlePath = $request->file('subtitle')->store('advanced-media/inputs', 'local');
            $data['settings'] = is_array($data['settings'] ?? null) ? $data['settings'] : [];
            $data['settings']['subtitle_path'] = $subtitlePath;
        }
        $settings = is_array($data['settings'] ?? null) ? $data['settings'] : [];
        $settings = $this->normalizeSettings($tool, $settings, $inputMetadata ?? []);
        if ($tool->operation === 'device') {
            $presetSlug = (string) ($settings['device_preset'] ?? 'auto');
            $preset = $tools->presets($request->user('web'))->firstWhere('slug', $presetSlug)
                ?? $tools->presets($request->user('web'))->firstWhere('slug', 'auto');
            if ($preset) {
                $settings = array_merge($settings, (array) $preset->settings, ['device_preset' => $preset->slug]);
            }
        }
        if ($sourceUrl) {
            $settings['source_url'] = $sourceUrl;
            $settings['source_max_bytes'] = $maxUploadBytes;
        }
        $job = AdvancedMediaJob::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $request->user('web')?->id, 'advanced_media_tool_id' => $tool->id, 'status' => 'queued', 'stage' => 'queued', 'original_filename' => $originalFilename, 'input_path' => $path, 'input_format' => $extension, 'output_format' => $output, 'settings' => $settings, 'input_metadata' => $inputMetadata, 'expires_at' => now()->addHours((int) config('advanced_media.retention_hours', 24))]);
        ProcessAdvancedMediaJob::dispatch($job->id);

        return response()->json(['message' => 'Your media job was queued.', 'job' => $this->payload($job->fresh('tool')), 'status_url' => $signedUrls->signed('advanced-media.jobs.status', ['job' => $job->uuid]), 'cancel_url' => $signedUrls->signed('advanced-media.jobs.cancel', ['job' => $job->uuid]), 'file_url' => $signedUrls->signed('advanced-media.jobs.file', ['job' => $job->uuid])], 202);
    }

    public function status(string $uuid): JsonResponse
    {
        $job = AdvancedMediaJob::query()->with('tool')->where('uuid', $uuid)->firstOrFail();
        if ($job->status === 'queued'
            && $job->created_at?->lte(now()->subSeconds(max(30, (int) config('advanced_media.stale_queue_seconds', 120))))) {
            $job->update([
                'status' => 'failed',
                'stage' => 'failed',
                'error_code' => 'queue_stalled',
                'error_message' => 'The media worker did not start this job. Please try again.',
            ]);
            $job->refresh();
        }

        return response()->json(['job' => $this->payload($job)]);
    }

    public function cancel(string $uuid): JsonResponse
    {
        $job = AdvancedMediaJob::query()->where('uuid', $uuid)->firstOrFail();
        abort_unless(in_array($job->status, ['queued', 'processing'], true), 422, 'This job cannot be cancelled.');
        $job->update(['status' => 'cancelled', 'stage' => 'cancelled', 'cancelled_at' => now()]);

        return response()->json(['message' => 'The media job was cancelled.']);
    }

    public function file(string $uuid): BinaryFileResponse
    {
        $job = AdvancedMediaJob::query()->with('tool')->where('uuid', $uuid)->firstOrFail();
        abort_unless($job->status === 'completed' && $job->output_path && (! $job->expires_at || $job->expires_at->isFuture()), 404);
        abort_unless(Storage::disk('local')->exists($job->output_path), 404);

        $originalName = pathinfo((string) $job->original_filename, PATHINFO_FILENAME);
        $baseName = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', $originalName), '-.') ?: $job->tool->slug;

        return response()->download(Storage::disk('local')->path($job->output_path), $baseName.'.'.($job->output_format ?: 'mp4'));
    }

    /** @return array<string, mixed> */
    private function payload(AdvancedMediaJob $job): array
    {
        return ['uuid' => $job->uuid, 'tool' => $job->tool?->name, 'status' => $job->status, 'progress' => $job->status === 'failed' ? min(99, (float) $job->progress) : (float) $job->progress, 'stage' => $job->stage, 'error' => $job->error_message, 'file_size' => $job->file_size, 'duration_seconds' => $job->duration_seconds, 'progress_metadata' => $job->progress_metadata ?: [], 'metadata' => $job->status === 'completed' ? $job->output_metadata : null];
    }

    private function defaultOutput(AdvancedMediaTool $tool, string $input): string
    {
        return match ($tool->operation) {
            'batch' => 'zip', 'extract_audio', 'convert_audio' => 'mp3', 'thumbnail' => 'jpg', 'gif' => 'gif', default => in_array($input, ['mp4', 'webm'], true) ? $input : 'mp4',
        };
    }

    private function maxUploadBytes(AdvancedMediaTool $tool): int
    {
        $globalLimit = (int) config('advanced_media.max_upload_bytes', 1073741824);
        $toolLimit = (int) $tool->max_file_size;

        return $toolLimit > 0 ? min($globalLimit, $toolLimit) : $globalLimit;
    }

    /** @return array<string, array<string, mixed>> */
    private function settingsSchema(AdvancedMediaTool $tool): array
    {
        $schema = is_array($tool->settings_schema) ? $tool->settings_schema : [];
        if (in_array($tool->operation, ['convert_audio', 'extract_audio'], true) && ! isset($schema['bitrate'])) {
            $schema['bitrate'] = ['type' => 'select', 'options' => ['64k', '96k', '128k', '192k', '256k', '320k']];
        }

        return $schema;
    }

    /** @return array<string, string|int|float> */
    private function initialSettings(AdvancedMediaTool $tool): array
    {
        return match ($tool->operation) {
            'trim' => ['start' => 0],
            'crop' => ['x' => 0, 'y' => 0],
            'device' => ['device_preset' => 'auto'],
            'speed' => ['speed' => 1],
            'volume' => ['volume' => 1],
            'fps' => ['fps' => 30],
            'rotate' => ['direction' => '90'],
            'convert_audio', 'extract_audio' => ['bitrate' => '192k'],
            default => [],
        };
    }

    /**
     * @param  array<string, mixed>  $settings
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function normalizeSettings(AdvancedMediaTool $tool, array $settings, array $metadata): array
    {
        $duration = max(0, (float) ($metadata['duration'] ?? 0));
        $width = max(0, (int) data_get($metadata, 'video.width', 0));
        $height = max(0, (int) data_get($metadata, 'video.height', 0));

        if ($tool->operation === 'trim') {
            $start = max(0, (float) ($settings['start'] ?? 0));
            $end = (float) ($settings['end'] ?? 0);
            $settings['start'] = $start;
            $settings['end'] = $duration > $start ? min($duration, $end > $start ? $end : $duration) : max($start + 0.1, $end);
        }
        if ($tool->operation === 'crop' && $width > 0 && $height > 0) {
            $cropWidth = min($width, max(1, (int) ($settings['width'] ?? $width)));
            $cropHeight = min($height, max(1, (int) ($settings['height'] ?? $height)));
            $settings['width'] = $cropWidth;
            $settings['height'] = $cropHeight;
            $settings['x'] = min(max(0, (int) ($settings['x'] ?? 0)), $width - $cropWidth);
            $settings['y'] = min(max(0, (int) ($settings['y'] ?? 0)), $height - $cropHeight);
        }
        if ($tool->operation === 'resize' && $width > 0 && $height > 0) {
            $settings['width'] = (int) ($settings['width'] ?? $width);
            $settings['height'] = (int) ($settings['height'] ?? $height);
        }
        if (in_array($tool->operation, ['convert_audio', 'extract_audio'], true)) {
            $settings['bitrate'] = $settings['bitrate'] ?? $settings['audio_bitrate'] ?? '192k';
        }
        if ($tool->operation === 'thumbnail') {
            $settings['timestamp'] = min($duration, max(0, (float) ($settings['timestamp'] ?? 0)));
        }

        return $settings;
    }

    private function buttonLabel(AdvancedMediaTool $tool): string
    {
        return (string) (($tool->config['button_label'] ?? null) ?: match ($tool->operation) {
            'trim' => 'Trim Video',
            'compress' => 'Compress Video',
            'device' => 'Optimize Video',
            'batch' => 'Process Files',
            'convert_video' => 'Convert Video',
            'convert_audio' => 'Convert Audio',
            'extract_audio' => 'Extract Audio',
            'resize' => 'Resize Video',
            'crop' => 'Crop Video',
            'rotate' => 'Apply Changes',
            'speed' => 'Adjust Speed',
            'volume' => 'Adjust Volume',
            'normalize' => 'Normalize Audio',
            'fps' => 'Convert Frame Rate',
            'enhance' => 'Enhance Video',
            default => 'Process Media',
        });
    }

    private function processingLabel(AdvancedMediaTool $tool): string
    {
        return (string) (($tool->config['processing_label'] ?? null) ?: match ($tool->operation) {
            'compress' => 'Compressing video…',
            'extract_audio', 'convert_audio' => 'Extracting audio…',
            'convert_video' => 'Converting video…',
            'trim' => 'Trimming video…',
            default => 'Processing media…',
        });
    }

    /** @param array<string, mixed> $data */
    private function storeBatch(Request $request, AdvancedMediaTool $tool, array $data, MediaSignedUrlService $signedUrls): JsonResponse
    {
        $files = [];
        foreach ($data['media'] as $file) {
            $files[] = ['path' => $file->store('advanced-media/inputs', 'local'), 'name' => $file->getClientOriginalName()];
        }
        $manifestPath = 'advanced-media/inputs/'.Str::uuid().'.json';
        Storage::disk('local')->put($manifestPath, json_encode($files, JSON_THROW_ON_ERROR));
        $job = AdvancedMediaJob::query()->create(['uuid' => (string) Str::uuid(), 'user_id' => $request->user('web')?->id, 'advanced_media_tool_id' => $tool->id, 'status' => 'queued', 'stage' => 'queued', 'original_filename' => 'advanced-media-batch.zip', 'input_path' => $manifestPath, 'input_format' => 'batch', 'output_format' => 'zip', 'settings' => ['batch_files' => count($files)], 'expires_at' => now()->addHours((int) config('advanced_media.retention_hours', 24))]);
        ProcessAdvancedMediaJob::dispatch($job->id);

        return response()->json(['message' => 'Your batch job was queued.', 'job' => $this->payload($job->fresh('tool')), 'status_url' => $signedUrls->signed('advanced-media.jobs.status', ['job' => $job->uuid]), 'cancel_url' => $signedUrls->signed('advanced-media.jobs.cancel', ['job' => $job->uuid]), 'file_url' => $signedUrls->signed('advanced-media.jobs.file', ['job' => $job->uuid])], 202);
    }
}
