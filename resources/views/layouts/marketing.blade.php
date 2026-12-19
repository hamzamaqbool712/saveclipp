<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ in_array(app()->getLocale(), config('locales.rtl', []), true) ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="description" content="{{ $seoMetaDescription ?? ($seoSettings['seo_meta_description'] ?? (($siteBranding['name'] ?? 'VidDownloader').' — save videos from supported websites in seconds.')) }}">
    @php($privatePage = request()->routeIs('admin.*', 'dashboard', 'profile.*', 'account.*', 'subscription.*', 'stripe.*') || request()->is('download/*'))
    <meta name="robots" content="{{ $privatePage ? 'noindex,nofollow' : ($seoRobots ?? ($seoSettings['seo_robots'] ?? 'index,follow')) }}">
    @if(!empty($canonicalUrl))<link rel="canonical" href="{{ $canonicalUrl }}">@elseif(!empty($seoSettings['seo_canonical_url']))<link rel="canonical" href="{{ $seoSettings['seo_canonical_url'] }}">@endif
    <meta property="og:title" content="{{ $ogTitle ?? ($title ?? ($seoSettings['seo_og_title'] ?? ($seoSettings['seo_site_title'] ?? ($siteBranding['name'] ?? 'VidDownloader')))) }}">
    <meta property="og:description" content="{{ $ogDescription ?? ($seoMetaDescription ?? ($seoSettings['seo_og_description'] ?? ($seoSettings['seo_meta_description'] ?? ''))) }}">
    <meta property="og:type" content="{{ request()->routeIs('blog.detail') ? 'article' : 'website' }}">
    @if(!empty($ogImage ?? null))<meta property="og:image" content="{{ $ogImage }}">@elseif(!empty($seoSettings['seo_social_image_url']))<meta property="og:image" content="{{ $seoSettings['seo_social_image_url'] }}">@endif
    <meta name="twitter:card" content="{{ $seoSettings['seo_twitter_card'] ?? 'summary_large_image' }}">
    @if(!empty($siteBranding['favicon_url']))<link rel="icon" href="{{ $siteBranding['favicon_url'] }}">@endif
    <title>{{ $title ?? ($seoSettings['seo_site_title'] ?? (($siteBranding['name'] ?? 'VidDownloader').' — Download videos in seconds')) }}</title>
    @stack('head')
    <script>
        (() => {
            const key = 'viddownloader-marketing-theme';
            const stored = localStorage.getItem(key);
            const mode = ['light', 'dark', 'system'].includes(stored) ? stored : 'system';
            const dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = mode;
            document.documentElement.dataset.resolvedTheme = dark ? 'dark' : 'light';
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>
    @if(($seoSettings['seo_analytics_enabled'] ?? '1') === '1' && !empty($seoSettings['google_analytics_id']))
        <script async src="https://www.googletagmanager.com/gtag/js?id={{ urlencode($seoSettings['google_analytics_id']) }}"></script>
        <script>window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments)}gtag('js',new Date);gtag('config',@json($seoSettings['google_analytics_id']));</script>
    @endif
    @if(($seoSettings['seo_analytics_enabled'] ?? '1') === '1' && !empty($seoSettings['google_tag_manager_id']))
        <script>(function(w,d,s,l,i){w[l]=w[l]||[];w[l].push({'gtm.start':new Date().getTime(),event:'gtm.js'});var f=d.getElementsByTagName(s)[0],j=d.createElement(s),dl=l!='dataLayer'?'&l='+l:'';j.async=true;j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;f.parentNode.insertBefore(j,f);})(window,document,'script','dataLayer',@json($seoSettings['google_tag_manager_id']));</script>
    @endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="marketingShell()" :class="darkMode ? 'dark-mode' : ''" class="marketing-body antialiased" style="--brand-primary: {{ $brandingSettings['primary_color'] ?? '#7c3aed' }}; --brand-secondary: {{ $brandingSettings['secondary_color'] ?? '#101638' }}; --brand-accent: {{ $brandingSettings['accent_color'] ?? '#a855f7' }};">
    @if(($seoSettings['seo_analytics_enabled'] ?? '1') === '1' && !empty($seoSettings['google_tag_manager_id']))<noscript><iframe src="https://www.googletagmanager.com/ns.html?id={{ urlencode($seoSettings['google_tag_manager_id']) }}" height="0" width="0" style="display:none;visibility:hidden"></iframe></noscript>@endif
    @include('marketing.partials.nav')
<x-advertisement placement="header" :page="request()->route()?->getName()" />
@if(request()->routeIs('account.downloads'))<x-advertisement placement="history" page="account.downloads" />@endif
    @yield('content')
<x-advertisement placement="footer" :page="request()->route()?->getName()" />
    @include('marketing.partials.footer')
</body>
</html>
