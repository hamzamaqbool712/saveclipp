@php
    $audioTools = collect($advancedTools ?? [])->filter(function ($tool): bool {
        $formats = collect($tool->allowed_formats ?? [])->map(fn (mixed $format): string => strtolower((string) $format));

        return strtolower((string) ($tool->category ?? '')) === 'audio' || $formats->contains('mp3');
    })->values();
@endphp

<section x-show="mode === 'audio' && format === 'mp3'" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="audio-result-card" aria-label="Audio result">
    <div class="audio-result-heading">
        <div class="audio-result-heading-copy">
            <span class="audio-result-success"><i data-lucide="check"></i></span>
            <div><h3>Audio found</h3><p>Audio has been detected. Choose an output bitrate and download it as MP3.</p></div>
        </div>
        <span class="audio-result-ready"><i data-lucide="zap"></i> Ready to convert</span>
    </div>

    <div class="audio-result-overview">
        <div class="audio-result-media">
            <div class="audio-result-thumbnail">
                <template x-if="analysis?.thumbnail"><img :src="analysis.thumbnail" :alt="analysis?.title || 'Audio thumbnail'" loading="lazy"></template>
                <div x-show="!analysis?.thumbnail" class="audio-result-thumbnail-empty"><i data-lucide="music-2"></i></div>
            </div>
            <button type="button" class="audio-result-preview-button" @click="openPreview()" :disabled="!canPreview" :aria-label="canPreview ? 'Play audio preview' : 'Audio preview unavailable'"><i data-lucide="play"></i><span x-text="canPreview ? 'Preview audio' : 'Preview after download'">Preview after download</span></button>
        </div>

        <div class="audio-result-content">
            <h4 x-text="analysis?.title || 'Untitled audio'">Untitled audio</h4>
            <div class="audio-result-platform"><strong x-text="analysis?.platform || 'Source platform'">Source platform</strong><span>•</span><span x-text="analysis?.duration_label || 'Duration unavailable'">Duration unavailable</span></div>
            <div class="audio-result-meta">
                <div><span><i data-lucide="clock-3"></i>Duration</span><strong x-text="analysis?.duration_label || 'Not available'">Not available</strong></div>
                <div><span><i data-lucide="file-audio-2"></i>Source audio</span><strong x-text="audioSourceFormatLabel">Not available</strong></div>
                <div><span><i data-lucide="music-2"></i>Output format</span><strong>MP3</strong></div>
                <div><span><i data-lucide="audio-lines"></i>Channels</span><strong x-text="audioChannelsLabel">Source default</strong></div>
            </div>

            <div class="audio-result-player">
                <button type="button" @click="openPreview()" :disabled="!canPreview" class="audio-result-play" aria-label="Play audio preview"><i data-lucide="play"></i></button>
                <audio x-show="canPreview" :src="previewUrl" controls controlslist="nodownload noremoteplayback" preload="metadata" aria-label="Audio preview"></audio>
                <span x-show="!canPreview" class="audio-result-player-empty">A playable preview is available after the authorized MP3 is prepared.</span>
            </div>

            <div class="audio-result-controls">
                <label><span>Audio format</span><select disabled aria-label="Audio format"><option>MP3</option></select></label>
                <div class="audio-result-bitrates"><span>Output bitrate</span><div><template x-for="option in audioOptions" :key="option.value"><button type="button" :class="quality === option.value ? 'is-selected' : ''" :disabled="option.access?.allowed === false" @click="selectQualityForFormat('mp3', option.value)"><span x-text="option.label">Audio</span><small x-show="option.estimated_filesize" x-text="formatBytes(option.estimated_filesize)"></small><i x-show="option.access?.allowed === false" data-lucide="lock-keyhole"></i></button></template></div></div>
            </div>

            <div class="audio-result-settings">
                <button type="button" class="audio-result-settings-trigger" @click="audioSettingsOpen = !audioSettingsOpen" :aria-expanded="audioSettingsOpen"><span><i data-lucide="settings-2"></i><strong>Advanced audio settings</strong></span><i data-lucide="chevron-down" :class="audioSettingsOpen ? 'rotate-180' : ''"></i></button>
                <div x-show="audioSettingsOpen" x-cloak x-transition class="audio-result-settings-panel">
                    <label><span>Sample rate</span><select x-model="audioSampleRate" @change="invalidateDownloadForSelection()"><option value="source">Source default</option><template x-for="rate in audioSampleRates" :key="rate"><option :value="rate" x-text="`${rate / 1000} kHz`"></option></template></select></label>
                    <label><span>Channels</span><select x-model="audioChannels" @change="invalidateDownloadForSelection()"><option value="source">Source default</option><option value="1">Mono</option><option value="2">Stereo</option></select></label>
                    <label class="audio-result-checkbox"><input type="checkbox" x-model="audioNormalize" @change="invalidateDownloadForSelection()"><span>Normalize loudness with FFmpeg</span></label>
                </div>
            </div>

            @if($audioTools->isNotEmpty())
                <div class="audio-result-tools"><strong><i data-lucide="layers-3"></i>Compatible tools</strong><div>@foreach($audioTools as $audioTool)<a href="{{ route('advanced-media.tools.show', $audioTool) }}" @click.prevent="window.location.href = '{{ route('advanced-media.tools.show', $audioTool) }}?source_url=' + encodeURIComponent(selectedPlaylistItem?.url || analysis?.webpage_url || url)"><i data-lucide="{{ $audioTool->icon }}"></i><span>{{ $audioTool->name }}</span></a>@endforeach</div></div>
            @endif

            <div class="audio-result-footer">
                <div class="audio-result-stats">
                    <span><i data-lucide="file-audio-2"></i><em>Estimated file size</em><strong x-text="estimatedFileSize">Unavailable</strong></span>
                    <span><i data-lucide="clock-3"></i><em>Estimated ready time</em><strong x-text="audioEstimatedProcessingTime">Unavailable</strong></span>
                    <span><i data-lucide="gauge"></i><em>Expected transfer speed</em><strong x-text="audioDownloadSpeedLabel">Unavailable</strong></span>
                </div>
                <div class="audio-result-actions">
                    <button type="button" class="audio-result-download primary-button" @click="downloadNow()" :disabled="!selectedQuality || optionAccess(selectedQuality).allowed === false || ['preparing', 'processing'].includes(downloadState)"><i :data-lucide="downloadState === 'processing' ? 'loader-circle' : 'download'" :class="downloadState === 'processing' ? 'animate-spin' : ''"></i><span x-text="downloadState === 'processing' ? downloadButtonLabel : audioOutputLabel">Download MP3</span></button>
                    <button type="button" class="audio-result-share" x-show="cardSettingEnabled('download_card_show_share')" @click="share()"><i data-lucide="share-2"></i><span x-text="shareState || 'Share'">Share</span></button>
                </div>
            </div>
        </div>
    </div>
</section>
