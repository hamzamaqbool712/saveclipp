@php($isReset = $mode === 'reset')
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $isReset ? 'Reset Admin Password' : 'Admin Password Recovery' }} · {{ $siteBranding['name'] ?? 'VidDownloader' }}</title>
    @if(!empty($siteBranding['favicon_url']))<link rel="icon" href="{{ $siteBranding['favicon_url'] }}">@endif
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-login-page">
    <main class="admin-login-card">
        <div class="admin-login-brand">@if(!empty($siteBranding['logo_url']))<img src="{{ $siteBranding['logo_url'] }}" alt="{{ $siteBranding['name'] ?? 'Website' }} logo" class="admin-brand-image">@else<span class="admin-brand-mark"><i data-lucide="play" class="h-5 w-5 fill-current"></i></span>@endif<span><strong>{{ $siteBranding['name'] ?? 'VidDownloader' }}</strong><small>Admin Panel</small></span></div>
        <div class="mt-10">
            <p class="admin-eyebrow">Secure workspace</p>
            <h1>{{ $isReset ? 'Set a new password.' : 'Recover access.' }}</h1>
            <p class="admin-login-copy">{{ $isReset ? 'Choose a new password for your administrator account.' : 'We will send a secure reset link to your administrator email.' }}</p>
        </div>
        @if(session('status'))<div class="admin-alert admin-alert-success mt-6 mb-0"><i data-lucide="check-circle-2"></i><span>{{ session('status') }}</span></div>@endif
        @if($errors->any())<div class="admin-alert admin-alert-error mt-6 mb-0"><i data-lucide="triangle-alert"></i><span>{{ $errors->first() }}</span></div>@endif
        <form method="POST" action="{{ $isReset ? route('admin.password.update') : route('admin.password.email') }}" class="mt-8 grid gap-5">
            @csrf
            @if($isReset)<input type="hidden" name="token" value="{{ $token }}">@endif
            <label class="admin-field"><span>Email address</span><input type="email" name="email" value="{{ old('email', $email ?? '') }}" required autocomplete="email"></label>
            @if($isReset)
                <label class="admin-field"><span>New password</span><input type="password" name="password" required autocomplete="new-password"></label>
                <label class="admin-field"><span>Confirm password</span><input type="password" name="password_confirmation" required autocomplete="new-password"></label>
            @endif
            <button type="submit" class="admin-primary-button justify-center">{{ $isReset ? 'Update password' : 'Email reset link' }} <i data-lucide="arrow-right"></i></button>
        </form>
        <p class="mt-8 text-center text-sm text-slate-500"><a href="{{ route('admin.login') }}" class="font-semibold text-purple">Back to admin sign in</a></p>
    </main>
</body>
</html>
