@php
    $siteBranding = app(\App\Services\SiteBrandingService::class)->settings();
    $siteName = $siteBranding['name'];
    $title = $title ?? 'Something went wrong';
    $message = $message ?? 'We could not complete that request. Please try again or return to the homepage.';
    $action = $action ?? 'Return home';
    $actionUrl = $actionUrl ?? route('home');
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>{{ $code }} · {{ $siteName }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="status-page">
    <main class="status-shell">
        <section class="status-card" role="main">
            <div class="status-mark">
                @if(!empty($siteBranding['logo_url']))
                    <img src="{{ $siteBranding['logo_url'] }}" alt="{{ $siteName }} logo">
                @else
                    <i data-lucide="play"></i>
                @endif
            </div>
            <p class="status-code">{{ $code }}</p>
            <h1>{{ $title }}</h1>
            <p>{{ $message }}</p>
            <div class="status-actions">
                <a class="status-primary" href="{{ $actionUrl }}">{{ $action }}</a>
                <button class="status-secondary" type="button" onclick="window.history.back()">Go back</button>
            </div>
            <small>{{ $siteName }}</small>
        </section>
    </main>
</body>
</html>
