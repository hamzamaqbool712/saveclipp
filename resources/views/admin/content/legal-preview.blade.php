@extends('layouts.admin')

@section('content')
@php($brandName = $siteBranding['name'] ?? config('app.name', 'SaveClipp'))
<div class="legal-cms-page legal-preview-page">
    <header class="admin-page-heading legal-cms-heading legal-preview-heading">
        <div class="legal-cms-heading-copy">
            <nav class="legal-cms-breadcrumb" aria-label="Breadcrumb">
                <a href="{{ route('admin.content.index') }}">CMS</a>
                <i data-lucide="chevron-right" aria-hidden="true"></i>
                <a href="{{ route('admin.content.legal-pages') }}">Legal Pages</a>
                <i data-lucide="chevron-right" aria-hidden="true"></i>
                <span>Preview</span>
            </nav>
            <p class="admin-eyebrow">{{ $brandName }} compliance</p>
            <h1>Preview policy</h1>
            <p>Review how this policy reads before publishing it on the public website.</p>
        </div>
        <div class="legal-preview-actions">
            <a class="admin-secondary-button" href="{{ route('admin.content.legal-pages') }}"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to legal pages</a>
            <a class="admin-primary-button" href="{{ route('admin.content.legal-pages.edit', $page) }}"><i data-lucide="pencil" aria-hidden="true"></i> Edit policy</a>
        </div>
    </header>

    <article class="admin-card legal-preview-card">
        <div class="legal-preview-card-header">
            <div>
                <span class="admin-status {{ $page->status === 'published' && $page->is_enabled ? 'status-active' : 'status-pending' }}">{{ $page->status === 'published' && $page->is_enabled ? 'Published' : 'Draft preview' }}</span>
                <h2>{{ $page->title }}</h2>
                @if($page->header_subtitle)<p>{{ $page->header_subtitle }}</p>@endif
            </div>
            <dl class="legal-preview-meta">
                <div><dt>Effective</dt><dd>{{ $page->effective_date?->format('M j, Y') ?: 'Not set' }}</dd></div>
                <div><dt>Updated</dt><dd>{{ ($page->last_updated_at ?: $page->updated_at)?->format('M j, Y') ?: 'Not updated' }}</dd></div>
            </dl>
        </div>
        @if($page->description)<p class="legal-preview-description">{{ $page->description }}</p>@endif
        <div class="legal-preview-content">{!! $page->content !!}</div>
    </article>
</div>
@endsection
