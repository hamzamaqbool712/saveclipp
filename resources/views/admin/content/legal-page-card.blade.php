@php
    $isPublished = $page->status === 'published' && $page->is_enabled;
    $publicUrl = route($page->slug);
@endphp

<article class="admin-card legal-policy-card">
    <div class="legal-policy-card-main">
        <div class="legal-policy-icon"><i data-lucide="file-text" aria-hidden="true"></i></div>
        <div class="legal-policy-copy">
            <div class="legal-policy-title-row">
                <h2>{{ $page->title }}</h2>
                <span class="admin-status {{ $isPublished ? 'status-active' : 'status-pending' }}">
                    <i data-lucide="{{ $isPublished ? 'check-circle-2' : 'clock-3' }}" aria-hidden="true"></i>
                    {{ $isPublished ? 'Published' : 'Draft' }}
                </span>
            </div>
            <a class="legal-policy-url" href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer">
                <i data-lucide="link-2" aria-hidden="true"></i>
                <span>{{ $publicUrl }}</span>
            </a>
            <p>{{ $page->description ?: 'Policy content and compliance information for website visitors.' }}</p>
        </div>
    </div>

    <dl class="legal-policy-meta">
        <div><dt>Last updated</dt><dd>{{ ($page->last_updated_at ?: $page->updated_at)?->format('M j, Y') ?: 'Not updated' }}</dd></div>
        <div><dt>Effective date</dt><dd>{{ $page->effective_date?->format('M j, Y') ?: 'Not set' }}</dd></div>
        <div><dt>Public access</dt><dd>{{ $isPublished ? 'Visible to visitors' : 'Private draft' }}</dd></div>
    </dl>

    <div class="legal-policy-actions">
        <a class="admin-primary-button" href="{{ route('admin.content.legal-pages.edit', $page) }}"><i data-lucide="pencil" aria-hidden="true"></i> Edit policy</a>
        <a class="admin-secondary-button" href="{{ route('admin.content.legal-pages.preview', $page) }}" target="_blank" rel="noopener noreferrer"><i data-lucide="scan-eye" aria-hidden="true"></i> Preview</a>
        @if($isPublished)
            <a class="admin-secondary-button legal-policy-public-link" href="{{ $publicUrl }}" target="_blank" rel="noopener noreferrer"><i data-lucide="external-link" aria-hidden="true"></i> View published page</a>
        @else
            <span class="legal-policy-private"><i data-lucide="lock" aria-hidden="true"></i> Private until published</span>
        @endif
    </div>
</article>
