@extends('layouts.admin')

@section('content')
@php
    $illustrationEnabled = filter_var($settings['hero_illustration_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $illustrationAnimationEnabled = filter_var($settings['hero_illustration_animation_enabled'] ?? ($settings['hero_animation_enabled'] ?? true), FILTER_VALIDATE_BOOLEAN);
    $illustrationSpeed = (string) ($settings['hero_illustration_animation_speed'] ?? '1');
    $illustrationOrbitsEnabled = filter_var($settings['hero_illustration_orbits_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN);
    $illustrationPlatforms = json_decode((string) ($settings['hero_illustration_platforms'] ?? ''), true);
    $illustrationPlatforms = is_array($illustrationPlatforms) ? $illustrationPlatforms : ['youtube', 'tiktok', 'instagram', 'facebook', 'x', 'vimeo', 'dailymotion'];
    $illustrationPlatformSettings = array_fill_keys(['youtube', 'tiktok', 'instagram', 'facebook', 'x', 'vimeo', 'dailymotion'], false);
    foreach ($illustrationPlatforms as $illustrationPlatform) {
        if (array_key_exists($illustrationPlatform, $illustrationPlatformSettings)) {
            $illustrationPlatformSettings[$illustrationPlatform] = true;
        }
    }
    $illustrationPrimary = (string) ($settings['hero_illustration_primary_color'] ?? '#8b3dff');
    $illustrationSecondary = (string) ($settings['hero_illustration_secondary_color'] ?? '#5b2be8');
@endphp
<div class="admin-page-heading">
    <div>
        <p class="admin-eyebrow">Content</p>
        <h1>Landing Page</h1>
        <p>Manage the animated illustration shown beside the homepage hero.</p>
    </div>
</div>

<section class="admin-card admin-settings-card hero-media-card">
    <div class="admin-card-heading">
        <div>
            <h2><i data-lucide="image-play"></i> Hero Section</h2>
            <p>The illustration uses local SVG assets and can be tuned without changing the homepage layout.</p>
        </div>
        <span class="admin-status status-active">Homepage hero</span>
    </div>

    <form method="POST" action="{{ route('admin.content.landing-page.hero-media.update') }}" enctype="multipart/form-data" class="hero-media-form">
        @csrf
        @method('PUT')
        <input type="hidden" name="action" value="save" data-hero-media-action>
        <input type="hidden" name="hero_illustration_controls_present" value="1">

        <div class="hero-illustration-cms-grid">
            <div class="hero-illustration-cms-preview">
                <span class="admin-field-label">Live illustration preview</span>
                @include('marketing.partials.hero-illustration', [
                    'animationEnabled' => $illustrationAnimationEnabled,
                    'animationSpeed' => in_array((float) $illustrationSpeed, [0.75, 1, 1.25], true) ? (float) $illustrationSpeed : 1,
                    'orbitsEnabled' => $illustrationOrbitsEnabled,
                    'primaryColor' => preg_match('/^#[0-9a-fA-F]{6}$/', $illustrationPrimary) ? $illustrationPrimary : '#8b3dff',
                    'secondaryColor' => preg_match('/^#[0-9a-fA-F]{6}$/', $illustrationSecondary) ? $illustrationSecondary : '#5b2be8',
                    'platformSettings' => $illustrationPlatformSettings,
                ])
            </div>
            <div class="hero-media-fields hero-illustration-cms-fields">
                <div class="hero-illustration-cms-options">
                    <label class="admin-toggle hero-media-toggle"><input type="checkbox" name="hero_illustration_enabled" value="1" @checked($illustrationEnabled)><span></span><b>Show hero illustration</b></label>
                    <label class="admin-toggle hero-media-toggle"><input type="checkbox" name="hero_illustration_animation_enabled" value="1" @checked($illustrationAnimationEnabled)><span></span><b>Enable floating animations</b></label>
                    <label class="admin-toggle hero-media-toggle"><input type="checkbox" name="hero_illustration_orbits_enabled" value="1" @checked($illustrationOrbitsEnabled)><span></span><b>Show orbital rings</b></label>
                </div>

                <label class="admin-field">
                    <span>Animation speed</span>
                    <select name="hero_illustration_animation_speed" class="admin-select">
                        <option value="0.75" @selected($illustrationSpeed === '0.75')>Slow</option>
                        <option value="1" @selected($illustrationSpeed === '1')>Standard</option>
                        <option value="1.25" @selected($illustrationSpeed === '1.25')>Expressive</option>
                    </select>
                </label>

                <div class="hero-illustration-color-grid">
                    <label class="admin-field"><span>Primary glow</span><input type="color" name="hero_illustration_primary_color" value="{{ $illustrationPrimary }}"></label>
                    <label class="admin-field"><span>Secondary glow</span><input type="color" name="hero_illustration_secondary_color" value="{{ $illustrationSecondary }}"></label>
                </div>

                <fieldset class="hero-illustration-platforms">
                    <legend>Visible platform icons</legend>
                    <input type="hidden" name="hero_illustration_platforms_present" value="1">
                    <div class="hero-illustration-platform-checks">
                        @foreach(['youtube' => 'YouTube', 'tiktok' => 'TikTok', 'instagram' => 'Instagram', 'facebook' => 'Facebook', 'x' => 'X', 'vimeo' => 'Vimeo', 'dailymotion' => 'Dailymotion'] as $key => $label)
                            <label><input type="checkbox" name="hero_illustration_platforms[]" value="{{ $key }}" @checked(in_array($key, $illustrationPlatforms, true))><span>{{ $label }}</span></label>
                        @endforeach
                    </div>
                </fieldset>
            </div>
        </div>

        <div class="hero-illustration-cms-actions">
            <small class="admin-help">SVG icons are served locally from <code>public/images/hero</code>. The legacy media fields below remain available for compatibility but are no longer rendered in the illustration.</small>
            <button type="submit" class="admin-secondary-button" name="action" value="reset_illustration"><i data-lucide="rotate-ccw"></i> Reset illustration</button>
        </div>

        <div class="hero-media-grid">
            <div class="hero-media-preview-wrap">
                <span class="admin-field-label">Legacy media preview</span>
                <div class="hero-media-preview">
                    <img src="{{ $heroImageUrl }}" alt="Current homepage hero landscape" data-hero-media-preview>
                </div>
                <small class="admin-help">16:9 preview · local asset · object-fit cover</small>
            </div>

            <div class="hero-media-fields">
                <label class="admin-field">
                    <span>Upload or replace image</span>
                    <input type="file" name="hero_image" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" data-hero-media-input>
                    <small>JPG, PNG or WebP · maximum 10 MB · minimum 640 × 360.</small>
                </label>

                <div class="hero-media-actions">
                    <button type="submit" class="admin-secondary-button" name="action" value="remove"><i data-lucide="image-off"></i> Remove image</button>
                    <button type="submit" class="admin-secondary-button" name="action" value="reset"><i data-lucide="rotate-ccw"></i> Reset to default</button>
                </div>

                <label class="admin-field">
                    <span>Optional demo video</span>
                    <input type="file" name="hero_demo_video" accept=".mp4,.webm,.mov,video/mp4,video/webm,video/quicktime">
                    <small>MP4, WebM or MOV · maximum 100 MB. Native playback controls appear only when a video is configured.</small>
                </label>

                @if(!empty($settings['hero_demo_video_url']))
                    <label class="admin-toggle hero-media-toggle"><input type="checkbox" name="remove_demo_video" value="1"><span></span><b>Remove configured demo video</b></label>
                @endif

                <label class="admin-toggle hero-media-toggle"><input type="checkbox" name="hero_animation_enabled" value="1" @checked(filter_var($settings['hero_animation_enabled'] ?? true, FILTER_VALIDATE_BOOLEAN))><span></span><b>Enable subtle cinematic zoom animation</b></label>
            </div>
        </div>

        <div class="admin-settings-submit hero-media-submit">
            <button class="admin-primary-button" type="submit"><i data-lucide="save"></i> Save hero media</button>
        </div>
    </form>
</section>
@endsection
