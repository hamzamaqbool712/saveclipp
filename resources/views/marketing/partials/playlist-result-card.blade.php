<section x-show="isPlaylistMode" x-cloak x-transition:enter="transition ease-out duration-200" x-transition:enter-start="opacity-0 translate-y-1" x-transition:enter-end="opacity-100 translate-y-0" class="playlist-result-card" aria-label="Playlist download">
    <div class="playlist-result-heading">
        <div class="playlist-result-title">
            <span class="reference-success-icon"><i data-lucide="check"></i></span>
            <div><h3>Playlist found</h3><p>Choose the videos you want to save.</p></div>
        </div>
        <span class="playlist-result-status"><i data-lucide="list-video"></i><span x-text="`${playlistAvailableCount} available · ${playlistSelectedIndices.length} selected`">Playlist ready</span></span>
    </div>

    <div class="playlist-result-overview">
        <div class="playlist-result-thumbnail">
            <template x-if="analysis?.thumbnail"><img :src="analysis.thumbnail" :alt="analysis?.playlist_title || analysis?.title || 'Playlist thumbnail'" loading="lazy"></template>
            <div x-show="!analysis?.thumbnail" class="reference-thumbnail-empty">Thumbnail unavailable</div>
        </div>
        <div class="playlist-result-copy">
            <h4 x-text="analysis?.playlist_title || analysis?.title || 'Untitled playlist'">Playlist</h4>
            <div class="reference-platform-line"><i data-lucide="list-video"></i><strong x-text="analysis?.platform || 'Source platform'">Source platform</strong><span>•</span><span x-text="`${analysis?.playlist_count || analysis?.playlist_items?.length || 0} videos`">0 videos</span><span>•</span><span x-text="playlistSelectedDuration">Unavailable</span></div>
        </div>
    </div>

    <div class="playlist-result-toolbar">
        <button type="button" class="playlist-selection-button" @click="toggleAllPlaylistItems()"><i data-lucide="check-square"></i><span x-text="playlistAllSelected ? 'Clear all' : 'Select all available'">Select all available</span></button>
        <button x-show="playlistTemporaryFailureCount > 0" x-cloak type="button" class="playlist-selection-button" @click="retryTemporaryPlaylistItems()"><i data-lucide="rotate-cw"></i><span x-text="`Retry failed (${playlistTemporaryFailureCount})`">Retry failed</span></button>
        <label class="playlist-search"><i data-lucide="search"></i><input type="search" x-model="playlistSearch" placeholder="Search videos" aria-label="Search playlist videos"></label>
        <label class="playlist-toolbar-select"><span>Output format</span><select x-model="format" @change="mode = 'playlist'; applyPlaylistSettings()"><template x-for="option in resultFormats.filter((option) => ['mp4', 'webm'].includes(option.value))" :key="option.value"><option :value="option.value" x-text="option.label"></option></template></select></label>
        <label class="playlist-toolbar-select"><span>Quality</span><select x-model="videoQuality" @change="applyPlaylistSettings()"><template x-for="option in videoOptions" :key="option.value"><option :value="option.value" x-text="option.label"></option></template></select></label>
        <button type="button" class="playlist-settings-button" :class="playlistPerVideoSettings ? 'is-active' : ''" @click="playlistPerVideoSettings = !playlistPerVideoSettings"><i data-lucide="sliders-horizontal"></i><span>Per-video settings</span></button>
    </div>

    <div class="playlist-items-table">
        <div class="playlist-items-header"><span class="playlist-check-cell"><input type="checkbox" :checked="playlistAllSelected" @change="toggleAllPlaylistItems()" aria-label="Select all playlist videos"></span><span>#</span><span>Video title</span><span>Duration</span><span>Available resolution</span><span>Action</span></div>
        <template x-for="item in filteredPlaylistItems" :key="item.url || item.playlistIndex">
            <article class="playlist-item-row" :class="playlistSelectedIndices.includes(item.playlistIndex) ? 'is-selected' : ''">
                <span class="playlist-check-cell"><input type="checkbox" :checked="playlistSelectedIndices.includes(item.playlistIndex)" :disabled="item.availability_status === 'unavailable' || playlistOptionList(item).length === 0" @change="togglePlaylistItem(item.playlistIndex)" :aria-label="`Select ${item.title || 'video'}`"></span>
                <span class="playlist-item-number" x-text="item.playlistIndex + 1"></span>
                <div class="playlist-item-title"><template x-if="item.thumbnail"><img :src="item.thumbnail" :alt="item.title || 'Video thumbnail'" loading="lazy"></template><span class="playlist-item-copy"><strong x-text="item.title || 'Untitled video'"></strong><small x-show="item.platform" x-text="item.platform"></small><em class="playlist-item-status" :class="`is-${item.availability_status || 'unavailable'}`" x-text="playlistItemStatusLabel(item)"></em></span></div>
                <span class="playlist-item-duration"><i data-lucide="clock-3"></i><span x-text="item.duration ? formatPlaylistDuration(item.duration) : 'Unavailable'">Unavailable</span></span>
                <div class="playlist-item-quality"><span x-text="item.availability_status !== 'available' ? (item.error_message || 'Unavailable') : (playlistOptionList(item, item.playlistIndex).slice(0, 3).map((option) => option.label).join(' · ') || 'Unavailable')">Unavailable</span><div x-show="playlistPerVideoSettings && item.availability_status === 'available'" x-cloak class="playlist-item-settings"><select :value="playlistFormatForItem(item.playlistIndex)" @change="setPlaylistItemSetting(item.playlistIndex, 'format', $event.target.value)" aria-label="Output format"><option value="mp4">MP4</option><option value="webm">WebM</option><option value="mp3">MP3</option></select><select :value="playlistQualityForItem(item.playlistIndex)" @change="setPlaylistItemSetting(item.playlistIndex, 'quality', $event.target.value)" aria-label="Video quality"><template x-for="option in playlistOptionList(item, item.playlistIndex)" :key="option.value"><option :value="option.value" x-text="option.label"></option></template></select></div><template x-if="playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)"><div class="playlist-item-progress"><span><i x-show="['queued','processing'].includes(playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)?.status)" data-lucide="loader-circle"></i><small x-text="`${Math.round(playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)?.progress || 0)}%`">0%</small></span><b><i :style="`width:${playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)?.progress || 0}%`"></i></b></div></template></div>
                <div class="playlist-item-action"><template x-if="playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)?.status === 'completed'"><a :href="playlistFileUrl(playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex))" class="playlist-row-button" title="Download completed video"><i data-lucide="file-down"></i></a></template><template x-if="item.availability_status === 'available' && (!playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex) || ['ready', 'failed', 'cancelled'].includes(playlistBatchItems.find((candidate) => candidate.playlistIndex === item.playlistIndex)?.status))"><button type="button" class="playlist-row-button" @click="downloadPlaylistItem(item.playlistIndex)" title="Download this video"><i data-lucide="download"></i></button></template><span x-show="item.availability_status !== 'available'" x-cloak class="playlist-item-unavailable" x-text="playlistItemStatusLabel(item)">Unavailable</span></div>
            </article>
        </template>
        <div x-show="filteredPlaylistItems.length === 0" x-cloak class="playlist-empty-state">No playlist videos match your search.</div>
    </div>

    <div x-show="analysis?.playlist_has_more" x-cloak class="playlist-load-more"><button type="button" class="playlist-selection-button" @click="loadMorePlaylistItems()" :disabled="playlistLoadingMore"><i data-lucide="list-plus"></i><span x-text="playlistLoadingMore ? 'Loading…' : 'Load more videos'">Load more videos</span></button></div>

    <div class="playlist-advanced-settings">
        <button type="button" class="playlist-advanced-trigger" @click="playlistAdvancedOpen = !playlistAdvancedOpen" :aria-expanded="playlistAdvancedOpen"><span><i data-lucide="settings-2"></i><strong>Advanced settings</strong><small>Device optimization and batch processing</small></span><i data-lucide="chevron-down" :class="playlistAdvancedOpen ? 'rotate-180' : ''"></i></button>
        <div x-show="playlistAdvancedOpen" x-cloak x-transition class="playlist-advanced-panel">
            <label class="playlist-toolbar-select"><span>Device optimization</span><select x-model="playlistDevicePreset"><option value="">Preserve source settings</option><template x-for="preset in playlistDevicePresets" :key="preset.slug"><option :value="preset.slug" x-text="preset.name"></option></template></select></label>
            <p>Each selected item keeps its own queue status, selected quality and retry action.</p>
        </div>
    </div>

    <div class="playlist-result-footer">
        <div class="playlist-footer-stat"><i data-lucide="layers-3"></i><span><strong x-text="`${playlistSelectedIndices.length} selected`">0 selected</strong><small x-text="playlistSelectedDuration">Unavailable</small></span></div>
        <div class="playlist-footer-stat"><i data-lucide="file-stack"></i><span><strong>Estimated total size</strong><small x-text="playlistEstimatedSize">Unavailable</small></span></div>
        <div class="playlist-footer-stat"><i data-lucide="clock-3"></i><span><strong>Estimated ready time</strong><small x-text="playlistBatchProgress > 0 ? `${Math.round(playlistBatchProgress)}% complete` : 'Calculated by the queue'">Calculated by the queue</small></span></div>
        <button type="button" class="playlist-download-button" @click="downloadSelectedPlaylist()" :disabled="playlistBatchBusy || playlistSelectedIndices.length === 0 || playlistBatchActive"><i data-lucide="download-cloud"></i><span x-text="playlistBatchBusy ? 'Preparing playlist…' : `Download selected (${playlistSelectedIndices.length})`">Download selected</span></button>
        <button type="button" x-show="playlistBatchActive" x-cloak class="playlist-cancel-button" @click="cancelPlaylist()"><i data-lucide="x"></i> Cancel</button>
        <a x-show="playlistBatchItems.some((item) => item.status === 'completed')" x-cloak :href="playlistBatchZipUrl || '#'" class="playlist-zip-button"><i data-lucide="archive"></i> Download ZIP</a>
    </div>
    <p x-show="playlistBatchError" x-cloak class="playlist-batch-error" x-text="playlistBatchError"></p>

    <div x-show="playlistBatchItems.length" x-cloak class="playlist-batch-status" aria-live="polite"><div class="playlist-batch-status-heading"><strong x-text="`${playlistBatchItems.filter((item) => item.status === 'completed').length} of ${playlistBatchItems.length} completed`">0 completed</strong><span x-text="`${Math.round(playlistBatchProgress)}% overall`">0% overall</span></div><div class="playlist-batch-progress"><span :style="`width:${playlistBatchProgress}%`"></span></div><div class="playlist-batch-status-list"><template x-for="item in playlistBatchItems" :key="item.id"><div><span class="truncate" x-text="item.title || item.url"></span><span class="playlist-status-value" :class="`is-${item.status}`" x-text="item.status"></span><span x-show="item.status === 'failed'" x-cloak><button type="button" @click="retryPlaylistItem(item)">Retry</button></span><span x-show="['queued','processing'].includes(item.status)" x-cloak><button type="button" @click="cancelPlaylistItem(item)">Cancel</button></span></div></template></div></div>
</section>
