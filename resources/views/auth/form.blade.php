@extends('layouts.auth')

@section('content')
@php($isLogin = $mode === 'login')
@php($isRegister = $mode === 'register')
@php($isForgot = $mode === 'forgot')
@php($isReset = $mode === 'reset')
@php($brandName = $siteBranding['name'] ?? 'VidDownloader')
@php($loginHeading = $authSettings['auth_login_heading'] ?? 'Sign in to '.$brandName)
@php($registerHeading = $authSettings['auth_register_heading'] ?? 'Start with '.$brandName)
@php($loginHeading = $isLogin && str_starts_with(strtolower($loginHeading), 'sign in to ') ? 'Sign in to '.$brandName : $loginHeading)
@php($registerHeading = $isRegister && str_starts_with(strtolower($registerHeading), 'start with ') ? 'Start with '.$brandName : $registerHeading)
<div class="auth-card-content">
    <p class="auth-eyebrow">{{ $isLogin ? 'WELCOME BACK' : ($isRegister ? 'CREATE YOUR ACCOUNT' : ($isForgot ? 'ACCOUNT RECOVERY' : 'CHOOSE A NEW PASSWORD')) }}</p>
    <h1>{{ $isLogin ? $loginHeading : ($isRegister ? $registerHeading : ($isForgot ? 'Reset your password' : 'Set a new password')) }}</h1>
    <p class="auth-description">{{ $isLogin ? ($authSettings['auth_login_description'] ?? 'Access your account and continue your downloading experience.') : ($isRegister ? ($authSettings['auth_register_description'] ?? 'Create your account to unlock a better downloading experience.') : ($isForgot ? 'We will send a secure reset link to your inbox.' : 'Use at least eight characters for your new password.')) }}</p>

    @if(session('status'))<div class="auth-alert auth-alert-success" role="status">{{ session('status') }}</div>@endif
    @if($errors->any())<div class="auth-alert auth-alert-error" role="alert"><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif

    <form method="POST" action="{{ $isLogin ? route('login.store') : ($isRegister ? route('register.store') : ($isForgot ? route('password.email') : route('password.update'))) }}" class="auth-form" x-data="{ submitting: false }" @submit="if (submitting) $event.preventDefault(); submitting = true">
        @csrf
        @if($isReset)<input type="hidden" name="token" value="{{ $token }}">@endif
        @if($isRegister)<label class="auth-field"><span>Full name</span><div class="auth-control"><i data-lucide="user-round" aria-hidden="true"></i><input name="name" value="{{ old('name') }}" autocomplete="name" placeholder="Enter your name" required type="text"></div></label>@endif
        <label class="auth-field"><span>Email address</span><div class="auth-control"><i data-lucide="mail" aria-hidden="true"></i><input name="email" value="{{ old('email', $email ?? '') }}" autocomplete="email" placeholder="Enter your email" required type="email"></div></label>
        @if($isLogin || $isRegister || $isReset)<label class="auth-field"><span>Password</span><div class="auth-control" x-data="{ visible: false }"><i data-lucide="lock-keyhole" aria-hidden="true"></i><input name="password" :type="visible ? 'text' : 'password'" autocomplete="{{ $isLogin ? 'current-password' : 'new-password' }}" placeholder="Enter your password" required type="password"><button type="button" @click="visible = !visible" :aria-label="visible ? 'Hide password' : 'Show password'"><i data-lucide="eye" x-show="!visible" aria-hidden="true"></i><i data-lucide="eye-off" x-show="visible" aria-hidden="true"></i></button></div></label>@endif
        @if($isRegister || $isReset)<label class="auth-field"><span>Confirm password</span><div class="auth-control" x-data="{ visible: false }"><i data-lucide="lock-keyhole" aria-hidden="true"></i><input name="password_confirmation" :type="visible ? 'text' : 'password'" autocomplete="new-password" placeholder="Confirm your password" required type="password"><button type="button" @click="visible = !visible" :aria-label="visible ? 'Hide password' : 'Show password'"><i data-lucide="eye" x-show="!visible" aria-hidden="true"></i><i data-lucide="eye-off" x-show="visible" aria-hidden="true"></i></button></div></label>@endif
        @if($isLogin)<div class="auth-form-meta"><label class="auth-check"><input name="remember" value="1" type="checkbox"><span>Remember me</span></label><a href="{{ route('password.request') }}">Forgot password?</a></div>@endif
        <button type="submit" class="auth-submit" :disabled="submitting"><span>{{ $isLogin ? 'Sign in' : ($isRegister ? ($authSettings['auth_button_label'] ?? 'Create account') : ($isForgot ? 'Email reset link' : 'Update password')) }}</span><i data-lucide="arrow-right" x-show="!submitting"></i><i data-lucide="loader-circle" class="auth-spinner" x-show="submitting" aria-hidden="true"></i></button>
    </form>
    <div class="auth-footer-link">@if($isLogin)<span>New here? <a href="{{ route('register') }}">Create an account</a></span>@elseif($isRegister)<span>Already have an account? <a href="{{ route('login') }}">Sign in</a></span>@else<a href="{{ route('login') }}">Back to sign in</a>@endif</div>
    <div class="auth-footer-link auth-home-link"><a href="{{ route('home') }}">Go to home</a></div>
</div>
@endsection
