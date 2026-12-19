@extends('layouts.marketing')

@php($legalContent = str_replace('VidDownloader', e($siteBranding['name'] ?? 'VidDownloader'), $page->content))

@section('content')
<main class="soft-section min-h-[720px] pb-24">
    <section class="site-shell text-white"><div class="section-shell py-14 sm:py-18"><p class="text-sm font-semibold uppercase tracking-[.18em] text-indigo-200">{{ $page->header_subtitle ?: (($siteBranding['name'] ?? 'VidDownloader').' policy') }}</p><h1 class="mt-4 text-4xl font-semibold tracking-tight sm:text-5xl">{{ $page->title }}</h1>@if($page->description)<p class="mt-4 max-w-2xl text-lg leading-8 text-indigo-100">{{ $page->description }}</p>@endif</div></section>
    <article class="section-shell mt-8 max-w-[1100px] sm:mt-12"><div class="legal-content-card rounded-2xl bg-white p-5 text-ink shadow-[0_18px_45px_rgba(47,42,109,.08)] sm:p-9"><div class="mb-7 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-5 text-sm text-ink-soft"><span>{{ $page->status === 'published' ? 'Published policy' : 'Draft for review' }}</span><time datetime="{{ ($page->last_updated_at ?: $page->updated_at)->toDateString() }}">Last updated {{ ($page->last_updated_at ?: $page->updated_at)->format('F j, Y') }}</time></div><div class="prose prose-slate max-w-none leading-8">{!! $legalContent !!}</div></div></article>
</main>
@endsection
