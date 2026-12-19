<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdvancedMediaPreset;
use Database\Seeders\AdvancedMediaToolsSeeder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdvancedMediaPresetController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $preset = AdvancedMediaPreset::query()->create($data);
        $preset->plans()->sync($data['plan_ids'] ?? []);

        return back()->with('notice', 'Preset created.');
    }

    public function update(Request $request, AdvancedMediaPreset $preset): RedirectResponse
    {
        $data = $this->validated($request, $preset);
        $preset->update($data);
        $preset->plans()->sync($data['plan_ids'] ?? []);

        return back()->with('notice', 'Preset updated.');
    }

    public function duplicate(AdvancedMediaPreset $preset): RedirectResponse
    {
        $copy = $preset->replicate(['slug', 'name', 'created_at', 'updated_at']);
        $copy->slug = Str::slug($preset->slug.'-copy-'.Str::lower(Str::random(4)));
        $copy->name = $preset->name.' copy';
        $copy->save();
        $copy->plans()->sync($preset->plans()->pluck('plans.id'));

        return back()->with('notice', 'Preset duplicated.');
    }

    public function toggle(AdvancedMediaPreset $preset): RedirectResponse
    {
        $preset->update(['is_enabled' => ! $preset->is_enabled]);

        return back()->with('notice', $preset->is_enabled ? 'Preset enabled.' : 'Preset disabled.');
    }

    public function destroy(AdvancedMediaPreset $preset): RedirectResponse
    {
        $preset->delete();

        return back()->with('notice', 'Preset deleted.');
    }

    public function resetDefaults(): RedirectResponse
    {
        app(AdvancedMediaToolsSeeder::class)->run();

        return back()->with('notice', 'Advanced media preset defaults restored.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?AdvancedMediaPreset $preset = null): array
    {
        $type = $request->string('type')->toString();
        $slug = Str::slug($request->string('slug')->toString() ?: $request->string('name')->toString());
        $request->merge(['slug' => $slug]);
        $data = $request->validate([
            'type' => ['required', 'in:device,compression,target_size,video_format,audio_format,resolution,audio_bitrate,frame_rate,aspect_ratio'],
            'slug' => ['required', 'alpha_dash', 'max:120', Rule::unique('advanced_media_presets', 'slug')->where(fn ($query) => $query->where('type', $type))->ignore($preset?->id)],
            'name' => ['required', 'string', 'max:120'],
            'value' => ['nullable', 'string', 'max:120'], 'icon' => ['nullable', 'string', 'max:40'], 'description' => ['nullable', 'string', 'max:1000'], 'settings' => ['nullable', 'array'],
            'access_mode' => ['required', 'in:everyone,registered,premium,plans,disabled'], 'is_enabled' => ['sometimes', 'boolean'], 'sort_order' => ['required', 'integer', 'min:0'],
            'plan_ids' => ['required_if:access_mode,plans', 'nullable', 'array', 'min:1'], 'plan_ids.*' => ['integer', Rule::exists('plans', 'id')->where(fn ($query) => $query->where('is_active', true)->whereNull('archived_at'))],
        ]);
        $value = trim((string) ($data['value'] ?? ''));
        $validValue = match ($data['type']) {
            'target_size', 'audio_bitrate', 'frame_rate' => $value !== '' && preg_match('/^\d+(?:\.\d+)?k?$/i', $value) === 1,
            'resolution' => $value !== '' && preg_match('/^\d{2,5}p$/i', $value) === 1,
            'aspect_ratio' => $value !== '' && preg_match('/^\d+(?::\d+|-\d+)$/', $value) === 1,
            'video_format' => $value !== '' && in_array(Str::lower($value), ['mp4', 'webm', 'mkv', 'mov', 'm4v', 'avi'], true),
            'audio_format' => $value !== '' && in_array(Str::lower($value), ['mp3', 'm4a', 'wav', 'aac', 'flac', 'ogg', 'opus'], true),
            'compression' => $value !== '' && in_array(Str::lower($value), ['fast', 'balanced', 'high-quality', 'small-file', 'slow'], true),
            default => true,
        };
        if (($data['type'] !== 'device' && $value === '') || ($value !== '' && ! $validValue)) {
            throw ValidationException::withMessages(['value' => 'The value is not valid for the selected preset type.']);
        }
        $data['is_enabled'] = $request->boolean('is_enabled');

        return $data;
    }
}
