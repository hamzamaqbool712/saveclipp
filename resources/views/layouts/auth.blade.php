<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Authentication · '.($siteBranding['name'] ?? config('app.name', 'VidDownloader')) }}</title>
    @if(!empty($siteBranding['favicon_url']))<link rel="icon" href="{{ $siteBranding['favicon_url'] }}">@endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-shell {{ ($authSettings['auth_animation_enabled'] ?? '1') === '1' ? '' : 'auth-no-motion' }}">
    <main class="auth-layout">
        <aside class="auth-promo" aria-label="{{ $siteBranding['name'] ?? 'Website' }} benefits">
            <div class="auth-promo-waves" aria-hidden="true"></div>
            <div class="auth-promo-inner">
                <a href="{{ route('home') }}" class="auth-brand" aria-label="{{ $siteBranding['name'] ?? 'Website' }} home">
                    @if(!empty($siteBranding['logo_url']) || !empty($authSettings['auth_sidebar_logo_url']))
                        <img src="{{ $siteBranding['logo_url'] ?: $authSettings['auth_sidebar_logo_url'] }}" alt="{{ $siteBranding['name'] ?? 'Website' }} logo" class="auth-brand-image">
                    @else
                        <span class="auth-brand-icon"><i data-lucide="play" aria-hidden="true"></i></span>
                    @endif
                    <span class="auth-brand-wordmark"><strong>{{ $siteBranding['name'] ?? 'VidDownloader' }}</strong><small>{{ $authSettings['auth_brand_subtitle'] ?? 'All-in-One Video Downloader' }}</small></span>
                </a>

                <div class="auth-promo-copy">
                    <h1>{{ $authSettings['auth_sidebar_heading'] ?? 'A sharper way to download' }} <span>{{ $authSettings['auth_sidebar_highlight'] ?? 'videos.' }}</span></h1>
                    <p>{{ $authSettings['auth_sidebar_description'] ?? 'Save your favourite videos in high quality. Enjoy faster downloads, flexible formats and a seamless experience.' }}</p>
                </div>

                @if(($authSettings['auth_illustration_enabled'] ?? '1') === '1')
                    <div class="auth-illustration" aria-hidden="true">
                        <span class="auth-orbit auth-orbit-one"></span><span class="auth-orbit auth-orbit-two"></span>
                        <span class="auth-download-cube"><i data-lucide="download"></i></span>
                        @if(($authSettings['auth_platform_logos_enabled'] ?? '1') === '1')
                            @foreach($authPlatforms as $platform)
                                <span class="auth-platform-float auth-platform-{{ $loop->iteration }}">
                                    <x-platform-icon :platform="$platform" size="sm" />
                                </span>
                            @endforeach
                        @endif
                    </div>
                @endif

                <div class="auth-features">
                    @foreach(['Fast and reliable downloads', 'Multiple formats and qualities', 'Real-time download progress'] as $feature)
                        <div class="auth-feature"><span><i data-lucide="check" aria-hidden="true"></i></span><strong>{{ $feature }}</strong></div>
                    @endforeach
                </div>
            </div>
        </aside>

        <section class="auth-main">
            <a href="{{ route('home') }}" class="auth-mobile-brand">
                @if(!empty($siteBranding['logo_url']))<img src="{{ $siteBranding['logo_url'] }}" alt="{{ $siteBranding['name'] ?? 'Website' }} logo" class="auth-brand-image">@else<span class="auth-brand-icon"><i data-lucide="play" aria-hidden="true"></i></span>@endif
                <strong>{{ $siteBranding['name'] ?? 'VidDownloader' }}</strong>
            </a>
            <div class="auth-card">@yield('content')</div>
        </section>
    </main>
</body>
</html>
