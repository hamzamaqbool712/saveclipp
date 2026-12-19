<section x-show="mode === 'subtitle'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="subtitle-result-card" aria-label="Subtitle result">
    <div class="subtitle-result-heading">
        <div class="subtitle-result-heading-copy">
            <span class="subtitle-result-success"><i data-lucide="check"></i></span>
            <div><h3>Subtitles found</h3><p>Choose a language and export available captions.</p></div>
        </div>
        <span class="subtitle-result-ready"><i data-lucide="captions"></i> Ready to export</span>
    </div>

    <div class="subtitle-result-overview">
        <div class="subtitle-result-thumbnail">
            <template x-if="analysis?.thumbnail"><img :src="analysis.thumbnail" :alt="analysis?.title || 'Video thumbnail'" loading="lazy"></template>
            <div x-show="!analysis?.thumbnail" class="subtitle-result-thumbnail-empty"><i data-lucide="captions"></i></div>
        </div>
        <div class="subtitle-result-copy">
            <h4 x-text="analysis?.title || 'Untitled media'">Untitled media</h4>
            <div class="reference-platform-line"><strong x-text="analysis?.platform || 'Source platform'">Source platform</strong><span>•</span><span x-text="analysis?.duration_label || 'Duration unavailable'">Duration unavailable</span><span>•</span><span x-text="`${subtitleOptions.length} caption tracks`">0 caption tracks</span></div>
        </div>
    </div>

    <div class="subtitle-result-grid">
        <div class="subtitle-result-left">
            <section class="subtitle-tracks-panel">
                <div class="subtitle-result-section-heading"><i data-lucide="captions"></i><h5>Available subtitles</h5></div>
                <label class="subtitle-search"><i data-lucide="search"></i><input type="search" x-model="subtitleSearch" placeholder="Search languages" aria-label="Search subtitle languages"></label>
                <div class="subtitle-source-filters" role="tablist" aria-label="Subtitle source filters">
                    <template x-for="filter in [{value: 'all', label: 'All'}, {value: 'manual', label: 'Manual'}, {value: 'automatic', label: 'Automatic'}, {value: 'translated', label: 'Translated'}]" :key="filter.value">
                        <button type="button" :class="subtitleSourceFilter === filter.value ? 'is-selected' : ''" @click="selectSubtitleSourceFilter(filter.value)" x-text="filter.label"></button>
                    </template>
                </div>
                <div class="subtitle-language-list">
                    <template x-for="group in visibleSubtitleLanguages" :key="group.language">
                        <label class="subtitle-language-row" :class="subtitleSelectedOptionIds.includes(group.option?.value) ? 'is-selected' : ''">
                            <input type="checkbox" :checked="subtitleSelectedOptionIds.includes(group.option?.value)" :disabled="!group.option || group.option.access?.allowed === false" @change="toggleSubtitleLanguage(group.language)">
                            <span class="subtitle-language-name" x-text="group.language_name">English</span>
                            <span class="subtitle-source-badge" :class="group.option?.source_type === 'manual' ? 'is-manual' : ''" x-text="group.option?.source_label || 'Available'">Auto-generated</span>
                            <i x-show="group.option?.access?.allowed === false" data-lucide="lock-keyhole"></i>
                        </label>
                    </template>
                    <p x-show="filteredSubtitleLanguages.length === 0" x-cloak class="subtitle-empty">No available caption tracks match your search or filter.</p>
                </div>
                <button x-show="subtitleHasMoreLanguages" x-cloak type="button" class="subtitle-show-more" @click="subtitleShowAll = !subtitleShowAll" x-text="subtitleShowAll ? 'Show fewer' : 'Show more'"></button>
            </section>

            <section class="subtitle-export-panel">
                <div class="subtitle-result-section-heading"><i data-lucide="file-text"></i><h5>Export format</h5></div>
                <div class="subtitle-format-options">
                    <template x-for="extension in subtitleFormats" :key="extension">
                        <button type="button" :class="format === extension ? 'is-selected' : ''" @click="selectSubtitleFormat(extension)"><i data-lucide="file-text"></i><span x-text="extension.toUpperCase()">SRT</span><i x-show="format === extension" data-lucide="check"></i></button>
                    </template>
                </div>
            </section>
        </div>

        <section class="subtitle-preview-panel">
            <div class="subtitle-preview-heading"><div class="subtitle-result-section-heading"><i data-lucide="list-video"></i><h5>Subtitle preview</h5></div><button type="button" class="subtitle-copy-button" @click="copySubtitleText()"><i data-lucide="clipboard"></i><span x-text="subtitleCopyState || 'Copy transcript'">Copy transcript</span></button></div>
            <div class="subtitle-preview-player">
                <button type="button" class="subtitle-preview-play" @click="previewOpen ? closePreview() : openPreview()" :disabled="!canPreview" aria-label="Play media preview"><i :data-lucide="previewOpen ? 'pause' : 'play'"></i></button>
                <input type="range" min="0" :max="subtitlePreview?.duration_seconds || analysis?.duration || 0" step="0.1" x-model.number="subtitlePlaybackTime" @input="$refs.subtitleMedia && ($refs.subtitleMedia.currentTime = subtitlePlaybackTime)" :disabled="!canPreview" aria-label="Subtitle preview position">
                <span x-text="subtitlePreview?.duration_seconds ? `${Math.floor(subtitlePlaybackTime / 60)}:${String(Math.floor(subtitlePlaybackTime % 60)).padStart(2, '0')} / ${Math.floor(subtitlePreview.duration_seconds / 60)}:${String(Math.floor(subtitlePreview.duration_seconds % 60)).padStart(2, '0')}` : 'Preview after media is ready'">Preview after media is ready</span>
                <video x-show="canPreview" x-ref="subtitleMedia" :src="previewUrl" preload="metadata" class="subtitle-preview-media" @timeupdate="subtitlePlaybackTime = $event.target.currentTime"></video>
            </div>
            <p x-show="subtitlePreviewLoading" x-cloak class="subtitle-preview-message">Loading the selected transcript…</p>
            <p x-show="subtitlePreviewError" x-cloak class="subtitle-preview-message is-error" x-text="subtitlePreviewError"></p>
            <p x-show="!subtitlePreviewLoading && !subtitlePreviewError && !subtitleTranscriptCues.length" x-cloak class="subtitle-preview-message">Select a language to load its available transcript.</p>
            <div x-show="subtitleTranscriptCues.length" x-cloak class="subtitle-cue-list">
                <template x-for="cue in subtitleTranscriptCues" :key="`${cue.start}-${cue.end}-${cue.text}`">
                    <button type="button" class="subtitle-cue" :class="subtitleCurrentCue === cue ? 'is-active' : ''" @click="seekSubtitle(cue)"><time x-text="cue.timestamp">00:00:00</time><span x-text="cue.text">Caption text</span></button>
                </template>
            </div>
        </section>
    </div>

    <div class="subtitle-advanced-settings">
        <button type="button" class="subtitle-advanced-trigger" @click="subtitleAdvancedOpen = !subtitleAdvancedOpen" :aria-expanded="subtitleAdvancedOpen"><span><i data-lucide="settings-2"></i><strong>Advanced settings</strong><small>Timestamps, encoding and line breaks</small></span><i data-lucide="chevron-down" :class="subtitleAdvancedOpen ? 'rotate-180' : ''"></i></button>
        <div x-show="subtitleAdvancedOpen" x-cloak x-transition class="subtitle-advanced-panel">
            <label><input type="checkbox" x-model="subtitleTimestamps" @change="invalidateDownloadForSelection()"><span>Keep timestamps where supported</span></label>
            <label><span>Line breaks</span><select x-model="subtitleLineBreaks" @change="invalidateDownloadForSelection()"><option value="preserve">Preserve source</option><option value="wrap">Preserve line breaks</option><option value="remove">Join lines</option></select></label>
        </div>
    </div>

    <div class="subtitle-result-footer">
        <div><span><i data-lucide="layers-3"></i><b x-text="`${subtitleSelectedCount} language${subtitleSelectedCount === 1 ? '' : 's'} selected`">1 language selected</b></span><span><i data-lucide="file-text"></i><b x-text="`Output ${format.toUpperCase()}`">Output SRT</b></span><span><i data-lucide="hard-drive-download"></i><b x-text="subtitleEstimatedFileSize">Unavailable</b></span></div>
        <button type="button" class="subtitle-download-button primary-button" @click="downloadSelectedSubtitles()" :disabled="subtitleSelectedCount === 0 || ['preparing', 'processing'].includes(downloadState)"><i data-lucide="download"></i><span x-text="downloadState === 'processing' ? downloadButtonLabel : 'Download subtitles'">Download subtitles</span></button>
        <button type="button" class="subtitle-copy-button" @click="copySubtitleText()"><i data-lucide="copy"></i><span>Copy text</span></button>
    </div>
</section>
