@php
    $platforms = [
        ['key' => 'youtube', 'label' => 'YouTube', 'asset' => 'youtube.svg', 'delay' => '-1.2s'],
        ['key' => 'tiktok', 'label' => 'TikTok', 'asset' => 'tiktok.svg', 'delay' => '-4.6s'],
        ['key' => 'instagram', 'label' => 'Instagram', 'asset' => 'instagram.svg', 'delay' => '-2.8s'],
        ['key' => 'facebook', 'label' => 'Facebook', 'asset' => 'facebook.svg', 'delay' => '-6.4s'],
        ['key' => 'x', 'label' => 'X', 'asset' => 'x.svg', 'delay' => '-3.7s'],
        ['key' => 'vimeo', 'label' => 'Vimeo', 'asset' => 'vimeo.svg', 'delay' => '-7.1s'],
        ['key' => 'dailymotion', 'label' => 'Dailymotion', 'asset' => 'dailymotion.svg', 'delay' => '-5.3s'],
    ];
@endphp

<div
    class="hero-illustration {{ $animationEnabled ? 'is-animated' : 'is-static' }}"
    style="--hero-illustration-primary: {{ $primaryColor }}; --hero-illustration-secondary: {{ $secondaryColor }}; --hero-animation-speed: {{ $animationSpeed }};"
    aria-label="{{ $siteBranding['name'] ?? 'VidDownloader' }} supported platforms"
    role="img"
>
    <span class="hero-illustration-glow" aria-hidden="true"></span>
    @if($orbitsEnabled)
        <span class="hero-illustration-orbit hero-illustration-orbit-one" aria-hidden="true"></span>
        <span class="hero-illustration-orbit hero-illustration-orbit-two" aria-hidden="true"></span>
        <span class="hero-illustration-orbit hero-illustration-orbit-three" aria-hidden="true"></span>
    @endif
    <span class="hero-illustration-particle hero-illustration-particle-one" aria-hidden="true"></span>
    <span class="hero-illustration-particle hero-illustration-particle-two" aria-hidden="true"></span>
    <span class="hero-illustration-particle hero-illustration-particle-three" aria-hidden="true"></span>
    <span class="hero-illustration-particle hero-illustration-particle-four" aria-hidden="true"></span>

    <span class="hero-illustration-center" aria-hidden="true">
        <span class="hero-illustration-center-shine"></span>
        <img src="{{ asset('images/hero/download.svg') }}" alt="">
    </span>

    @foreach($platforms as $platform)
        @if(($platformSettings[$platform['key']] ?? true) !== false)
            <span class="hero-illustration-platform hero-illustration-platform-{{ $platform['key'] }}" style="--hero-platform-delay: {{ $platform['delay'] }}" aria-label="{{ $platform['label'] }}">
                <span class="hero-illustration-platform-glass"><img src="{{ asset('images/hero/'.$platform['asset']) }}" alt="{{ $platform['label'] }}"></span>
            </span>
        @endif
    @endforeach
</div>
