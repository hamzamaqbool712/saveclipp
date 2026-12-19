<div x-show="isReady" x-cloak x-transition class="reference-results-card mt-6" :style="'--download-card-primary: ' + (cardSettings.download_card_primary_color || '#7c3aed')" aria-live="polite">
    @include('marketing.partials.audio-result-card')
    @include('marketing.partials.playlist-result-card')
    @include('marketing.partials.subtitle-result-card')
    <div x-show="mode === 'video'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0">
    <div class="reference-card-heading">
        <div class="reference-card-heading-copy">
            <span class="reference-success-icon"><i data-lucide="check"></i></span>
            <div>
                <h3 x-text="cardSettings.download_card_heading || 'Video Found'">Video Found</h3>
                <p x-text="cardSettings.download_card_description || 'Select your preferred format, quality and conversion options, then download.'">Select your preferred format, quality and conversion options, then download.</p>
            </div>
        </div>
        <span x-show="highQualityAvailable" x-cloak class="reference-quality-badge"><i data-lucide="zap"></i> High Quality Available</span>
    </div>

    <div class="reference-video-overview">
        <div class="reference-thumbnail">
            <template x-if="analysis?.thumbnail">
                <img :src="analysis.thumbnail" :alt="analysis.title || 'Video thumbnail'" loading="lazy">
            </template>
            <div x-show="!analysis?.thumbnail" class="reference-thumbnail-empty">Thumbnail unavailable</div>
            <span x-show="analysis?.duration_label" x-text="analysis?.duration_label" class="reference-thumbnail-duration"></span>
            <span x-show="highestSourceQuality?.badge" x-text="highestSourceQuality?.badge" class="reference-thumbnail-quality"></span>
            <button x-show="canPreview && format !== 'mp3'" x-cloak type="button" class="reference-thumbnail-play" @click="openPreview()" aria-label="Preview video"><i data-lucide="play"></i></button>
        </div>

        <div class="reference-video-copy">
            <h4 x-text="analysis?.title || 'Untitled video'"></h4>
            <div class="reference-platform-line">
                <template x-if="analysis?.platform_icon_url"><img :src="analysis.platform_icon_url" :alt="`${analysis.platform || 'Platform'} icon`"></template>
                <template x-if="!analysis?.platform_icon_url && detectedPlatform?.logo_path"><img :src="detectedPlatform.logo_path" :alt="`${detectedPlatform.name} icon`" class="input-platform-icon object-contain" decoding="async"></template>
                <template x-if="!analysis?.platform_icon_url && detectedPlatform && !detectedPlatform?.logo_path"><span class="input-platform-icon" :class="detectedPlatform?.class" x-text="detectedPlatform?.symbol"></span></template>
                <i x-show="!analysis?.platform_icon_url && !detectedPlatform" data-lucide="globe-2"></i>
                <strong x-text="analysis?.platform || 'Source platform'"></strong>
                <span>•</span>
                <span x-text="analysis?.duration_label || 'Duration unavailable'"></span>
            </div>
            <button x-show="subtitleAvailable" x-cloak type="button" class="reference-subtitle-available" @click="selectFormat(subtitleModeFormat)" aria-label="Subtitles available">
                <i data-lucide="closed-caption"></i><span>Subtitles available</span><i data-lucide="arrow-right"></i>
            </button>
            <div class="reference-meta-grid">
                <div><span><i data-lucide="clock-3"></i>Duration</span><strong x-text="analysis?.duration_label || 'Not available'"></strong></div>
                <div><span><i data-lucide="file-video-2"></i>Source Format</span><strong x-text="highestSourceQuality?.source_format || highestSourceQuality?.container?.toUpperCase() || analysis?.source_format || (format === 'mp3' ? 'MP3' : 'Not available')"></strong></div>
                <div><span><i data-lucide="monitor"></i>Source Resolution</span><strong x-text="highestSourceQuality ? `${highestSourceQuality.height || highestSourceQuality.source_height}p${highestSourceQuality.badge ? ' (' + highestSourceQuality.badge + ')' : ''}` : 'Not available'"></strong></div>
                <div><span><i data-lucide="gauge"></i>Frame Rate</span><strong x-text="highestSourceQuality?.fps || analysis?.fps ? `${highestSourceQuality?.fps || analysis?.fps} fps` : (selectedQuality?.fps ? `${selectedQuality.fps} fps` : 'Not available')"></strong></div>
                <div><span><i data-lucide="volume-2"></i>Audio</span><strong x-text="audioAvailabilityLabel" class="reference-meta-value"></strong></div>
            </div>
        </div>
    </div>

    <div class="reference-section-divider"></div>

    @if(isset($advancedTools) && $advancedTools->isNotEmpty())
        <div class="reference-advanced-tools" aria-label="Advanced media tools">
            <div><i data-lucide="wand-sparkles"></i><span><strong>Advanced Media Tools</strong><small>Continue editing this authorized media file locally.</small></span></div>
            <div class="reference-advanced-tool-links" x-data="{ moreToolsOpen: false }">@foreach($advancedTools->take(5) as $advancedTool)<a href="{{ route('advanced-media.tools.show', $advancedTool) }}" @click.prevent="window.location.href = '{{ route('advanced-media.tools.show', $advancedTool) }}?source_url=' + encodeURIComponent(selectedPlaylistItem?.url || analysis?.webpage_url || url)"><i data-lucide="{{ $advancedTool->icon }}"></i><span>{{ $advancedTool->name }}</span></a>@endforeach @if($advancedTools->count() > 5)<button type="button" class="reference-advanced-more" @click="moreToolsOpen = !moreToolsOpen" :aria-expanded="moreToolsOpen"><i data-lucide="ellipsis"></i><span>More Tools</span><i data-lucide="chevron-down" :class="moreToolsOpen ? 'rotate-180' : ''"></i></button><div x-show="moreToolsOpen" x-cloak x-transition.opacity class="reference-advanced-more-menu">@foreach($advancedTools->skip(5) as $advancedTool)<a href="{{ route('advanced-media.tools.show', $advancedTool) }}" @click.prevent="window.location.href = '{{ route('advanced-media.tools.show', $advancedTool) }}?source_url=' + encodeURIComponent(selectedPlaylistItem?.url || analysis?.webpage_url || url)"><i data-lucide="{{ $advancedTool->icon }}"></i><span>{{ $advancedTool->name }}</span></a>@endforeach</div>@endif</div>
        </div>
    @endif

    <div class="reference-quality-layout">
        <section class="reference-quality-section">
            <div class="reference-section-heading"><i data-lucide="layers-3"></i><div><h5>Video Quality</h5><p>Select your preferred video resolution.</p></div></div>
            <div class="reference-quality-grid">
                <template x-for="option in videoOptions" :key="option.value">
                    <button type="button" class="reference-quality-card" :class="[isOptionSelected('mp4', option.value) ? 'is-selected' : '', option.access?.allowed === false ? 'is-locked' : '']" @click="selectQualityForFormat('mp4', option.value)">
                        <strong x-text="option.label"></strong>
                        <span x-show="option.badge" x-text="option.badge" class="quality-badge"></span>
                        <small x-text="option.access?.display_label || option.access?.label || 'Free'"></small>
                        <i x-show="option.access?.allowed === false" data-lucide="lock-keyhole" class="reference-quality-status"></i>
                        <i x-show="isOptionSelected('mp4', option.value) && option.access?.allowed !== false" data-lucide="check" class="reference-quality-status"></i>
                    </button>
                </template>
                <div x-show="!videoOptions.length" x-cloak class="reference-quality-empty">Video quality is not available for this source.</div>
            </div>
        </section>

        <section class="reference-quality-section reference-audio-section">
            <div class="reference-section-heading"><i data-lucide="music-2"></i><div><h5>Audio (MP3)</h5><p>Extract audio from this video.</p></div></div>
            <div class="reference-quality-grid reference-audio-grid">
                <template x-for="option in audioOptions" :key="option.value">
                    <button type="button" class="reference-quality-card reference-quick-audio-card" :class="[isOptionSelected('mp3', option.value) ? 'is-selected' : '', option.access?.allowed === false ? 'is-locked' : '']" @click="selectQualityForFormat('mp3', option.value)">
                        <strong x-text="option.label"></strong>
                        <span x-show="option.size || option.estimated_filesize" class="quality-size" x-text="option.size || formatBytes(option.estimated_filesize)"></span>
                        <small class="reference-quick-audio-access" x-text="option.access?.display_label || option.access?.label || 'Free'"></small>
                        <i x-show="option.access?.allowed === false" data-lucide="lock-keyhole" class="reference-quality-status"></i>
                        <i x-show="isOptionSelected('mp3', option.value) && option.access?.allowed !== false" data-lucide="check" class="reference-quality-status"></i>
                    </button>
                </template>
                <div x-show="!audioOptions.length" x-cloak class="reference-quality-empty">Audio extraction is not available for this source.</div>
            </div>
            <button type="button" x-show="audioOptions.length" x-cloak class="reference-audio-download-button" @click="selectFormat('mp3'); downloadNow()"><i data-lucide="download"></i><span>Download MP3</span></button>
        </section>
    </div>

    <div class="reference-quality-legend" aria-label="Quality availability legend">
        <span><i data-lucide="circle-check"></i>Available</span>
        <span><i data-lucide="crown"></i>Premium</span>
        <span><i data-lucide="crown"></i>Higher plan</span>
        <span><i data-lucide="lock-keyhole"></i>Not available</span>
    </div>

    <section x-show="hasConversionOptions" x-cloak class="reference-conversion-section">
            <div class="reference-section-heading"><i data-lucide="settings-2"></i><div><h5>Conversion Options</h5><p>Available source and processing options.</p></div></div>
            <div class="reference-conversion-grid">
                <label class="reference-custom-select"><span>Video Codec</span><span class="reference-select-shell"><select x-model="conversionVideoCodec" aria-label="Video codec"><template x-for="codec in conversionVideoCodecs" :key="codec"><option x-text="codec"></option></template></select><i data-lucide="chevron-down"></i></span></label>
                <label class="reference-custom-select"><span>Audio Quality</span><span class="reference-select-shell"><select x-model="conversionAudioQuality" aria-label="Audio quality"><template x-for="audioQuality in conversionAudioQualities" :key="audioQuality"><option x-text="audioQuality"></option></template></select><i data-lucide="chevron-down"></i></span></label>
            </div>
    </section>

    <div class="reference-download-info">
        <div><i data-lucide="files"></i><span>Estimated File Size<strong x-text="estimatedFileSize"></strong></span></div>
        <div><i data-lucide="gauge"></i><span><span x-text="processingTimeLabel">Estimated Processing Time</span><strong x-text="estimatedProcessingTime"></strong></span></div>
        <div><i data-lucide="download"></i><span>Download Speed<strong x-text="downloadSpeedLabel"></strong></span></div>
        <button x-show="selectedQuality && optionAccess(selectedQuality).allowed === false" x-cloak type="button" @click="openUpgrade(optionAccess(selectedQuality))" class="reference-upgrade-button"><span x-text="selectedPlanLabel">Upgrade</span><i data-lucide="arrow-right"></i></button>
    </div>

    <div class="reference-action-row">
        <button type="button" class="reference-download-button primary-button" @click="downloadNow()" :disabled="!selectedQuality || ['preparing', 'processing'].includes(downloadState)"><i :data-lucide="['preparing', 'processing'].includes(downloadState) ? 'loader-circle' : (downloadState === 'complete' ? 'file-down' : 'download')" :class="['preparing', 'processing'].includes(downloadState) ? 'animate-spin' : ''"></i><span x-text="['preparing', 'processing'].includes(downloadState) ? downloadButtonLabel : (downloadState === 'complete' ? (downloadStarted ? 'Save File Again' : 'Save File') : actionLabel)">Download Now</span></button>
        <button type="button" x-show="canPreview" x-cloak class="reference-secondary-button" @click="openPreview()"><i data-lucide="play"></i><span x-text="cardSettings.download_card_preview_label || 'Preview'">Preview</span></button>
        <button type="button" x-show="cardSettingEnabled('download_card_show_share')" class="reference-secondary-button" @click="share()"><i data-lucide="share-2"></i><span x-text="shareState || 'Share'">Share</span></button>
    </div>

    </div>

    <div x-show="downloadState === 'preparing' || downloadState === 'processing'" x-cloak class="reference-progress-panel" aria-live="polite">
        <div><span><i data-lucide="loader-circle" class="animate-spin"></i><strong x-text="processingStage">Downloading...</strong></span><button type="button" @click="cancelDownload()">Cancel</button></div>
        <div class="reference-progress-track"><span x-show="downloadProgress > 0" :style="`width: ${downloadProgress}%`"></span><span x-show="downloadProgress <= 0" class="indeterminate-bar"></span></div>
        <div class="reference-progress-details"><span x-text="downloadProgress > 0 ? `${Math.round(downloadProgress)}%` : 'Waiting for measurable progress'">Waiting for measurable progress</span><span x-text="downloadStats.downloadedBytes && downloadStats.totalBytes ? `${formatBytes(downloadStats.downloadedBytes)} / ${formatBytes(downloadStats.totalBytes)}` : 'Size unavailable'">Size unavailable</span><span x-text="downloadStats.speedBytes ? `${formatBytes(downloadStats.speedBytes)}/s` : 'Speed unavailable'">Speed unavailable</span><span x-text="downloadStats.etaSeconds ? `${formatDuration(downloadStats.etaSeconds)} remaining` : 'ETA unavailable'">ETA unavailable</span><span x-text="downloadStats.elapsedSeconds ? `${formatDuration(downloadStats.elapsedSeconds)} elapsed` : 'Elapsed time unavailable'">Elapsed time unavailable</span></div>
    </div>

    <div x-show="hasDownloadError" x-cloak x-transition class="reference-download-error" role="alert" aria-live="assertive">
        <div><i data-lucide="circle-alert"></i><div><strong>Download could not be completed</strong><p x-text="clientError || 'The processing service could not complete this file.'">The processing service could not complete this file.</p></div></div>
        <button x-show="canRetryError || errorContext === 'download'" type="button" @click="retryDownload()"><i data-lucide="rotate-ccw"></i>Try Again</button>
    </div>

    <div x-show="downloadState === 'complete'" x-cloak x-transition.opacity class="reference-complete-card" role="status" aria-live="polite">
        <span class="reference-complete-icon"><i data-lucide="check"></i></span>
        <div class="reference-complete-copy"><strong>Download completed</strong><p x-text="downloadStarted ? 'Your download has started.' : 'Your file is ready. You can now save it to your device.'">Your file is ready. You can now save it to your device.</p><small x-text="`${downloadFileName} · ${completedFileSizeLabel} · ${resultFormatLabel}`">download.mp4 · Not available · MP4</small></div>
        <span class="reference-complete-status"><i data-lucide="check"></i> Completed</span>
    </div>
</div>
