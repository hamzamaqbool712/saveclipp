@extends('layouts.auth')

@section('content')
<div class="auth-card-content auth-verification">
    <span class="auth-verification-icon"><i data-lucide="mail-check" aria-hidden="true"></i></span>
    <p class="auth-eyebrow">ONE LAST STEP</p>
    <h1>Verify your email</h1>
    <p class="auth-description">We sent a verification link to <strong class="auth-email">{{ auth()->user()->email }}</strong>. Confirm your address to unlock your dashboard.</p>
    <p class="auth-spam-note">Didn't receive the email? Check your spam or junk folder.</p>
    @if(session('status'))<div class="auth-alert auth-alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->has('verification'))<div class="auth-alert auth-alert-error" role="alert">{{ $errors->first('verification') }}</div>@endif
    <div x-data="resendVerification({{ (int) session('verification_resend_available_at', 0) }})">
        <form method="POST" action="{{ route('verification.send') }}" class="auth-form" @submit="submit($event)">
            @csrf
            <button class="auth-submit" type="submit" :disabled="sending || cooldown > 0">
                <span x-text="sending ? 'Sending…' : (cooldown > 0 ? `Resend in ${cooldown}s` : 'Send another link')">Send another link</span>
                <i data-lucide="loader-circle" x-show="sending" class="auth-spinner" aria-hidden="true"></i>
                <i data-lucide="send" x-show="!sending" aria-hidden="true"></i>
            </button>
        </form>
    </div>
    <form method="POST" action="{{ route('logout') }}" class="auth-signout">@csrf<button type="submit">Sign out</button></form>
    <div class="auth-footer-link auth-home-link"><a href="{{ route('home') }}">Go to home</a></div>
</div>
@endsection
