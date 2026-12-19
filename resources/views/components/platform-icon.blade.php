@props(['platform', 'size' => 'md'])

@php
    $logoService = app(\App\Services\PlatformLogoService::class);
    $name = (string) data_get($platform, 'name', 'Platform');
    $tone = str((string) (data_get($platform, 'tone') ?: data_get($platform, 'domain') ?: $name))->slug()->toString();
    $logoPath = trim((string) ($logoService->resolve($platform) ?: ''));
    $accent = [
        'youtube' => '#ff0033', 'instagram' => '#e1306c', 'tiktok' => '#111111', 'facebook' => '#1877f2',
        'x' => '#111111', 'vimeo' => '#1ab7ea', 'daily' => '#111111', 'reddit' => '#ff4500',
        'pinterest' => '#e60023', 'twitch' => '#9146ff', 'soundcloud' => '#ff5500', 'rumble' => '#85c742',
        'bilibili' => '#00aeec', 'snapchat' => '#f7d900', 'threads' => '#111111', 'tumblr' => '#35465c',
        'vk' => '#2787f5', 'streamable' => '#0d8bf2', 'mixcloud' => '#5000ff', 'bandcamp' => '#629aa9',
        'flickr' => '#ff0084', 'internet-archive' => '#1b6ca8', 'ted' => '#e62b1e', 'peertube' => '#f16826',
        'odysee' => '#ea4335', 'niconico' => '#252525', 'likee' => '#ff3e7d', 'bluesky' => '#1185fe',
        'linkedin' => '#0a66c2', 'loom' => '#625df5', 'wistia' => '#54b7d8', 'brightcove' => '#1f77b4',
        'kuaishou' => '#ff4d4f', 'douyin' => '#111111', 'weibo' => '#e6162d', 'rutube' => '#1683ff', 'kick' => '#53fc18',
    ][$tone] ?? '#2563eb';
    $sizeClass = match ($size) {
        'sm' => 'platform-icon-sm',
        'lg' => 'platform-icon-lg',
        default => 'platform-icon-md',
    };
@endphp

<span class="platform-icon {{ $sizeClass }} {{ $logoPath === '' ? 'platform-icon-fallback' : '' }}" data-platform-tone="{{ $tone }}" style="--platform-icon-accent: {{ $accent }}" aria-label="{{ $name }} icon">
    @if($logoPath !== '')
        <img src="{{ $logoPath }}" alt="" loading="lazy" decoding="async" onerror="this.hidden=true; this.nextElementSibling.hidden=false;">
        <i data-lucide="globe-2" class="platform-icon-fallback-mark" hidden aria-hidden="true"></i>
    @else
        <i data-lucide="globe-2" class="platform-icon-fallback-mark" aria-hidden="true"></i>
    @endif
</span>
