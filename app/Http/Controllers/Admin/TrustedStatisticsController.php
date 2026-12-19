<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LandingStatistic;
use App\Models\SiteSetting;
use App\Services\TrustedStatisticsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class TrustedStatisticsController extends Controller
{
    public function index(TrustedStatisticsService $statistics): View
    {
        $settings = SiteSetting::query()->whereIn('key', [
            'trusted_stats_enabled', 'trusted_stats_heading', 'trusted_stats_description', 'trusted_stats_mode', 'trusted_stats_display_order', 'trusted_stats_background', 'trusted_stats_heading_color', 'trusted_stats_description_color', 'trusted_stats_card_background', 'trusted_stats_number_color', 'trusted_stats_card_border_color', 'trusted_stats_counter_animation', 'trusted_stats_refresh_interval', 'trusted_stats_activity_period_days', 'trusted_stats_neutral_heading', 'trusted_stats_gradient', 'trusted_stats_icon_background', 'trusted_stats_section_padding', 'trusted_stats_card_padding', 'trusted_stats_card_radius', 'trusted_stats_columns', 'trusted_stats_counter_duration',
        ])->pluck('value', 'key');
        $statisticsRows = LandingStatistic::query()->orderBy('sort_order')->orderBy('id')->get();
        $preview = $statistics->publicData();

        return view('admin.content.trusted-statistics', compact('settings', 'statisticsRows', 'preview'));
    }

    public function updateSettings(Request $request, TrustedStatisticsService $statistics): RedirectResponse
    {
        $data = $request->validate([
            'trusted_stats_enabled' => ['sometimes', 'boolean'],
            'trusted_stats_heading' => ['required', 'string', 'max:120'],
            'trusted_stats_description' => ['required', 'string', 'max:255'],
            'trusted_stats_mode' => ['required', Rule::in(['realtime', 'manual'])],
            'trusted_stats_display_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'trusted_stats_background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_heading_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_description_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_card_background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_number_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_card_border_color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_counter_animation' => ['sometimes', 'boolean'],
            'trusted_stats_refresh_interval' => ['required', 'integer', 'min:10', 'max:3600'],
            'trusted_stats_activity_period_days' => ['required', 'integer', 'min:1', 'max:3650'],
            'trusted_stats_neutral_heading' => ['required', 'string', 'max:120'],
            'trusted_stats_gradient' => ['sometimes', 'boolean'],
            'trusted_stats_icon_background' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'trusted_stats_section_padding' => ['required', 'integer', 'min:24', 'max:160'],
            'trusted_stats_card_padding' => ['required', 'integer', 'min:12', 'max:64'],
            'trusted_stats_card_radius' => ['required', 'integer', 'min:8', 'max:40'],
            'trusted_stats_columns' => ['required', 'integer', 'min:1', 'max:6'],
            'trusted_stats_counter_duration' => ['required', 'integer', 'min:300', 'max:5000'],
        ]);

        $data['trusted_stats_enabled'] = $request->boolean('trusted_stats_enabled');
        $data['trusted_stats_counter_animation'] = $request->boolean('trusted_stats_counter_animation');
        $data['trusted_stats_gradient'] = $request->boolean('trusted_stats_gradient');
        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : (in_array($key, ['trusted_stats_display_order', 'trusted_stats_refresh_interval', 'trusted_stats_activity_period_days', 'trusted_stats_section_padding', 'trusted_stats_card_padding', 'trusted_stats_card_radius', 'trusted_stats_columns', 'trusted_stats_counter_duration'], true) ? 'integer' : 'string')]);
        }
        $statistics->forgetCache();

        return back()->with('notice', 'Trusted statistics settings saved.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validatedStatistic($request);
        $data['stat_key'] = str($data['stat_key'])->snake()->toString();
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['animate'] = $request->boolean('animate');
        $data['updated_by'] = $request->user('admin')->id;
        LandingStatistic::create($data);

        return back()->with('notice', 'Statistics card added.');
    }

    public function update(Request $request, LandingStatistic $statistic, TrustedStatisticsService $statistics): RedirectResponse
    {
        $data = $this->validatedStatistic($request, $statistic->id);
        $data['stat_key'] = str($data['stat_key'])->snake()->toString();
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['animate'] = $request->boolean('animate');
        $data['updated_by'] = $request->user('admin')->id;
        $statistic->update($data);
        $statistics->forgetCache();

        return back()->with('notice', 'Statistics card updated.');
    }

    public function toggle(LandingStatistic $statistic, TrustedStatisticsService $statistics): RedirectResponse
    {
        $statistic->update(['is_enabled' => ! $statistic->is_enabled]);
        $statistics->forgetCache();

        return back()->with('notice', 'Statistics card availability updated.');
    }

    public function destroy(LandingStatistic $statistic, TrustedStatisticsService $statistics): RedirectResponse
    {
        $statistic->delete();
        $statistics->forgetCache();

        return back()->with('notice', 'Statistics card removed.');
    }

    private function validatedStatistic(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'stat_key' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9 _-]+$/', Rule::unique('landing_statistics', 'stat_key')->ignore($ignoreId)],
            'title' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:180'],
            'real_time_metric' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9_]+$/'],
            'icon' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/'],
            'icon_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'card_background' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'card_text_color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'manual_value' => ['required', 'string', 'max:40'],
            'prefix' => ['nullable', 'string', 'max:10'],
            'suffix' => ['nullable', 'string', 'max:10'],
            'decimal_precision' => ['required', 'integer', 'min:0', 'max:4'],
            'source_override' => ['nullable', Rule::in(['realtime', 'manual'])],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'is_enabled' => ['sometimes', 'boolean'],
            'animate' => ['sometimes', 'boolean'],
        ]);
    }
}
