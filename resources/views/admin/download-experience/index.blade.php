@extends('layouts.admin')

@php
    $sections = [
        'general' => ['General', 'settings', 'Core downloader defaults'],
        'formats' => ['Formats & Quality', 'sliders-horizontal', 'Formats, resolutions and bitrates'],
        'errors' => ['Error Messages', 'message-square-warning', 'Failed-analysis and processing states'],
        'access' => ['Feature Access', 'crown', 'Free and premium permissions'],
        'plans' => ['Plan Permissions', 'layers-3', 'Package access and limits'],
        'preview' => ['Video Preview', 'play-circle', 'Authorized playback controls'],
        'appearance' => ['Card Appearance', 'panel-top', 'Result card content and style'],
        'reuse' => ['Download Reuse', 'database', 'Caching and duplicate prevention'],
        'limits' => ['Limits & Processing', 'gauge', 'Quotas and processing rules'],
    ];
    $activePlans = $plans->where('is_active', true)->whereNull('archived_at');
    $activePlanOptions = $activePlans->map(fn ($plan): array => ['id' => $plan->id, 'label' => $plan->name])->values();
    $resolutionFeatures = $features->where('kind', 'resolution');
    $formatOptions = $features->where('kind', 'format')->pluck('target_value')->filter()->unique()->values();
    $premiumResolutionPlanIds = json_decode((string) ($settings['download_resolution_premium_plan_ids'] ?? '[]'), true) ?: [];
    $appearanceDefaults = [
        'download_card_heading' => $settings['download_card_heading'] ?? 'Video found',
        'download_card_description' => $settings['download_card_description'] ?? 'Select your preferred format and quality.',
        'download_card_button_label' => $settings['download_card_button_label'] ?? 'Download video',
        'download_card_preview_label' => $settings['download_card_preview_label'] ?? 'Quick preview',
        'download_card_border_radius' => $settings['download_card_border_radius'] ?? 18,
        'download_card_primary_color' => $settings['download_card_primary_color'] ?? '#7c3aed',
    ];
@endphp

@section('content')
<div class="admin-page-heading download-experience-heading">
    <div>
        <p class="admin-eyebrow">Downloader controls</p>
        <h1>Download Experience</h1>
        <p>Manage customer access, processing limits and result-card behavior from one compact control center.</p>
    </div>
    <span class="admin-status status-active"><i data-lucide="database"></i> Live configuration</span>
</div>

<div class="download-experience-shell" x-data="adminDownloadExperience('{{ $tab }}')" @input.window="dirty = true" @change.window="dirty = true" @submit.window="dirty = false" @beforeunload.window="if (dirty) $event.returnValue = ''">
    <aside class="download-experience-nav" aria-label="Download Experience sections">
        <div class="download-experience-nav-title"><strong>Download Experience</strong><small>Settings center</small></div>
        @foreach($sections as $key => $item)
            <a href="{{ route('admin.download-experience.index', ['tab' => $key]) }}" class="download-experience-nav-link" :class="tab === '{{ $key }}' ? 'is-active' : ''" @click.prevent="switchTab('{{ $key }}', $event)">
                <i data-lucide="{{ $item[1] }}"></i>
                <span><strong>{{ $item[0] }}</strong><small>{{ $item[2] }}</small></span>
                <i data-lucide="chevron-right" class="download-experience-chevron"></i>
            </a>
        @endforeach
    </aside>

    <main class="download-experience-main">
        <div class="download-experience-loading" x-show="loading" x-cloak role="status" aria-live="polite">
            <span class="download-experience-skeleton-line"></span>
            <span class="download-experience-skeleton-line short"></span>
            <span class="download-experience-skeleton-block"></span>
            <span>Loading settings…</span>
        </div>
        <div id="download-experience-content">
        @fragment('download-experience-content')
        @if(in_array($tab, ['plans', 'limits'], true))
            @include('admin.download-experience._plan-forms', ['formPrefix' => ''])
        @endif
        @if($tab === 'general')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading">
                <div><p class="download-section-kicker">Workspace defaults</p><h2>General settings</h2><p>These controls apply to the downloader before feature- and package-level checks are evaluated.</p></div>
                <span class="download-section-badge"><i data-lucide="shield-check"></i> Server enforced</span>
            </div>
            <div class="download-experience-summary-grid">
                <article><span class="admin-kpi-icon tone-blue"><i data-lucide="list-checks"></i></span><div><strong>{{ $features->count() }}</strong><small>Managed features</small></div></article>
                <article><span class="admin-kpi-icon tone-purple"><i data-lucide="crown"></i></span><div><strong>{{ $features->where('access_mode', 'premium')->count() }}</strong><small>General premium</small></div></article>
                <article><span class="admin-kpi-icon tone-green"><i data-lucide="layers-3"></i></span><div><strong>{{ $activePlans->count() }}</strong><small>Active packages</small></div></article>
            </div>
            <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-settings-form" x-data="{ dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf @method('PUT')
                @foreach($appearanceDefaults as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="download-settings-group">
                    <div class="download-settings-group-heading"><h3>Downloader behavior</h3><p>Use a compact toggle row for each global behavior setting.</p></div>
                    <label class="download-setting-row"><span><strong>Reuse available files</strong><small>Deliver an authorized processed file when it is still valid.</small></span><span class="download-setting-control"><input type="hidden" name="download_reuse_enabled" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_reuse_enabled" value="1" @checked(($settings['download_reuse_enabled'] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                    <label class="download-setting-row"><span><strong>Preview entry point</strong><small>Show quick-preview actions only when authorized media is available.</small></span><span class="download-setting-control"><input type="hidden" name="download_preview_enabled" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_preview_enabled" value="1" @checked(($settings['download_preview_enabled'] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                    <label class="download-setting-row"><span><strong>Priority queue</strong><small>Allow eligible plans to request priority processing.</small></span><span class="download-setting-control"><input type="hidden" name="download_priority_queue_enabled" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_priority_queue_enabled" value="1" @checked(($settings['download_priority_queue_enabled'] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                </div>
                <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save changes'"></span></button></div>
            </form>
        </section>
        @endif

        @if($tab === 'formats')
        <section class="admin-card download-experience-card" x-data="{ category: 'video-formats', resolutionModal: false }">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Available output</p><h2>Formats &amp; Quality</h2><p>Only configured engine formats and resolutions are shown to customers.</p></div><div class="download-experience-card-actions"><span class="download-section-badge"><i data-lucide="sliders-horizontal"></i> {{ $features->whereIn('kind', ['format', 'resolution', 'audio_bitrate'])->count() }} rules</span><button type="button" class="admin-primary-button" @click="resolutionModal = true"><i data-lucide="plus"></i> <span x-text="category === 'video-resolutions' ? 'Add resolution' : 'Add rule'"></span></button></div></div>
            <div class="download-category-tabs" role="tablist" aria-label="Format categories">
                <button type="button" :class="category === 'video-formats' ? 'is-active' : ''" @click="category = 'video-formats'">Video formats</button>
                <button type="button" :class="category === 'video-resolutions' ? 'is-active' : ''" @click="category = 'video-resolutions'">Video resolutions</button>
                <button type="button" :class="category === 'audio-formats' ? 'is-active' : ''" @click="category = 'audio-formats'">Audio formats</button>
                <button type="button" :class="category === 'audio-bitrates' ? 'is-active' : ''" @click="category = 'audio-bitrates'">Audio bitrates</button>
            </div>
            <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-settings-form mb-5" x-show="category === 'video-resolutions'" x-cloak x-data="{ dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf @method('PUT')
                @foreach($appearanceDefaults as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="download-settings-group">
                    <div class="download-settings-group-heading"><h3>Automatic resolution discovery</h3><p>Source dimensions come from authorized provider metadata. Unknown heights inherit these defaults and never become free by assumption.</p></div>
                    <label class="download-setting-row"><span><strong>Discover new source resolutions</strong><small>Create a database rule when a provider returns a new native height.</small></span><span class="download-setting-control"><input type="hidden" name="download_resolution_auto_discovery" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_resolution_auto_discovery" value="1" @checked(($settings['download_resolution_auto_discovery'] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                    <label class="download-setting-row"><span><strong>Show discovered resolutions</strong><small>Include discovered native qualities in the customer selector.</small></span><span class="download-setting-control"><input type="hidden" name="download_resolution_show_discovered" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_resolution_show_discovered" value="1" @checked(($settings['download_resolution_show_discovered'] ?? '1') === '1')><span></span><b>Visible</b></label></span></label>
                    <label class="download-setting-row"><span><strong>Show locked premium qualities</strong><small>Keep available but restricted source qualities visible with the lock icon.</small></span><span class="download-setting-control"><input type="hidden" name="download_resolution_show_locked" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_resolution_show_locked" value="1" @checked(($settings['download_resolution_show_locked'] ?? '1') === '1')><span></span><b>Visible</b></label></span></label>
                    <label class="download-setting-row"><span><strong>Hide disabled resolutions</strong><small>Disabled rules are excluded from public quality options.</small></span><span class="download-setting-control"><input type="hidden" name="download_resolution_hide_disabled" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_resolution_hide_disabled" value="1" @checked(($settings['download_resolution_hide_disabled'] ?? '1') === '1')><span></span><b>Hidden</b></label></span></label>
                    <div class="admin-form-grid">
                        <label class="admin-field"><span>Default access for new resolutions</span><select name="download_resolution_new_access" class="admin-select"><option value="everyone" @selected(($settings['download_resolution_new_access'] ?? 'premium') === 'everyone')>Everyone / Free</option><option value="premium" @selected(($settings['download_resolution_new_access'] ?? 'premium') === 'premium')>Premium</option><option value="plans" @selected(($settings['download_resolution_new_access'] ?? 'premium') === 'plans')>Selected packages</option><option value="disabled" @selected(($settings['download_resolution_new_access'] ?? 'premium') === 'disabled')>Disabled</option></select></label>
                        <label class="admin-field"><span>Premium threshold (height)</span><select name="download_resolution_premium_threshold" class="admin-select">@foreach($resolutionFeatures as $resolution)<option value="{{ $resolution->pixel_height }}" @selected((int) ($settings['download_resolution_premium_threshold'] ?? 1080) === (int) $resolution->pixel_height)>{{ $resolution->resolution_identifier ?: $resolution->pixel_height.'p' }} and above</option>@endforeach</select></label>
                        <label class="admin-field sm:col-span-2"><span>Default eligible premium packages</span><div class="admin-multiselect" x-data='adminMultiSelect(@json($activePlanOptions), @json($premiumResolutionPlanIds), "download_resolution_premium_plan_ids[]")' @keydown.escape.window="closeMenu()" @click.document="handleDocumentClick($event)">
                                <div class="admin-multiselect-input" @click="open = !open"><button type="button" @click.stop="selectAll()">All</button><input type="search" x-model="query" @focus="open = true" placeholder="Search packages" aria-label="Search eligible packages"><button type="button" @click.stop="clearAll()">Clear</button><i data-lucide="chevron-down"></i></div>
                                <div class="admin-selected-tags"><template x-for="option in selectedOptions" :key="option.id"><span class="admin-filter-tag"><span x-text="option.label"></span><button type="button" @click="remove(option.id)" :aria-label="`Remove ${option.label}`">×</button></span></template><span x-show="selected.length === 0" class="admin-multiselect-placeholder">No packages selected</span></div>
                                <div class="admin-multiselect-options" x-show="open" x-transition x-cloak><template x-for="option in filteredOptions" :key="option.id"><label><input type="checkbox" :value="option.id" :checked="isSelected(option.id)" @change="toggle(option.id)"><span x-text="option.label"></span></label></template><span x-show="filteredOptions.length === 0" class="admin-multiselect-placeholder">No matching packages</span></div>
                                <template x-for="value in selected" :key="value"><input type="hidden" :name="field" :value="value"></template>
                            </div></label>
                    </div>
                </div>
                <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save discovery settings'"></span></button><button type="submit" form="reset-resolution-defaults" class="admin-secondary-button" onclick="return confirm('Restore the complete resolution library and default access rules? Existing custom discovered rules will be preserved.')"><i data-lucide="rotate-ccw"></i> Reset defaults</button></div>
            </form>
            <form id="reset-resolution-defaults" method="POST" action="{{ route('admin.download-experience.reset-defaults') }}">@csrf</form>
            <div class="download-table-wrap"><div class="download-feature-table download-feature-table-wide">
                <div class="download-feature-table-head"><span>Format / quality</span><span>Status</span><span>Access</span><span>Settings</span></div>
                @foreach($features->whereIn('kind', ['format', 'resolution', 'audio_bitrate']) as $feature)
                    @php $category = $feature->kind === 'resolution' ? 'video-resolutions' : ($feature->kind === 'audio_bitrate' ? 'audio-bitrates' : (in_array($feature->target_value, ['mp3', 'm4a'], true) ? 'audio-formats' : 'video-formats')); @endphp
                    <form method="POST" action="{{ route('admin.download-experience.features.update', $feature) }}" class="download-feature-table-row" x-show="category === '{{ $category }}'" x-data="{ access: @js($feature->access_mode), advanced: false, dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                        @csrf @method('PUT')
                        <div class="download-feature-label"><span class="download-feature-icon"><i data-lucide="{{ $feature->kind === 'resolution' ? 'monitor' : ($feature->kind === 'audio_bitrate' ? 'music-2' : 'file-video-2') }}"></i></span><span><strong>{{ $feature->name }}</strong><small>{{ $feature->target_value ?: $feature->key }}</small></span></div>
                        <label class="admin-toggle compact-toggle"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" @checked($feature->is_enabled)><span></span><b>{{ $feature->is_enabled ? 'Enabled' : 'Disabled' }}</b></label>
                        <label class="download-inline-field"><span class="sr-only">Access mode</span><select name="access_mode" class="admin-select" x-model="access"><option value="everyone">Everyone / Free</option><option value="registered">Registered users</option><option value="premium">All premium</option><option value="plans">Selected packages</option><option value="disabled">Disabled</option></select></label>
                        <button type="button" class="download-settings-button" @click="advanced = !advanced" :aria-expanded="advanced"><i data-lucide="sliders-horizontal"></i><span x-text="advanced ? 'Close' : 'Settings'"></span></button>
                        <div class="download-feature-advanced" x-show="advanced" x-transition x-cloak>
                            @if($feature->kind === 'resolution')
                                <label class="admin-field"><span>Display name</span><input name="name" value="{{ $feature->name }}" required></label>
                                <label class="admin-field"><span>Resolution identifier</span><input name="resolution_identifier" value="{{ $feature->resolution_identifier ?: $feature->target_value }}" required></label>
                                <label class="admin-field"><span>Pixel width</span><input type="number" name="pixel_width" min="1" value="{{ $feature->pixel_width }}" required></label>
                                <label class="admin-field"><span>Pixel height</span><input type="number" name="pixel_height" min="1" value="{{ $feature->pixel_height }}" required></label>
                                <label class="admin-field"><span>Processing mode</span><select name="processing_mode" class="admin-select"><option value="native_only" @selected(($feature->processing_mode ?: 'native_only') === 'native_only')>Native resolution only</option><option value="native_and_downscale" @selected($feature->processing_mode === 'native_and_downscale')>Native and downscaling</option><option value="upscale" @selected($feature->processing_mode === 'upscale')>Upscaling using FFmpeg</option></select></label>
                                <label class="admin-field"><span>Quality badge text</span><input name="quality_badge" value="{{ $feature->quality_badge }}" placeholder="Automatic"></label>
                                <label class="admin-field"><span>Badge color</span><input name="badge_color" value="{{ $feature->badge_color ?: '#8b5cf6' }}" pattern="^#[0-9A-Fa-f]{6}$" placeholder="#8b5cf6"></label>
                                <label class="admin-field"><span>Description</span><input name="description" value="{{ $feature->description }}"></label>
                            @endif
                            <label class="admin-field"><span>Customer label</span><input name="display_label" value="{{ $feature->display_label }}" placeholder="Automatic"></label>
                            <label class="admin-field"><span>Display order</span><input type="number" name="display_order" min="0" value="{{ $feature->display_order }}"></label>
                            <label class="admin-field"><span>Upgrade message</span><input name="upgrade_message" value="{{ $feature->upgrade_message }}"></label>
                            <label class="admin-toggle compact-toggle"><input type="hidden" name="show_lock_icon" value="0"><input type="checkbox" name="show_lock_icon" value="1" @checked($feature->show_lock_icon)><span></span><b>Lock icon</b></label>
                            <label class="admin-toggle compact-toggle"><input type="hidden" name="show_premium_icon" value="0"><input type="checkbox" name="show_premium_icon" value="1" @checked($feature->show_premium_icon)><span></span><b>Premium icon</b></label>
                            <label x-show="access === 'plans'" x-cloak class="admin-field download-plan-picker"><span>Eligible packages</span><div class="admin-multiselect" x-data='adminMultiSelect(@json($activePlanOptions), @json($feature->plans->pluck("id")->values()), "plan_ids[]")' @keydown.escape.window="closeMenu()" @click.document="handleDocumentClick($event)">
                                    <div class="admin-multiselect-input" @click="open = !open"><button type="button" @click.stop="selectAll()">All</button><input type="search" x-model="query" @focus="open = true" placeholder="Search packages" aria-label="Search eligible packages"><button type="button" @click.stop="clearAll()">Clear</button><i data-lucide="chevron-down"></i></div>
                                    <div class="admin-selected-tags"><template x-for="option in selectedOptions" :key="option.id"><span class="admin-filter-tag"><span x-text="option.label"></span><button type="button" @click="remove(option.id)" :aria-label="`Remove ${option.label}`">×</button></span></template><span x-show="selected.length === 0" class="admin-multiselect-placeholder">No packages selected</span></div>
                                    <div class="admin-multiselect-options" x-show="open" x-transition x-cloak><template x-for="option in filteredOptions" :key="option.id"><label><input type="checkbox" :value="option.id" :checked="isSelected(option.id)" @change="toggle(option.id)"><span x-text="option.label"></span></label></template><span x-show="filteredOptions.length === 0" class="admin-multiselect-placeholder">No matching packages</span></div>
                                    <template x-for="value in selected" :key="value"><input type="hidden" :name="field" :value="value"></template>
                                </div></label>
                            <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save rule'"></span></button></div>
                        </div>
                    </form>
                @endforeach
            </div></div>
            <div x-show="resolutionModal" x-cloak class="admin-modal" role="dialog" aria-modal="true" aria-labelledby="add-resolution-title" @keydown.escape.window="resolutionModal = false">
                <div class="admin-modal-backdrop" @click="resolutionModal = false"></div>
                <div class="admin-modal-panel" @click.stop>
                    <button type="button" class="admin-modal-close" aria-label="Close add resolution dialog" @click="resolutionModal = false"><i data-lucide="x"></i></button>
                    <div class="admin-card-heading"><div><p class="admin-eyebrow">Dynamic quality</p><h2 id="add-resolution-title">Add video resolution</h2><p>Native resolution is the safe default. Upscaling requires FFmpeg and package permission.</p></div></div>
                    <form method="POST" action="{{ route('admin.download-experience.resolutions.store') }}" class="admin-form-grid">
                        @csrf
                        <label class="admin-field"><span>Display name</span><input name="name" value="{{ old('name') }}" placeholder="8K Ultra HD" required></label>
                        <label class="admin-field"><span>Resolution identifier</span><input name="resolution_identifier" value="{{ old('resolution_identifier') }}" placeholder="4320p" required></label>
                        <label class="admin-field"><span>Width (px)</span><input type="number" name="pixel_width" min="1" value="{{ old('pixel_width') }}" required></label>
                        <label class="admin-field"><span>Height (px)</span><input type="number" name="pixel_height" min="1" value="{{ old('pixel_height') }}" required></label>
                        <label class="admin-field"><span>Processing mode</span><select name="processing_mode" class="admin-select"><option value="native_only">Native resolution only</option><option value="native_and_downscale">Native and downscaling</option><option value="upscale">Upscaling using FFmpeg</option></select></label>
                        <label class="admin-field"><span>Access</span><select name="access_mode" class="admin-select"><option value="everyone">Everyone / Free</option><option value="premium">All premium</option><option value="plans">Selected packages</option><option value="disabled">Disabled</option></select></label>
                        <label class="admin-field"><span>Quality badge text</span><input name="quality_badge" placeholder="Automatic"></label>
                        <label class="admin-field"><span>Badge color</span><input name="badge_color" value="#8b5cf6" pattern="^#[0-9A-Fa-f]{6}$"></label>
                        <label class="admin-field"><span>Display order</span><input type="number" name="display_order" min="0" value="{{ old('display_order', 190) }}" required></label>
                            <label class="admin-field"><span>Eligible packages</span><div class="admin-multiselect" x-data='adminMultiSelect(@json($activePlanOptions), [], "plan_ids[]")' @keydown.escape.window="closeMenu()" @click.document="handleDocumentClick($event)">
                                    <div class="admin-multiselect-input" @click="open = !open"><button type="button" @click.stop="selectAll()">All</button><input type="search" x-model="query" @focus="open = true" placeholder="Search packages" aria-label="Search eligible packages"><button type="button" @click.stop="clearAll()">Clear</button><i data-lucide="chevron-down"></i></div>
                                    <div class="admin-selected-tags"><template x-for="option in selectedOptions" :key="option.id"><span class="admin-filter-tag"><span x-text="option.label"></span><button type="button" @click="remove(option.id)" :aria-label="`Remove ${option.label}`">×</button></span></template><span x-show="selected.length === 0" class="admin-multiselect-placeholder">No packages selected</span></div>
                                    <div class="admin-multiselect-options" x-show="open" x-transition x-cloak><template x-for="option in filteredOptions" :key="option.id"><label><input type="checkbox" :value="option.id" :checked="isSelected(option.id)" @change="toggle(option.id)"><span x-text="option.label"></span></label></template><span x-show="filteredOptions.length === 0" class="admin-multiselect-placeholder">No matching packages</span></div>
                                    <template x-for="value in selected" :key="value"><input type="hidden" :name="field" :value="value"></template>
                                </div></label>
                        <label class="admin-toggle compact-toggle"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" checked><span></span><b>Resolution enabled</b></label>
                        <div class="admin-form-actions"><button type="button" class="admin-secondary-button" @click="resolutionModal = false">Cancel</button><button type="submit" class="admin-primary-button"><i data-lucide="save"></i> Add resolution</button></div>
                    </form>
                </div>
            </div>
        </section>
        @endif

        @if($tab === 'errors')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Recovery experience</p><h2>Error Messages</h2><p>Customize the verified failure state shown after an analysis or processing error. Backend error codes and restrictions remain enforced.</p></div><span class="download-section-badge"><i data-lucide="shield-check"></i> Server enforced</span></div>
            <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-settings-form" x-data="{ dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf @method('PUT')
                @foreach($appearanceDefaults as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="download-error-message-grid">
                    @foreach($errorMessages as $code => $message)
                        <article class="download-error-message-editor">
                            <div class="download-error-message-editor-heading"><span><i data-lucide="{{ $message['icon'] }}"></i><strong>{{ str_replace('_', ' ', ucfirst($code)) }}</strong></span><code>{{ $code }}</code></div>
                            <div class="admin-form-grid">
                                <label class="admin-field"><span>Title</span><input name="download_error_messages[{{ $code }}][title]" value="{{ $message['title'] }}" maxlength="120"></label>
                                <label class="admin-field"><span>Icon name</span><input name="download_error_messages[{{ $code }}][icon]" value="{{ $message['icon'] }}" maxlength="60"></label>
                                <label class="admin-field sm:col-span-2"><span>Description</span><textarea name="download_error_messages[{{ $code }}][description]" rows="2" maxlength="255">{{ $message['description'] }}</textarea></label>
                                <label class="admin-field"><span>Badge text</span><input name="download_error_messages[{{ $code }}][badge]" value="{{ $message['badge'] }}" maxlength="60"></label>
                                <label class="admin-field"><span>Primary action label</span><input name="download_error_messages[{{ $code }}][action_label]" value="{{ $message['action_label'] }}" maxlength="60"></label>
                                <label class="admin-field sm:col-span-2"><span>Help message</span><textarea name="download_error_messages[{{ $code }}][help_message]" rows="2" maxlength="255">{{ $message['help_message'] }}</textarea></label>
                            </div>
                            <div class="download-error-message-flags"><label class="admin-toggle compact-toggle"><input type="hidden" name="download_error_messages[{{ $code }}][contact_support]" value="0"><input type="checkbox" name="download_error_messages[{{ $code }}][contact_support]" value="1" @checked($message['contact_support'])><span></span><b>Show Contact Support</b></label><label class="admin-toggle compact-toggle"><input type="hidden" name="download_error_messages[{{ $code }}][retryable]" value="0"><input type="checkbox" name="download_error_messages[{{ $code }}][retryable]" value="1" @checked($message['retryable'])><span></span><b>Retryable</b></label></div>
                        </article>
                    @endforeach
                </div>
                <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save error messages'"></span></button></div>
            </form>
        </section>
        @endif

        @if($tab === 'access')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Entitlement policies</p><h2>Feature Access</h2><p>Configure each customer-facing capability without duplicating subscription rules.</p></div><span class="download-section-badge"><i data-lucide="lock-keyhole"></i> Central policy</span></div>
            <div class="download-table-wrap"><div class="download-feature-table">
                <div class="download-feature-table-head"><span>Feature</span><span>Status</span><span>Access</span><span>Settings</span></div>
                @foreach($features->where('kind', 'feature') as $feature)
                    <form method="POST" action="{{ route('admin.download-experience.features.update', $feature) }}" class="download-feature-table-row" x-data="{ access: @js($feature->access_mode), advanced: false, dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                        @csrf @method('PUT')
                        <div class="download-feature-label"><span class="download-feature-icon"><i data-lucide="{{ str_starts_with($feature->key, 'preview.') ? 'play-circle' : (str_starts_with($feature->key, 'processing.') ? 'zap' : 'sparkles') }}"></i></span><span><strong>{{ $feature->name }}</strong><small>{{ $feature->description }}</small></span></div>
                        <label class="admin-toggle compact-toggle"><input type="hidden" name="is_enabled" value="0"><input type="checkbox" name="is_enabled" value="1" @checked($feature->is_enabled)><span></span><b>{{ $feature->is_enabled ? 'Enabled' : 'Disabled' }}</b></label>
                        <label class="download-inline-field"><span class="sr-only">Access mode</span><select name="access_mode" class="admin-select" x-model="access"><option value="everyone">Everyone / Free</option><option value="registered">Registered users</option><option value="premium">All premium</option><option value="plans">Selected packages</option><option value="disabled">Disabled</option></select></label>
                        <button type="button" class="download-settings-button" @click="advanced = !advanced" :aria-expanded="advanced"><i data-lucide="sliders-horizontal"></i><span x-text="advanced ? 'Close' : 'Settings'"></span></button>
                        <div class="download-feature-advanced" x-show="advanced" x-transition x-cloak>
                            <label class="admin-field"><span>Customer label</span><input name="display_label" value="{{ $feature->display_label }}" placeholder="Automatic"></label>
                            <label class="admin-field"><span>Display order</span><input type="number" name="display_order" min="0" value="{{ $feature->display_order }}"></label>
                            <label class="admin-field"><span>Upgrade message</span><input name="upgrade_message" value="{{ $feature->upgrade_message }}"></label>
                            <label class="admin-toggle compact-toggle"><input type="hidden" name="show_lock_icon" value="0"><input type="checkbox" name="show_lock_icon" value="1" @checked($feature->show_lock_icon)><span></span><b>Lock icon</b></label>
                            <label class="admin-toggle compact-toggle"><input type="hidden" name="show_premium_icon" value="0"><input type="checkbox" name="show_premium_icon" value="1" @checked($feature->show_premium_icon)><span></span><b>Premium icon</b></label>
                            <label x-show="access === 'plans'" x-cloak class="admin-field download-plan-picker"><span>Eligible packages</span><div class="admin-multiselect" x-data='adminMultiSelect(@json($activePlanOptions), @json($feature->plans->pluck("id")->values()), "plan_ids[]")' @keydown.escape.window="closeMenu()" @click.document="handleDocumentClick($event)">
                                    <div class="admin-multiselect-input" @click="open = !open"><button type="button" @click.stop="selectAll()">All</button><input type="search" x-model="query" @focus="open = true" placeholder="Search packages" aria-label="Search eligible packages"><button type="button" @click.stop="clearAll()">Clear</button><i data-lucide="chevron-down"></i></div>
                                    <div class="admin-selected-tags"><template x-for="option in selectedOptions" :key="option.id"><span class="admin-filter-tag"><span x-text="option.label"></span><button type="button" @click="remove(option.id)" :aria-label="`Remove ${option.label}`">×</button></span></template><span x-show="selected.length === 0" class="admin-multiselect-placeholder">No packages selected</span></div>
                                    <div class="admin-multiselect-options" x-show="open" x-transition x-cloak><template x-for="option in filteredOptions" :key="option.id"><label><input type="checkbox" :value="option.id" :checked="isSelected(option.id)" @change="toggle(option.id)"><span x-text="option.label"></span></label></template><span x-show="filteredOptions.length === 0" class="admin-multiselect-placeholder">No matching packages</span></div>
                                    <template x-for="value in selected" :key="value"><input type="hidden" :name="field" :value="value"></template>
                                </div></label>
                            <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save rule'"></span></button></div>
                        </div>
                    </form>
                @endforeach
            </div></div>
        </section>
        @endif

        @if($tab === 'plans')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Package comparison</p><h2>Plan Permissions</h2><p>Package values are edited in-place and remain synchronized with subscription management.</p></div><a href="{{ route('admin.subscriptions.index') }}" class="admin-secondary-button">Manage packages <i data-lucide="arrow-up-right"></i></a></div>
            <div class="download-matrix-wrap"><table class="download-permission-matrix"><thead><tr><th>Permission</th>@foreach($plans as $plan)<th><span>{{ $plan->name }}</span><small>{{ $plan->is_active && ! $plan->archived_at ? 'Active' : 'Unavailable' }}</small></th>@endforeach</tr></thead><tbody>
                <tr><th>Daily downloads</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="download_limit" min="0" value="{{ $plan->download_limit }}" placeholder="Unlimited" aria-label="{{ $plan->name }} daily downloads"></td>@endforeach</tr>
                <tr>
                    <th>Maximum quality</th>
                    @foreach($plans as $plan)
                        <td>
                            <select form="plan-form-{{ $plan->id }}" name="max_quality" class="admin-select" aria-label="{{ $plan->name }} maximum quality">
                                <option value="">Engine default / unlimited</option>
                                @foreach($resolutionFeatures as $resolution)
                                    <option value="{{ $resolution->resolution_identifier ?: $resolution->target_value }}" @selected(($plan->max_quality ?: '') === ($resolution->resolution_identifier ?: $resolution->target_value))>{{ $resolution->resolution_identifier ?: $resolution->pixel_height.'p' }}{{ $resolution->quality_badge ? ' · '.$resolution->quality_badge : '' }}</option>
                                @endforeach
                                @if($plan->max_quality && ! $resolutionFeatures->contains(fn ($resolution): bool => ($resolution->resolution_identifier ?: $resolution->target_value) === $plan->max_quality))
                                    <option value="{{ $plan->max_quality }}" selected>{{ $plan->max_quality }} · current</option>
                                @endif
                            </select>
                        </td>
                    @endforeach
                </tr>
                <tr><th>Allowed formats</th>@foreach($plans as $plan)<td><div class="admin-multiselect admin-multiselect-table" x-data='adminMultiSelect(@json($formatOptions->map(fn ($format): array => ["id" => $format, "label" => strtoupper($format)])->values()), @json($plan->formats ?? []), "formats[]")' @keydown.escape.window="closeMenu()" @click.document="handleDocumentClick($event)">
                            <div class="admin-multiselect-input" @click="open = !open"><input type="search" x-model="query" @focus="open = true" placeholder="Search formats" aria-label="{{ $plan->name }} formats"><i data-lucide="chevron-down"></i></div>
                            <div class="admin-selected-tags"><template x-for="option in selectedOptions" :key="option.id"><span class="admin-filter-tag"><span x-text="option.label"></span><button type="button" @click="remove(option.id)" :aria-label="`Remove ${option.label}`">×</button></span></template><span x-show="selected.length === 0" class="admin-multiselect-placeholder">No formats selected</span></div>
                            <div class="admin-multiselect-options" x-show="open" x-transition x-cloak><button type="button" class="admin-multiselect-action" @click="selectAll()">Select all</button><button type="button" class="admin-multiselect-action" @click="clearAll()">Clear all</button><template x-for="option in filteredOptions" :key="option.id"><label><input type="checkbox" :value="option.id" :checked="isSelected(option.id)" @change="toggle(option.id)"><span x-text="option.label"></span></label></template><span x-show="filteredOptions.length === 0" class="admin-multiselect-placeholder">No matching formats</span></div>
                            <template x-for="value in selected" :key="value"><input type="hidden" :form="`plan-form-{{ $plan->id }}`" name="formats[]" :value="value"></template>
                        </div></td>@endforeach</tr>
                <tr><th>Video preview</th>@foreach($plans as $plan)<td><span class="permission-result {{ $plan->premium_eligible ? 'is-yes' : 'is-derived' }}"><i data-lucide="{{ $plan->premium_eligible ? 'check' : 'minus' }}"></i>{{ $plan->premium_eligible ? 'Premium' : 'Feature policy' }}</span></td>@endforeach</tr>
                <tr><th>Audio download</th>@foreach($plans as $plan)<td><span class="permission-result {{ in_array('mp3', $plan->formats ?? [], true) ? 'is-yes' : 'is-no' }}"><i data-lucide="{{ in_array('mp3', $plan->formats ?? [], true) ? 'check' : 'minus' }}"></i>{{ in_array('mp3', $plan->formats ?? [], true) ? 'Allowed' : 'Not allowed' }}</span></td>@endforeach</tr>
                <tr><th>Priority queue</th>@foreach($plans as $plan)<td><label class="admin-toggle compact-toggle matrix-toggle"><input type="hidden" form="plan-form-{{ $plan->id }}" name="priority_processing" value="0"><input form="plan-form-{{ $plan->id }}" type="checkbox" name="priority_processing" value="1" @checked($plan->priority_processing)><span></span><b>{{ $plan->priority_processing ? 'Yes' : 'No' }}</b></label></td>@endforeach</tr>
                <tr><th>Batch downloads</th>@foreach($plans as $plan)<td><label class="admin-toggle compact-toggle matrix-toggle"><input type="hidden" form="plan-form-{{ $plan->id }}" name="bulk_downloads" value="0"><input form="plan-form-{{ $plan->id }}" type="checkbox" name="bulk_downloads" value="1" @checked($plan->bulk_downloads)><span></span><b>{{ $plan->bulk_downloads ? 'Yes' : 'No' }}</b></label></td>@endforeach</tr>
                <tr><th>Ad-free</th>@foreach($plans as $plan)<td><label class="admin-toggle compact-toggle matrix-toggle"><input type="hidden" form="plan-form-{{ $plan->id }}" name="ad_free" value="0"><input form="plan-form-{{ $plan->id }}" type="checkbox" name="ad_free" value="1" @checked($plan->ad_free)><span></span><b>{{ $plan->ad_free ? 'Yes' : 'No' }}</b></label></td>@endforeach</tr>
                <tr><th>Include lower package features</th>@foreach($plans as $plan)<td><label class="admin-toggle compact-toggle matrix-toggle"><input type="hidden" form="plan-form-{{ $plan->id }}" name="include_lower_package_features" value="0"><input form="plan-form-{{ $plan->id }}" type="checkbox" name="include_lower_package_features" value="1" @checked($plan->include_lower_package_features)><span></span><b>{{ $plan->include_lower_package_features ? 'Yes' : 'No' }}</b></label></td>@endforeach</tr>
            </tbody></table></div>
            <p class="download-matrix-note"><i data-lucide="info"></i> Feature access remains centralized in the Feature Access tab; this matrix edits package capabilities and limits only.</p>

            <div class="download-plan-feature-editor" x-data="{ query: '' }">
                <div class="download-plan-feature-editor-heading"><div><h3>Package Features</h3><p>Every configured downloader feature is shown from the database. A package toggle creates an explicit override; inherited access remains visible and server-enforced.</p></div><span class="download-section-badge"><i data-lucide="database"></i> {{ $features->count() }} live rules</span></div>
                <form id="bulk-plan-feature-form" method="POST" action="{{ route('admin.download-experience.plan-features.bulk') }}" class="download-plan-feature-bulk">
                    @csrf
                    <label class="admin-field"><span>Package</span><select name="plan_id" class="admin-select" required><option value="">Choose package</option>@foreach($plans as $plan)<option value="{{ $plan->id }}">{{ $plan->name }}</option>@endforeach</select></label>
                    <label class="admin-field"><span>Filter features</span><input type="search" x-model="query" placeholder="Search features, formats or qualities"></label>
                    <div class="download-plan-feature-bulk-actions"><button type="submit" name="bulk_action" value="enable" class="admin-secondary-button"><i data-lucide="check-check"></i> Enable selected</button><button type="submit" name="bulk_action" value="disable" class="admin-secondary-button"><i data-lucide="ban"></i> Disable selected</button></div>
                </form>
                <div class="download-plan-feature-table-wrap"><table class="download-plan-feature-table"><thead><tr><th>Select</th><th>Feature / capability</th>@foreach($plans as $plan)<th>{{ $plan->name }}<small>{{ $plan->include_lower_package_features ? 'Includes lower packages' : 'Explicit access' }}</small></th>@endforeach</tr></thead><tbody>
                        @foreach($features as $feature)
                            <tr x-show="!query || @js(strtolower($feature->name.' '.$feature->key.' '.($feature->target_value ?? ''))).includes(query.toLowerCase())">
                                <td><input form="bulk-plan-feature-form" type="checkbox" name="feature_ids[]" value="{{ $feature->id }}" aria-label="Select {{ $feature->name }}"></td>
                                <th><strong>{{ $feature->name }}</strong><small>{{ ucfirst(str_replace('_', ' ', $feature->kind)) }} · {{ $feature->key }}</small></th>
                                @foreach($plans as $plan)
                                    @php $enabled = (bool) data_get($planFeatureAccess, $feature->id.'.'.$plan->id, false); @endphp
                                    <td><form method="POST" action="{{ route('admin.download-experience.plan-features.update', [$plan, $feature]) }}" class="download-plan-feature-toggle">@csrf @method('PATCH')<input type="hidden" name="is_enabled" value="{{ $enabled ? 0 : 1 }}"><button type="submit" class="permission-toggle {{ $enabled ? 'is-enabled' : 'is-disabled' }}" aria-label="{{ $enabled ? 'Disable' : 'Enable' }} {{ $feature->name }} for {{ $plan->name }}"><span></span><b>{{ $enabled ? 'On' : 'Off' }}</b></button></form></td>
                                @endforeach
                            </tr>
                @endforeach
                    </tbody></table></div>
            </div>
        </section>
        @endif

        @if($tab === 'preview')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Authorized playback</p><h2>Video Preview</h2><p>Keep playback settings compact and use the same feature policies as the access table.</p></div></div>
            <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-settings-form" x-data="{ dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf @method('PUT')
                @foreach($appearanceDefaults as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="download-settings-group"><div class="download-settings-group-heading"><h3>Playback behavior</h3><p>Preview is available only for stored, authorized media files.</p></div>
                    <label class="download-setting-row"><span><strong>Enable preview entry point</strong><small>Show the preview action when the selected policy allows it.</small></span><span class="download-setting-control"><input type="hidden" name="download_preview_enabled" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_preview_enabled" value="1" @checked(($settings['download_preview_enabled'] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                    @foreach($features->whereIn('key', ['preview.video', 'preview.audio', 'playback.fullscreen']) as $feature)<div class="download-setting-row is-readonly"><span><strong>{{ $feature->name }}</strong><small>{{ $feature->description }}</small></span><span class="permission-result {{ $feature->is_enabled ? 'is-yes' : 'is-no' }}"><i data-lucide="{{ $feature->is_enabled ? 'check' : 'minus' }}"></i>{{ str_replace('_', ' ', $feature->access_mode) }}</span></div>@endforeach
                </div>
                <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save preview settings'"></span></button></div>
            </form>
        </section>
        @endif

        @if($tab === 'appearance')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Public result card</p><h2>Card Appearance</h2><p>Edit customer-facing text and visibility while preserving the existing download card layout.</p></div></div>
            @include('admin.download-experience._appearance-form')
        </section>
        @endif

        @if($tab === 'reuse')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Cache behavior</p><h2>Download Reuse</h2><p>Reuse is revalidated against file availability, subscription entitlement and content restrictions before delivery.</p></div></div>
            <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-settings-form" x-data="{ dirty: false, saving: false }" @input="dirty = true" @change="dirty = true" @submit="saving = true">
                @csrf @method('PUT')
                @foreach($appearanceDefaults as $key => $value)<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endforeach
                <div class="download-settings-group"><div class="download-settings-group-heading"><h3>Reuse behavior</h3><p>These controls affect the existing reuse and duplicate-request path.</p></div>
                    @foreach([['download_reuse_enabled', 'Reuse available processed files', 'Return a valid matching file without starting another conversion.'], ['download_metadata_cache_enabled', 'Enable metadata caching', 'Share valid metadata across equivalent supported URLs.'], ['download_duplicate_processing_enabled', 'Prevent duplicate processing', 'Attach simultaneous matching requests to the active job.'], ['download_shared_reuse_enabled', 'Allow authorized shared reuse', 'Reuse public processed files while keeping separate customer history records.'], ['download_reuse_url_variations', 'Reuse supported URL variations', 'Use one canonical source identity for equivalent platform URLs.'], ['download_cache_validate_files', 'Validate cached files', 'Check storage existence and recorded size before delivery.'], ['download_auto_cleanup_enabled', 'Automatic expired-file cleanup', 'Allow the existing cleanup command to remove expired files safely.']] as [$key, $label, $description])
                        <label class="download-setting-row"><span><strong>{{ $label }}</strong><small>{{ $description }}</small></span><span class="download-setting-control"><input type="hidden" name="{{ $key }}" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="{{ $key }}" value="1" @checked(($settings[$key] ?? '1') === '1')><span></span><b>Enabled</b></label></span></label>
                    @endforeach
                    <label class="download-setting-row"><span><strong>Metadata cache lifetime</strong><small>Minutes before metadata is refreshed from the authorized provider.</small></span><span class="download-setting-control"><input class="admin-compact-input" type="number" name="download_metadata_cache_lifetime" min="1" max="10080" value="{{ $settings['download_metadata_cache_lifetime'] ?? 5 }}"><b>minutes</b></span></label>
                    <label class="download-setting-row"><span><strong>Processed file retention</strong><small>Fallback retention when a plan-specific retention value is not set.</small></span><span class="download-setting-control"><input class="admin-compact-input" type="number" name="download_processed_file_retention" min="0" value="{{ $settings['download_processed_file_retention'] ?? 60 }}"><b>minutes</b></span></label>
                    <label class="download-setting-row"><span><strong>Maximum cache storage</strong><small>Operational limit for future cache cleanup policies; zero means unlimited.</small></span><span class="download-setting-control"><input class="admin-compact-input" type="number" name="download_max_cache_storage" min="0" value="{{ $settings['download_max_cache_storage'] ?? 0 }}"><b>MB</b></span></label>
                </div>
                <div class="download-settings-group"><div class="download-settings-group-heading"><h3>Live metrics</h3><p>Recorded from metadata and processing events; no placeholder values.</p></div><div class="download-metrics-grid">@foreach([['cache_hits', 'Metadata hits'], ['cache_misses', 'Metadata misses'], ['reused_downloads', 'Reused downloads'], ['new_downloads', 'New processing'], ['jobs_avoided', 'Jobs avoided'], ['cache_hit_percentage', 'Cache hit rate', '%'], ['storage_bytes', 'Completed storage', 'bytes'], ['average_processing_ms', 'Average processing', 'ms'], ['average_cached_response_ms', 'Average cached response', 'ms']] as $metric)<div class="download-metric"><strong>{{ $metric[0] === 'storage_bytes' ? number_format($reuseMetrics[$metric[0]] / 1048576, 2).' MB' : $reuseMetrics[$metric[0]].($metric[2] ?? '') }}</strong><small>{{ $metric[1] }}</small></div>@endforeach</div></div>
                <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save reuse settings'"></span></button></div>
            </form>
        </section>
        @endif

        @if($tab === 'limits')
        <section class="admin-card download-experience-card">
            <div class="download-experience-card-heading"><div><p class="download-section-kicker">Processing guardrails</p><h2>Limits &amp; Processing</h2><p>Edit package-specific quotas without duplicating the entitlement policy editor.</p></div><a href="{{ route('admin.subscriptions.index') }}" class="admin-secondary-button">Manage packages <i data-lucide="arrow-up-right"></i></a></div>
            <div class="download-matrix-wrap"><table class="download-permission-matrix download-limits-matrix"><thead><tr><th>Limit</th>@foreach($plans as $plan)<th><span>{{ $plan->name }}</span><small>{{ $plan->currency ?: 'USD' }} · {{ number_format((float) $plan->monthly_price, 2) }}/mo</small></th>@endforeach</tr></thead><tbody>
                <tr><th>Daily downloads</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="download_limit" min="0" value="{{ $plan->download_limit }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>Max duration (seconds)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="max_video_duration" min="0" value="{{ $plan->max_video_duration }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>Max file size (bytes)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="max_file_size" min="0" value="{{ $plan->max_file_size }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>Concurrent downloads</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="concurrent_downloads" min="0" value="{{ $plan->concurrent_downloads }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>Batch download limit</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="batch_download_limit" min="0" value="{{ $plan->batch_download_limit }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>Preview seconds</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="preview_duration" min="0" value="{{ $plan->preview_duration }}" placeholder="Unlimited"></td>@endforeach</tr>
                <tr><th>File retention (minutes)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="file_retention_minutes" min="0" value="{{ $plan->file_retention_minutes }}" placeholder="Engine default"></td>@endforeach</tr>
                <tr><th>Processing priority</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="processing_priority" min="0" max="100" value="{{ $plan->processing_priority }}" placeholder="Standard"></td>@endforeach</tr>
                <tr><th>Upscaling with FFmpeg</th>@foreach($plans as $plan)<td><label class="admin-toggle compact-toggle matrix-toggle"><input form="plan-form-{{ $plan->id }}" type="checkbox" name="allow_upscaling" value="1" @checked($plan->allow_upscaling)><span></span><b>{{ $plan->allow_upscaling ? 'Yes' : 'No' }}</b></label></td>@endforeach</tr>
                <tr><th>Processing timeout (seconds)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="processing_timeout_seconds" min="1" value="{{ $plan->processing_timeout_seconds }}" placeholder="Engine default"></td>@endforeach</tr>
                <tr><th>Memory limit (MB)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="processing_memory_limit_mb" min="128" value="{{ $plan->processing_memory_limit_mb }}" placeholder="Engine default"></td>@endforeach</tr>
                <tr><th>CPU limit (%)</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="processing_cpu_limit_percent" min="1" max="100" value="{{ $plan->processing_cpu_limit_percent }}" placeholder="Engine default"></td>@endforeach</tr>
                <tr><th>Queue concurrency</th>@foreach($plans as $plan)<td><input form="plan-form-{{ $plan->id }}" type="number" name="queue_concurrency" min="1" value="{{ $plan->queue_concurrency }}" placeholder="Engine default"></td>@endforeach</tr>
            </tbody></table></div>
            <p class="download-matrix-note"><i data-lucide="info"></i> Zero is a configured limit. Blank values remain unlimited or use the existing engine default.</p>
        </section>
        @endif
        @endfragment
        </div>
    </main>
</div>
@endsection
