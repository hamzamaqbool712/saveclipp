@php
    $appearanceHeading = $settings['download_card_heading'] ?? 'Video found';
    $appearanceDescription = $settings['download_card_description'] ?? 'Select your preferred format and quality.';
    $appearanceButton = $settings['download_card_button_label'] ?? 'Download video';
    $appearancePreview = $settings['download_card_preview_label'] ?? 'Quick preview';
    $appearanceRadius = $settings['download_card_border_radius'] ?? 18;
    $appearanceColor = $settings['download_card_primary_color'] ?? '#7c3aed';
@endphp

<div class="download-appearance-layout" x-data="{ dirty: false, saving: false, heading: @js($appearanceHeading), description: @js($appearanceDescription), buttonLabel: @js($appearanceButton), previewLabel: @js($appearancePreview), radius: @js((int) $appearanceRadius), color: @js($appearanceColor) }">
    <form method="POST" action="{{ route('admin.download-experience.settings.update') }}" class="download-appearance-form" @input="dirty = true" @change="dirty = true" @submit="saving = true">
        @csrf @method('PUT')
        <div class="download-settings-group">
            <div class="download-settings-group-heading"><h3>Text and labels</h3><p>These labels are used by the existing public download result card.</p></div>
            <label class="admin-field"><span>Result heading</span><input name="download_card_heading" x-model="heading" required></label>
            <label class="admin-field"><span>Result description</span><input name="download_card_description" x-model="description" required></label>
            <label class="admin-field"><span>Download button label</span><input name="download_card_button_label" x-model="buttonLabel" required></label>
            <label class="admin-field"><span>Preview button label</span><input name="download_card_preview_label" x-model="previewLabel" required></label>
        </div>
        <div class="download-settings-group">
            <div class="download-settings-group-heading"><h3>Visual appearance</h3><p>Keep the existing card structure and tune only its stored appearance values.</p></div>
            <label class="admin-field"><span>Border radius (px)</span><input type="number" name="download_card_border_radius" min="0" max="40" x-model="radius" required></label>
            <label class="admin-field color-picker-field"><span>Primary color</span><span class="color-picker-control"><input type="color" x-model="color" aria-label="Choose primary color"><input type="text" name="download_card_primary_color" x-model="color" maxlength="7" required></span></label>
        </div>
        <div class="download-settings-group">
            <div class="download-settings-group-heading"><h3>Visible elements</h3><p>Toggle optional actions without changing the public card layout.</p></div>
            <label class="download-setting-row compact"><span><strong>Share action</strong><small>Show sharing for eligible results.</small></span><span class="download-setting-control"><input type="hidden" name="download_card_show_share" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_card_show_share" value="1" @checked(($settings['download_card_show_share'] ?? '1') === '1')><span></span><b>Show</b></label></span></label>
            <label class="download-setting-row compact"><span><strong>Estimated file size</strong><small>Show the returned size when available.</small></span><span class="download-setting-control"><input type="hidden" name="download_card_show_file_size" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_card_show_file_size" value="1" @checked(($settings['download_card_show_file_size'] ?? '1') === '1')><span></span><b>Show</b></label></span></label>
            <label class="download-setting-row compact"><span><strong>Creator information</strong><small>Show channel or creator metadata when returned.</small></span><span class="download-setting-control"><input type="hidden" name="download_card_show_creator" value="0"><label class="admin-toggle compact-toggle"><input type="checkbox" name="download_card_show_creator" value="1" @checked(($settings['download_card_show_creator'] ?? '1') === '1')><span></span><b>Show</b></label></span></label>
        </div>
        <div class="download-form-actions"><span x-show="dirty" x-cloak class="download-unsaved-note">Unsaved changes</span><button type="submit" class="admin-primary-button" :disabled="!dirty || saving"><i data-lucide="save"></i><span x-text="saving ? 'Saving…' : 'Save card settings'"></span></button></div>
    </form>

    <aside class="download-appearance-preview" :style="`--preview-radius: ${Number(radius) || 0}px; --preview-color: ${color}`">
        <div class="download-preview-label"><i data-lucide="eye"></i> Live preview</div>
        <article class="download-card-preview">
            <div class="download-card-preview-icon"><i data-lucide="check-circle-2"></i></div>
            <h3 x-text="heading"></h3>
            <p x-text="description"></p>
            <div class="download-card-preview-media"><span><i data-lucide="image"></i></span><div><strong>Example video title</strong><small>YouTube · 4:28</small></div></div>
            <div class="download-card-preview-actions"><button type="button" class="preview-primary" x-text="buttonLabel"></button><button type="button" class="preview-secondary" x-text="previewLabel"></button></div>
        </article>
        <small>Unsaved changes appear here immediately. Saving uses the existing database settings endpoint.</small>
    </aside>
</div>
