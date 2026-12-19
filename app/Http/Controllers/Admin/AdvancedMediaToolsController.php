<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessAdvancedMediaJob;
use App\Models\AdvancedMediaDevicePreset;
use App\Models\AdvancedMediaJob;
use App\Models\AdvancedMediaPreset;
use App\Models\AdvancedMediaTool;
use App\Models\Plan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\Process\Process;

class AdvancedMediaToolsController extends Controller
{
    public function index(Request $request): View
    {
        $settings = DB::table('advanced_media_settings')->pluck('value', 'key')->map(fn (?string $value): mixed => json_decode($value ?? 'null', true));
        $engine = [
            'ffmpeg' => $this->binaryStatus((string) config('advanced_media.ffmpeg_binary', 'ffmpeg')),
            'ffprobe' => $this->binaryStatus((string) config('advanced_media.ffprobe_binary', 'ffprobe')),
        ];

        $jobQuery = AdvancedMediaJob::query()->with('tool', 'user')
            ->when($request->filled('job_search'), fn ($query) => $query->where('original_filename', 'like', '%'.$request->string('job_search')->toString().'%'))
            ->when($request->filled('job_status'), fn ($query) => $query->where('status', $request->string('job_status')->toString()))
            ->when($request->filled('job_tool'), fn ($query) => $query->where('advanced_media_tool_id', $request->integer('job_tool')));
        $plans = Plan::query()->where('is_active', true)->whereNull('archived_at')->orderBy('sort_order')->get();
        $completedJobs = AdvancedMediaJob::query()->where('status', 'completed')->whereNotNull('started_at')->whereNotNull('completed_at')->get(['started_at', 'completed_at']);
        $averageProcessingSeconds = $completedJobs->isEmpty() ? null : $completedJobs->avg(fn (AdvancedMediaJob $job): float => max(0, $job->completed_at->diffInSeconds($job->started_at)));

        return view('admin.advanced-media-tools.index', [
            'tools' => AdvancedMediaTool::query()->with(['plans:id,name'])->withCount('jobs')->orderBy('sort_order')->get(),
            'presets' => AdvancedMediaDevicePreset::query()->withCount('plans')->orderBy('sort_order')->get(),
            'mediaPresets' => AdvancedMediaPreset::query()->with(['plans:id,name'])->orderBy('type')->orderBy('sort_order')->get(),
            'plans' => $plans,
            'jobs' => $jobQuery->latest()->paginate(25, ['*'], 'jobs_page')->withQueryString(),
            'settings' => $settings,
            'engine' => $engine,
            'jobSearch' => $request->string('job_search')->toString(),
            'jobStatus' => $request->string('job_status')->toString(),
            'jobTool' => $request->integer('job_tool') ?: null,
            'stats' => [
                'tools' => AdvancedMediaTool::count(),
                'enabled' => AdvancedMediaTool::where('is_enabled', true)->count(),
                'queued' => AdvancedMediaJob::whereIn('status', ['queued', 'processing'])->count(),
                'completed' => AdvancedMediaJob::where('status', 'completed')->count(),
                'failed' => AdvancedMediaJob::where('status', 'failed')->count(),
                'total_jobs' => AdvancedMediaJob::count(),
                'average_processing_seconds' => $averageProcessingSeconds,
            ],
        ]);
    }

    /** @return array{available: bool, version: string|null} */
    private function binaryStatus(string $binary): array
    {
        $process = new Process([$binary, '-version']);
        $process->setTimeout(5);
        $process->run();

        return ['available' => $process->isSuccessful(), 'version' => $process->isSuccessful() ? trim(strtok($process->getOutput(), "\n")) : null];
    }

    public function updateTool(Request $request, AdvancedMediaTool $tool): JsonResponse|RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'category' => ['sometimes', 'required', 'string', 'max:60', Rule::in(AdvancedMediaTool::query()->distinct()->pluck('category')->all())],
            'access_mode' => ['required', 'in:everyone,registered,premium,plans,disabled'],
            'is_enabled' => ['sometimes', 'boolean'],
            'show_on_landing' => ['sometimes', 'boolean'],
            'show_in_download_card' => ['sometimes', 'boolean'],
            'sort_order' => ['required', 'integer', 'min:0'],
            'max_file_size' => ['nullable', 'integer', 'min:0', 'max:10737418240'],
            'max_duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
        ]);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['show_on_landing'] = $request->boolean('show_on_landing');
        $data['show_in_download_card'] = $request->boolean('show_in_download_card');
        $planIds = collect($data['plan_ids'] ?? [])->map(static fn (int|string $id): int => (int) $id)->values()->all();

        if ($data['access_mode'] === 'plans' && $planIds === []) {
            throw ValidationException::withMessages(['plan_ids' => 'Select at least one eligible subscription plan.']);
        }

        if ($planIds !== []) {
            $activePlanCount = Plan::query()->whereIn('id', $planIds)->where('is_active', true)->whereNull('archived_at')->count();

            if ($activePlanCount !== count($planIds)) {
                throw ValidationException::withMessages(['plan_ids' => 'One or more selected plans are no longer active.']);
            }
        }

        DB::transaction(function () use ($tool, $data, $planIds): void {
            $tool->update($data);
            $tool->plans()->sync($data['access_mode'] === 'plans' ? $planIds : []);
        });

        $updatedTool = $tool->fresh()->load('plans:id,name');

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Advanced media tool settings saved.',
                'tool' => [
                    'id' => $updatedTool->id,
                    'name' => $updatedTool->name,
                    'description' => $updatedTool->description,
                    'category' => $updatedTool->category,
                    'icon' => $updatedTool->icon,
                    'access_mode' => $updatedTool->access_mode,
                    'sort_order' => $updatedTool->sort_order,
                    'is_enabled' => $updatedTool->is_enabled,
                    'show_on_landing' => $updatedTool->show_on_landing,
                    'show_in_download_card' => $updatedTool->show_in_download_card,
                    'jobs_count' => $updatedTool->jobs()->count(),
                    'plan_ids' => $updatedTool->plans->pluck('id')->values(),
                    'plan_names' => $updatedTool->plans->pluck('name')->values(),
                    'action' => route('admin.advanced-media-tools.tools.update', $updatedTool),
                    'toggle_action' => route('admin.advanced-media-tools.tools.toggle', $updatedTool),
                ],
            ]);
        }

        return back()->with('notice', 'Advanced media tool settings saved.');
    }

    public function bulkUpdateTools(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'tool_ids' => ['required', 'array', 'min:1'],
            'tool_ids.*' => ['integer', 'distinct', 'exists:advanced_media_tools,id'],
            'action' => ['required', 'in:enable,disable,show_landing,hide_landing,show_card,hide_card,change_access,assign_plans'],
            'access_mode' => ['nullable', 'in:everyone,registered,premium,plans,disabled'],
            'plan_ids' => ['nullable', 'array'],
            'plan_ids.*' => ['integer', 'distinct', 'exists:plans,id'],
        ]);

        $action = $data['action'];
        $planIds = collect($data['plan_ids'] ?? [])->map(static fn (int|string $id): int => (int) $id)->values()->all();
        $accessMode = $data['access_mode'] ?? null;

        if ($action === 'change_access' && ! $accessMode) {
            throw ValidationException::withMessages(['access_mode' => 'Choose an access level for the selected tools.']);
        }

        if (($action === 'assign_plans' || ($action === 'change_access' && $accessMode === 'plans')) && $planIds === []) {
            throw ValidationException::withMessages(['plan_ids' => 'Select at least one eligible package.']);
        }

        if ($planIds !== []) {
            $activePlanCount = Plan::query()->whereIn('id', $planIds)->where('is_active', true)->whereNull('archived_at')->count();

            if ($activePlanCount !== count($planIds)) {
                throw ValidationException::withMessages(['plan_ids' => 'One or more selected packages are no longer available.']);
            }
        }

        DB::transaction(function () use ($data, $action, $accessMode, $planIds): void {
            $tools = AdvancedMediaTool::query()->whereKey($data['tool_ids'])->get();

            foreach ($tools as $tool) {
                match ($action) {
                    'enable' => $tool->update(['is_enabled' => true]),
                    'disable' => $tool->update(['is_enabled' => false]),
                    'show_landing' => $tool->update(['show_on_landing' => true]),
                    'hide_landing' => $tool->update(['show_on_landing' => false]),
                    'show_card' => $tool->update(['show_in_download_card' => true]),
                    'hide_card' => $tool->update(['show_in_download_card' => false]),
                    'change_access' => $this->applyBulkAccess($tool, (string) $accessMode, $planIds),
                    'assign_plans' => $this->applyBulkAccess($tool, 'plans', $planIds),
                };
            }
        });

        return back()->with('notice', sprintf('%d advanced media tool(s) updated.', count($data['tool_ids'])));
    }

    public function toggleTool(Request $request, AdvancedMediaTool $tool): JsonResponse
    {
        $data = $request->validate(['is_enabled' => ['required', 'boolean']]);
        $tool->update(['is_enabled' => $data['is_enabled']]);

        return response()->json(['is_enabled' => $tool->fresh()->is_enabled]);
    }

    /** @param list<int> $planIds */
    private function applyBulkAccess(AdvancedMediaTool $tool, string $accessMode, array $planIds): void
    {
        $tool->update(['access_mode' => $accessMode]);
        $tool->plans()->sync($accessMode === 'plans' ? $planIds : []);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['enabled' => ['sometimes', 'boolean'], 'max_concurrent_jobs' => ['required', 'integer', 'min:1', 'max:32'], 'max_upload_bytes' => ['required', 'integer', 'min:1048576', 'max:10737418240'], 'retention_hours' => ['required', 'integer', 'min:1', 'max:720'], 'landing_heading' => ['required', 'string', 'max:120'], 'landing_description' => ['required', 'string', 'max:500']]);
        foreach (['enabled', 'max_concurrent_jobs', 'max_upload_bytes', 'retention_hours', 'landing_heading', 'landing_description'] as $key) {
            DB::table('advanced_media_settings')->updateOrInsert(['key' => 'advanced_media_'.$key], ['value' => json_encode($key === 'enabled' ? $request->boolean($key) : $data[$key]), 'updated_at' => now(), 'created_at' => now()]);
        }

        return back()->with('notice', 'Advanced media system settings saved.');
    }

    public function updateLimits(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'plans' => ['required', 'array'],
            'plans.*.max_file_size' => ['nullable', 'integer', 'min:0', 'max:10737418240'],
            'plans.*.max_video_duration' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'plans.*.batch_download_limit' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'plans.*.processing_timeout_seconds' => ['nullable', 'integer', 'min:1', 'max:86400'],
            'plans.*.file_retention_minutes' => ['nullable', 'integer', 'min:0', 'max:525600'],
            'plans.*.queue_concurrency' => ['nullable', 'integer', 'min:0', 'max:32'],
            'plans.*.max_quality' => ['nullable', 'string', 'max:30'],
        ]);

        $allowed = ['max_file_size', 'max_video_duration', 'batch_download_limit', 'processing_timeout_seconds', 'file_retention_minutes', 'queue_concurrency', 'max_quality'];
        foreach ($data['plans'] as $planId => $values) {
            $plan = Plan::query()->whereKey((int) $planId)->where('is_active', true)->whereNull('archived_at')->first();
            if ($plan) {
                $plan->update(collect($values)->only($allowed)->all());
            }
        }

        return back()->with('notice', 'Processing limits saved for active plans.');
    }

    public function resetDefaults(): RedirectResponse
    {
        foreach (['enabled' => true, 'landing_heading' => 'Advanced Media Tools', 'landing_description' => 'Edit, convert and prepare authorized media locally.', 'max_concurrent_jobs' => 2, 'max_upload_bytes' => 1073741824, 'retention_hours' => 24] as $key => $value) {
            DB::table('advanced_media_settings')->updateOrInsert(['key' => 'advanced_media_'.$key], ['value' => json_encode($value), 'updated_at' => now(), 'created_at' => now()]);
        }

        return back()->with('notice', 'Advanced media defaults restored. Review the form before saving further changes.');
    }

    public function retryJob(AdvancedMediaJob $job): RedirectResponse
    {
        abort_unless($job->status === 'failed' && $job->input_path && Storage::disk('local')->exists($job->input_path), 422, 'This job no longer has an input file to retry.');
        $job->update(['status' => 'queued', 'stage' => 'queued', 'progress' => 0, 'error_code' => null, 'error_message' => null, 'cancelled_at' => null]);
        ProcessAdvancedMediaJob::dispatch($job->id);

        return back()->with('notice', 'The media job was queued again.');
    }

    public function cancelJob(AdvancedMediaJob $job): RedirectResponse
    {
        abort_unless(in_array($job->status, ['queued', 'processing'], true), 422, 'This job cannot be cancelled.');
        $job->update(['status' => 'cancelled', 'stage' => 'cancelled', 'cancelled_at' => now()]);

        return back()->with('notice', 'The media job was cancelled.');
    }
}
