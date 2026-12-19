<div x-show="hasAnalysisError" x-cloak x-transition.opacity.duration.300ms class="download-error-card mt-6" aria-live="assertive" role="alert">
    <div class="download-error-media">
        <template x-if="analysis?.thumbnail">
            <img :src="analysis.thumbnail" :alt="analysis.title || 'Unavailable video'" loading="lazy">
        </template>
        <div class="download-error-media-overlay"></div>
        <span class="download-error-badge"><i :data-lucide="errorDetails?.icon || 'triangle-alert'"></i><span x-text="errorDetails?.badge || 'Unavailable'"></span></span>
        <div class="download-error-lock"><i :data-lucide="errorDetails?.icon || 'lock-keyhole'"></i></div>
    </div>

    <div class="download-error-content">
        <div class="download-error-heading">
            <span class="download-error-icon"><i :data-lucide="errorDetails?.icon || 'triangle-alert'"></i></span>
            <div><h3 x-text="errorDetails?.title || 'This video is not available for download'">This video is not available for download</h3><p x-text="errorDetails?.description || clientError">Unable to retrieve video information.</p></div>
        </div>
        <div class="download-error-reason"><i data-lucide="shield-alert"></i><span x-text="errorDetails?.badge || 'Download unavailable'">Download unavailable</span></div>
        <div class="download-error-help"><i data-lucide="lightbulb"></i><div><strong>What can you do?</strong><p x-text="errorDetails?.help_message || 'Check the link and try again.'">Check the link and try again.</p></div></div>
        <div class="download-error-actions">
            <button x-show="errorDetails?.retryable" type="button" class="download-error-primary" @click="retryError()"><i data-lucide="rotate-ccw"></i><span x-text="errorDetails?.action_label || 'Try Again'">Try Again</span></button>
            <button x-show="!errorDetails?.retryable && errorDetails?.code !== 'unsupported_platform'" type="button" class="download-error-primary" @click="tryAnotherLink()"><i data-lucide="link-2"></i><span x-text="errorDetails?.action_label || 'Try Another Link'">Try Another Link</span></button>
            <a x-show="errorDetails?.code === 'unsupported_platform'" x-cloak href="{{ route('supported-sites') }}" class="download-error-primary"><i data-lucide="list-checks"></i><span x-text="errorDetails?.action_label || 'Supported Platforms'">Supported Platforms</span></a>
            <a x-show="dynamicMixSeedUrl" x-cloak :href="dynamicMixSeedUrl" class="download-error-secondary"><i data-lucide="external-link"></i> Open seed video</a>
            <a href="{{ route('supported-sites') }}" class="download-error-secondary"><i data-lucide="circle-help"></i> Supported Platforms</a>
            <a x-show="errorDetails?.contact_support" x-cloak href="{{ route('contact') }}" class="download-error-secondary"><i data-lucide="headphones"></i> Contact Support</a>
        </div>
    </div>
</div>
