@php
    $siteBranding = app(\App\Services\SiteBrandingService::class)->settings();
    $siteName = $siteBranding['name'];
    $heading = $settings['maintenance_heading'] ?? "We'll be back shortly.";
    $message = $settings['maintenance_message'] ?? "We're making a few improvements to deliver a better downloading experience. Thank you for your patience.";
    $accent = $settings['maintenance_accent_color'] ?? '#7c3aed';
    $background = $settings['maintenance_background_color'] ?? '#f7f5ff';
    $logo = $siteBranding['logo_url'] ?: ($settings['maintenance_logo_url'] ?? null);
    $support = $settings['maintenance_support_email'] ?? ($settings['contact_email'] ?? null);
    $countdown = ($settings['maintenance_countdown_enabled'] ?? '1') === '1' && $completionAt;
    $returnLabel = $completionAt?->setTimezone($settings['maintenance_timezone'] ?? config('app.timezone'))->format('M j, Y · g:i A T');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="{{ $accent }}">
    <title>{{ $heading }} · {{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="maintenance-page" style="--maintenance-accent: {{ $accent }}; --maintenance-background: {{ $background }}; @if(!empty($settings['maintenance_background_image_url'])) background-image: linear-gradient(rgb(247 245 255 / .9), rgb(247 245 255 / .9)), url('{{ $settings['maintenance_background_image_url'] }}'); background-size: cover; background-position: center; @endif">
    <main class="maintenance-shell" x-data="maintenanceCountdown(@js($completionAt?->timestamp))">
        <section class="maintenance-card">
            <header class="maintenance-brand">
                @if($logo)<img src="{{ $logo }}" alt="{{ $siteName }} logo">@else<span class="maintenance-brand-mark"><i data-lucide="play"></i></span>@endif
                <strong>{{ $siteName }}</strong>
            </header>
            <div class="maintenance-icon-wrap"><i data-lucide="{{ $settings['maintenance_icon'] ?? 'wrench' }}" class="maintenance-icon"></i></div>
            <p class="maintenance-kicker"><span></span>Scheduled maintenance</p>
            <h1>{{ $heading }}</h1>
            <p class="maintenance-description">{{ $message }}</p>
            @if($countdown)
                <div class="maintenance-return"><i data-lucide="clock-3"></i><span>Estimated return time<br><strong>{{ $returnLabel }}</strong></span></div>
                <div class="maintenance-countdown" aria-label="Countdown to estimated return">
                    <div><strong x-text="parts.days">0</strong><span>Days</span></div>
                    <div><strong x-text="parts.hours">0</strong><span>Hours</span></div>
                    <div><strong x-text="parts.minutes">0</strong><span>Minutes</span></div>
                    <div><strong x-text="parts.seconds">0</strong><span>Seconds</span></div>
                </div>
            @elseif($returnLabel)
                <div class="maintenance-return"><i data-lucide="clock-3"></i><span>Estimated return time<br><strong>{{ $returnLabel }}</strong></span></div>
            @endif
            @if($support)<p class="maintenance-support">Need assistance? <a href="mailto:{{ $support }}">Contact our support team.</a></p>@endif
            @if(($settings['maintenance_footer_enabled'] ?? '1') === '1')<footer class="maintenance-footer">© {{ date('Y') }} {{ $siteName }}. All rights reserved.</footer>@endif
        </section>
    </main>
</body>
</html>
