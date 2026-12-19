@extends('layouts.marketing')

@section('content')
@php
    $toolCategories = $tools->pluck('category')->filter()->unique()->sort()->values();
@endphp

<main class="section-shell advanced-tools-page py-12 sm:py-16" x-data="{ search: '', category: '' }">
    <div class="mx-auto max-w-3xl text-center">
        <p class="eyebrow">Local media workspace</p>
        <h1 class="mt-3 text-4xl font-semibold tracking-tight text-[#101638] sm:text-5xl">{{ $settings['advanced_media_landing_heading'] ?? 'Advanced Media Tools' }}</h1>
        <p class="mx-auto mt-4 max-w-2xl text-sm leading-7 text-[#68769b]">{{ $settings['advanced_media_landing_description'] ?? 'Everything you need to edit, convert, compress and optimize your media in one place.' }}</p>
    </div>

    <div class="advanced-tools-directory-controls mx-auto mt-8 max-w-5xl">
        <label class="admin-search admin-search-light" aria-label="Search media tools">
            <i data-lucide="search"></i>
            <input type="search" x-model="search" placeholder="Search media tools...">
        </label>
        <div class="advanced-tools-category-filters" role="tablist" aria-label="Filter media tools">
            <button type="button" :class="{ 'is-active': category === '' }" @click="category = ''">All Tools</button>
            @foreach($toolCategories as $toolCategory)
                <button type="button" :class="{ 'is-active': category === '{{ $toolCategory }}' }" @click="category = '{{ $toolCategory }}'">{{ str($toolCategory)->replace('_', ' ')->title() }}</button>
            @endforeach
        </div>
    </div>

    <div class="advanced-tools-grid mt-8">
        @forelse($tools as $tool)
            <a href="{{ route('advanced-media.tools.show', $tool) }}" class="advanced-tool-card group" data-tool-search="{{ strtolower($tool->name.' '.$tool->description) }}" data-tool-category="{{ $tool->category }}" x-show="(!search || $el.dataset.toolSearch.includes(search.toLowerCase())) && (!category || category === $el.dataset.toolCategory)" x-cloak>
                <span class="advanced-tool-icon"><i data-lucide="{{ $tool->icon }}"></i></span>
                <span class="flex min-w-0 flex-1 flex-col"><strong>{{ $tool->name }}</strong><span>{{ $tool->description }}</span><small class="advanced-tool-access-badge">{{ $tool->access_mode === 'everyone' ? 'Free access' : str($tool->access_mode)->replace('_', ' ')->title() }}</small></span>
                <i data-lucide="arrow-up-right" class="advanced-tool-arrow"></i>
            </a>
        @empty
            <div class="empty-state col-span-full">Advanced media tools are being prepared.</div>
        @endforelse
        <div class="advanced-tool-no-results" x-show="!Array.from($el.parentElement.querySelectorAll('.advanced-tool-card')).some((card) => card.offsetParent !== null)" x-cloak>No tools match your search.</div>
    </div>
</main>
@endsection
