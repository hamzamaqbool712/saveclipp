@extends('layouts.admin')

@section('content')
@php($brandName = $siteBranding['name'] ?? config('app.name', 'SaveClipp'))

<div class="legal-cms-page">
    @if($editingPage)
        @include('admin.content.legal-page-editor', ['page' => $editingPage, 'brandName' => $brandName])
    @else
        <header class="admin-page-heading legal-cms-heading">
            <div class="legal-cms-heading-copy">
                <nav class="legal-cms-breadcrumb" aria-label="Breadcrumb">
                    <a href="{{ route('admin.content.index') }}">CMS</a>
                    <i data-lucide="chevron-right" aria-hidden="true"></i>
                    <span>Legal Pages</span>
                </nav>
                <p class="admin-eyebrow">Website compliance</p>
                <h1>Legal Pages</h1>
                <p>Manage, update and publish your website's legal policies and compliance documents.</p>
            </div>
        </header>

        <section class="admin-card legal-cms-summary" aria-label="Legal page summary">
            <div class="legal-cms-summary-icon"><i data-lucide="shield-check" aria-hidden="true"></i></div>
            <div>
                <strong>{{ $pages->where('status', 'published')->where('is_enabled', true)->count() }} published policies</strong>
                <p>Draft policies stay private until you explicitly publish and enable them.</p>
            </div>
            <span class="admin-card-chip"><i data-lucide="file-check-2" aria-hidden="true"></i> {{ $pages->count() }} documents</span>
        </section>

        <div class="legal-policy-list">
            @forelse($pages as $page)
                @include('admin.content.legal-page-card', ['page' => $page])
            @empty
                <section class="admin-card legal-empty-state">
                    <i data-lucide="file-x-2" aria-hidden="true"></i>
                    <h2>No legal pages configured</h2>
                    <p>Add the policy records through the existing CMS data setup to manage them here.</p>
                </section>
            @endforelse
        </div>
    @endif
</div>
@endsection
