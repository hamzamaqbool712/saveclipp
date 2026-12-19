@extends('layouts.marketing')

@section('content')
<main class="section-shell advanced-tool-workspace py-10 sm:py-14" x-data="advancedMediaTool(@js([
    'storeUrl' => route('advanced-media.jobs.store', $tool),
    'canUse' => $canUse,
    'requiredPlan' => $requiredPlan?->name,
    'buttonLabel' => $buttonLabel,
    'processingLabel' => $processingLabel,
    'maxUploadBytes' => $maxUploadBytes,
    'sourceUrl' => request('source_url'),
    'initialSettings' => $initialSettings,
]))">
    <div class="advanced-tool-breadcrumb">
        <a href="{{ route('advanced-media.tools.index') }}"><i data-lucide="arrow-left" class="h-4 w-4"></i> All tools</a>
        <span>/</span>
        <span>{{ $tool->name }}</span>
    </div>

    <div class="advanced-tool-header">
        <span class="advanced-tool-icon advanced-tool-icon-large"><i data-lucide="{{ $tool->icon }}"></i></span>
        <div>
            <p class="eyebrow">{{ str($tool->category)->replace('_', ' ')->title() }} tool</p>
            <h1>{{ $tool->name }}</h1>
            <p>{{ $tool->description }}</p>
        </div>
    </div>

    <div class="advanced-tool-panel mt-8">
        @if(! $canUse)
            <div class="advanced-tool-locked">
                <i data-lucide="lock-keyhole"></i>
                <h2>Upgrade to use this tool</h2>
                <p>{{ $requiredPlan?->name ?: 'An eligible plan' }} access is required for this processing tool.</p>
                <a href="{{ route('pricing') }}" class="primary-button rounded-xl px-5 py-3 text-sm font-semibold">View plans</a>
            </div>
        @else
            <form x-ref="form" @submit.prevent="submit" class="grid gap-6" enctype="multipart/form-data">
                <div class="advanced-tool-input-tabs" role="tablist" aria-label="Media input method">
                    <button type="button" :class="{ 'is-active': sourceMode === 'upload' }" @click="sourceMode = 'upload'; error = ''"><i data-lucide="upload"></i> Upload file</button>
                    <button type="button" :class="{ 'is-active': sourceMode === 'url' }" @click="sourceMode = 'url'; error = ''"><i data-lucide="link"></i> Paste URL</button>
                </div>

                <div x-show="sourceMode === 'upload'" class="advanced-upload-zone" :class="file ? 'has-file' : ''" @dragover.prevent @drop.prevent="selectDrop($event)">
                    <input x-ref="file" type="file" name="media{{ $tool->operation === 'batch' ? '[]' : '' }}" class="sr-only" @change="selectFile($event)" @if($tool->operation === 'batch') multiple @endif :required="sourceMode === 'upload'">
                    <template x-if="!file">
                        <div class="grid justify-items-center gap-2">
                            <i data-lucide="upload-cloud"></i>
                            <strong>Drag and drop your media here</strong>
                            <span>Supported formats from the installed processing engine · up to {{ number_format($maxUploadBytes / 1048576, 0) }} MB</span>
                            <button type="button" class="outline-button rounded-xl px-4 py-2 text-xs font-semibold" @click="$refs.file.click()">Browse files</button>
                        </div>
                    </template>
                    <template x-if="file">
                        <div class="advanced-selected-file">
                            <i data-lucide="file-video-2"></i>
                            <div><strong x-text="file.name"></strong><span x-text="formatBytes(file.size)"></span></div>
                            <button type="button" class="admin-link-button is-danger" @click="clearFile()">Remove</button>
                        </div>
                    </template>
                </div>

                <div x-show="sourceMode === 'url'" class="advanced-url-input-card" x-cloak>
                    <label class="advanced-field"><span>Media URL</span></label>
                    <div class="advanced-url-input">
                        <template x-if="sourcePlatform?.logo_path"><img :src="sourcePlatform.logo_path" :alt="`${sourcePlatform.name} icon`" class="input-platform-icon object-contain" decoding="async"></template>
                        <span x-show="sourcePlatform && !sourcePlatform?.logo_path" x-cloak class="input-platform-icon" :class="sourcePlatform?.class" x-text="sourcePlatform?.symbol" :title="sourcePlatform?.name"></span>
                        <i x-show="!sourcePlatform" data-lucide="link-2" class="advanced-url-icon"></i>
                        <input x-ref="sourceUrl" type="url" name="source_url" x-model="sourceUrl" @input="handleSourceUrlInput()" @paste="handleSourceUrlPaste()" :required="sourceMode === 'url'" placeholder="Paste an authorized media link..." autocomplete="url" inputmode="url">
                        <button x-show="sourceUrl" x-cloak type="button" class="advanced-url-clear" @click="clearSourceUrl()" aria-label="Clear URL"><i data-lucide="x"></i></button>
                        <button type="button" class="advanced-url-paste" @click="pasteSourceUrl()"><i data-lucide="clipboard"></i><span>Paste</span></button>
                    </div>
                    <div x-show="sourceAnalysisLoading" class="advanced-source-status" x-cloak><i data-lucide="loader-circle"></i> Analyzing source…</div>
                    <div x-show="sourceAnalysis" class="advanced-source-summary" x-cloak>
                        <template x-if="sourceAnalysis?.thumbnail"><img :src="sourceAnalysis.thumbnail" alt="" loading="lazy"></template>
                        <div><strong x-text="sourceAnalysis?.title || 'Media source detected'"></strong><span x-text="[sourcePlatform?.name || 'Authorized source', sourceAnalysis?.duration ? formatElapsed(sourceAnalysis.duration) : ''].filter(Boolean).join(' · ')"></span><small x-text="[sourceAnalysis?.video?.width && sourceAnalysis?.video?.height ? `${sourceAnalysis.video.width}×${sourceAnalysis.video.height}` : '', sourceAnalysis?.video_options?.length ? `${sourceAnalysis.video_options.length} video formats` : '', sourceAnalysis?.audio_options?.length ? `${sourceAnalysis.audio_options.length} audio formats` : ''].filter(Boolean).join(' · ') || 'Source metadata ready'"></small></div>
                    </div>
                    <p x-show="sourceAnalysisError" x-text="sourceAnalysisError" class="advanced-tool-error" x-cloak></p>
                    <p class="advanced-tool-note"><i data-lucide="shield-check"></i> Only authorized HTTPS media URLs are accepted. Private network addresses and redirects are rejected.</p>
                </div>

                <video x-show="previewUrl" :src="previewUrl" controls class="advanced-local-preview" x-cloak></video>

                @if($tool->operation === 'subtitle')
                    <label class="advanced-field"><span>Subtitle file</span><input type="file" name="subtitle" accept=".srt,.vtt,.ass" required></label>
                @endif

                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="advanced-field"><span>Output format</span><select x-model="outputFormat" name="output_format"><option value="">Automatic</option>@foreach($availableFormats as $format)<option value="{{ $format }}">{{ strtoupper($format) }}</option>@endforeach</select></label>
                    @foreach($settingsSchema as $key => $schema)
                        <label class="advanced-field">
                            <span>{{ str($key)->replace('_', ' ')->title() }}</span>
                            @if(($schema['type'] ?? 'number') === 'select')
                                <select name="settings[{{ $key }}]" x-model="settings.{{ $key }}">@foreach($schema['options'] ?? [] as $option)@php($optionValue = is_array($option) ? ($option['value'] ?? '') : $option)@php($optionLabel = is_array($option) ? ($option['label'] ?? $optionValue) : str($option)->title())<option value="{{ $optionValue }}">{{ $optionLabel }}</option>@endforeach</select>
                            @elseif(($schema['type'] ?? 'number') === 'range')
                                <input type="range" name="settings[{{ $key }}]" x-model="settings.{{ $key }}" min="{{ $schema['min'] ?? 0 }}" max="{{ $schema['max'] ?? 100 }}" step="{{ $schema['step'] ?? 1 }}">
                            @else
                                <input type="number" name="settings[{{ $key }}]" x-model="settings.{{ $key }}" min="{{ $schema['min'] ?? 0 }}" max="{{ $schema['max'] ?? '' }}" step="{{ $schema['step'] ?? 1 }}">
                            @endif
                        </label>
                    @endforeach
                </div>

                <p x-show="error" x-text="error" class="advanced-tool-error" x-cloak></p>
                <div x-show="job" class="advanced-job-status" x-cloak>
                    <div class="flex items-center justify-between gap-3"><strong x-text="statusLabel">{{ $processingLabel }}</strong><span x-text="job?.status === 'processing' ? Math.round(Number(job?.progress || 0)) + '%' : ''"></span></div>
                    <div class="advanced-progress-track"><span :style="'width: ' + (job?.status === 'failed' ? Math.min(Number(job?.progress || 0), 99) : Number(job?.progress || 0)) + '%'"></span></div>
                    <div class="advanced-job-metrics" x-show="job?.progress_metadata && Object.keys(job.progress_metadata).length">
                        <span><small>Elapsed</small><strong x-text="formatElapsed(job?.progress_metadata?.elapsed_seconds)"></strong></span>
                        <span><small>Speed</small><strong x-text="formatSpeed(job?.progress_metadata?.speed_bytes)"></strong></span>
                        <span><small>Transferred</small><strong x-text="formatTransfer(job?.progress_metadata?.downloaded_bytes, job?.progress_metadata?.total_bytes)"></strong></span>
                        <span><small>Remaining</small><strong x-text="formatElapsed(job?.progress_metadata?.eta_seconds, true)"></strong></span>
                    </div>
                    <button type="button" x-show="['queued','processing'].includes(job?.status)" @click="cancel" class="text-xs font-semibold text-[#c43c5b]">Cancel</button>
                    <div x-show="job?.status === 'completed'" class="mt-3 flex flex-wrap items-center gap-3" x-cloak><a :href="fileUrl" class="primary-button inline-flex rounded-xl px-5 py-3 text-sm font-semibold">Download result</a><button type="button" class="admin-link-button" @click="resetJob()">Process another file</button></div>
                    <div x-show="job?.status === 'failed'" class="mt-3 flex flex-wrap items-center gap-3" x-cloak><button type="button" class="primary-button inline-flex rounded-xl px-5 py-3 text-sm font-semibold" @click="retry">Retry processing</button><button type="button" class="admin-link-button" @click="resetJob()">Use another input</button></div>
                </div>
                <button type="submit" class="primary-button inline-flex min-h-12 items-center justify-center rounded-xl px-6 py-3 text-sm font-semibold" :disabled="busy || !canSubmit"><span x-text="busy ? 'Downloading...' : buttonLabel">{{ $buttonLabel }}</span></button>
            </form>
        @endif
    </div>

    <div class="advanced-tool-support-grid mt-8">
        <section class="advanced-tool-info-card"><h2>How it works</h2><p>{{ $tool->help_text ?: 'Choose an authorized media file or direct media URL, select the available options, and download the verified result when processing completes.' }}</p></section>
        <section class="advanced-tool-info-card"><h2>Use responsibly</h2><p>Only process content you own or have permission to edit. Temporary inputs and outputs are automatically cleaned up according to the configured retention policy.</p></section>
    </div>

    @if($relatedTools->isNotEmpty())
        <section class="mt-10"><div class="mb-4 flex items-center justify-between"><h2 class="text-xl font-semibold text-[#101638] dark:text-white">Related tools</h2><a href="{{ route('advanced-media.tools.index') }}" class="admin-link-button">View all</a></div><div class="advanced-tools-grid">@foreach($relatedTools as $relatedTool)<a href="{{ route('advanced-media.tools.show', $relatedTool) }}" class="advanced-tool-card"><span class="advanced-tool-icon"><i data-lucide="{{ $relatedTool->icon }}"></i></span><span class="flex min-w-0 flex-1 flex-col"><strong>{{ $relatedTool->name }}</strong><span>{{ $relatedTool->description }}</span></span><i data-lucide="arrow-up-right" class="advanced-tool-arrow"></i></a>@endforeach</div></section>
    @endif
</main>
@endsection
