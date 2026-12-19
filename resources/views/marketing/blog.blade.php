@extends('layouts.marketing')

@section('content')
<main class="soft-section min-h-[720px] pb-24">
    <section class="site-shell page-hero text-white">
        <div class="section-shell py-20 text-center">
            <p class="text-sm font-semibold uppercase tracking-[.18em] text-indigo-200">The {{ $siteBranding['name'] ?? 'VidDownloader' }} journal</p>
            <h1 class="mx-auto mt-4 max-w-3xl text-4xl font-semibold tracking-tight sm:text-5xl lg:text-6xl">Practical notes for modern video workflows.</h1>
            <p class="mx-auto mt-5 max-w-2xl text-lg leading-8 text-indigo-100">Short guides and product notes for working faster while respecting the source.</p>
        </div>
    </section>
    <x-advertisement placement="blog_heading" page="blog" />
    <section class="section-shell -mt-8">
        <div class="rounded-3xl bg-white p-5 shadow-[0_18px_45px_rgba(47,42,109,.08)] sm:p-7" x-data="{ search: @js($search), category: @js($category ?: 'All') }">
            <form method="GET" action="{{ route('blog') }}" class="grid gap-3 lg:grid-cols-[1fr_auto_auto]">
                <label class="sr-only" for="blog-search">Search articles</label>
                <input id="blog-search" name="q" x-model="search" value="{{ $search }}" type="search" placeholder="Search the journal..." class="min-h-12 rounded-xl border border-slate-200 bg-slate-50 px-4 text-base text-ink outline-none transition focus:border-purple focus:ring-4 focus:ring-violet-100">
                <label class="sr-only" for="blog-category">Filter by category</label>
                <select id="blog-category" name="category" x-model="category" class="min-h-12 rounded-xl border border-slate-200 bg-white px-4 text-base text-ink outline-none focus:border-purple focus:ring-4 focus:ring-violet-100">
                    <option>All</option>
                    @foreach($categories as $option)<option value="{{ $option }}">{{ $option }}</option>@endforeach
                </select>
                <button type="submit" class="primary-button min-h-12 rounded-xl px-6 text-base font-semibold text-white">Search</button>
            </form>
        </div>
        <div class="mt-8 grid gap-5 md:grid-cols-2">
            @forelse($articles as $article)
                <a href="{{ route('blog.detail', $article['slug']) }}" class="article-card group rounded-2xl bg-white p-7 shadow-[0_14px_32px_rgba(46,38,112,.07)] transition hover:-translate-y-1">
                    <div class="article-art article-art-{{ $loop->index % 2 === 0 ? 'violet' : 'blue' }} grid aspect-[1.8] place-items-center rounded-xl text-4xl text-white" aria-hidden="true"><span class="article-art-icon">{{ $loop->index % 2 === 0 ? '↗' : '◈' }}</span></div>
                    <p class="mt-6 text-sm font-semibold uppercase tracking-[.14em] text-purple">{{ $article['category'] }}</p>
                    <h2 class="mt-3 text-2xl font-semibold tracking-tight text-ink group-hover:text-purple">{{ $article['title'] }}</h2>
                    <p class="mt-3 text-base leading-7 text-ink-soft">{{ $article['excerpt'] }}</p>
                    <div class="mt-6 flex items-center justify-between gap-4 text-sm font-semibold text-purple"><span>Read article →</span><time class="font-normal text-ink-soft">{{ $article['date'] }}</time></div>
                </a>
                @if($loop->iteration === 2)<div class="md:col-span-2"><x-advertisement placement="blog_between" page="blog" /></div>@endif
            @empty
                <div class="rounded-2xl border border-slate-200 bg-white p-10 text-center md:col-span-2"><h2 class="text-2xl font-semibold text-ink">No articles found</h2><p class="mt-2 text-base text-ink-soft">Try a different search or category.</p><a href="{{ route('blog') }}" class="primary-button mt-6 inline-flex rounded-xl px-5 py-3 text-base font-semibold text-white">View all articles</a></div>
            @endforelse
        </div>
        <x-advertisement placement="blog_between" page="blog" />
        @if($articles->hasPages())<div class="mt-8">{{ $articles->links() }}</div>@endif
    </section>
</main>
@endsection
