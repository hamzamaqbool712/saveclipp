<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\SiteSetting;
use App\Models\SupportedSite;
use App\Models\User;
use App\Services\CustomerSubscriptionService;
use App\Services\SiteBrandingService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View
    {
        return view('auth.form', $this->authViewData(['mode' => 'login']));
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        if (! Auth::guard('web')->attempt($credentials, $request->boolean('remember'))) {
            return back()->withErrors(['email' => 'Those credentials do not match our records.'])->onlyInput('email');
        }

        /** @var User $user */
        $user = Auth::guard('web')->user();
        if ($user->status === 'suspended' && ! $user->isRestricted()) {
            $user->forceFill(['status' => 'active'])->save();
        }
        if ($user->isRestricted()) {
            Auth::guard('web')->logout();

            return back()->withErrors(['email' => 'This account is currently restricted. Contact support for assistance.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        return redirect()->intended($request->session()->has('pending_plan_slug') ? route('subscription.checkout') : route('dashboard'));
    }

    public function showRegister(): View
    {
        abort_if($this->setting('allow_registration', '1') !== '1', 404);

        return view('auth.form', $this->authViewData(['mode' => 'register']));
    }

    public function showVerificationNotice(): View
    {
        return view('auth.verify', $this->authViewData());
    }

    public function resendVerification(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->route('dashboard');
        }

        $availableAt = (int) $request->session()->get('verification_resend_available_at', 0);
        if ($availableAt > now()->timestamp) {
            return back()
                ->withErrors(['verification' => 'Please wait before requesting another verification email.'])
                ->with('verification_resend_available_at', $availableAt);
        }

        try {
            $request->user()->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['verification' => 'We could not send the verification email. Please try again shortly.']);
        }

        $availableAt = now()->addSeconds(60)->timestamp;
        $request->session()->put('verification_resend_available_at', $availableAt);

        return back()
            ->with('status', 'A fresh verification link has been sent.')
            ->with('verification_resend_available_at', $availableAt);
    }

    public function register(Request $request, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        abort_if($this->setting('allow_registration', '1') !== '1', 404);

        $attributes = $request->validate(['name' => ['required', 'string', 'max:120'], 'email' => ['required', 'email', 'max:255', 'unique:users,email'], 'password' => ['required', 'confirmed', 'min:'.$this->passwordMinimumLength()]]);
        $user = User::create(['name' => $attributes['name'], 'email' => $attributes['email'], 'password' => Hash::make($attributes['password'])]);
        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        event(new Registered($user));

        $pendingPlan = Plan::where('slug', $request->session()->get('pending_plan_slug', 'free'))->where('is_active', true)->first();
        if ($pendingPlan && (float) $pendingPlan->monthly_price === 0.0 && (float) $pendingPlan->annual_price === 0.0) {
            $subscriptions->activateFree($user, $pendingPlan);
            $request->session()->forget('pending_plan_slug');
        }

        return redirect()->route('verification.notice');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }

    public function showForgotPassword(): View
    {
        return view('auth.form', $this->authViewData(['mode' => 'forgot']));
    }

    public function sendResetLink(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email']]);
        $status = Password::broker('users')->sendResetLink($credentials);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('auth.form', $this->authViewData(['mode' => 'reset', 'token' => $token, 'email' => $request->string('email')->toString()]));
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', 'min:'.$this->passwordMinimumLength()]]);
        $status = Password::broker('users')->reset($credentials, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }

    private function passwordMinimumLength(): int
    {
        return max(8, min(128, (int) $this->setting('password_min_length', '8')));
    }

    private function setting(string $key, string $default): string
    {
        if (! Schema::hasTable('site_settings')) {
            return $default;
        }

        return (string) (SiteSetting::query()->where('key', $key)->value('value') ?? $default);
    }

    /**
     * @param  array<string, mixed>  $viewData
     * @return array<string, mixed>
     */
    private function authViewData(array $viewData = []): array
    {
        return array_merge([
            'siteBranding' => app(SiteBrandingService::class)->settings(),
            'authSettings' => $this->authSettings(),
            'authPlatforms' => $this->authPlatforms(),
        ], $viewData);
    }

    /**
     * @return array<string, string>
     */
    private function authSettings(): array
    {
        $siteName = app(SiteBrandingService::class)->name();
        $defaults = [
            'auth_sidebar_logo_url' => '',
            'auth_brand_subtitle' => 'All-in-One Video Downloader',
            'auth_sidebar_heading' => 'A sharper way to download',
            'auth_sidebar_highlight' => 'videos.',
            'auth_sidebar_description' => 'Save your favourite videos in high quality. Enjoy faster downloads, flexible formats and a seamless experience.',
            'auth_login_heading' => 'Sign in to '.$siteName,
            'auth_login_description' => 'Access your account and continue your downloading experience.',
            'auth_register_heading' => 'Start with '.$siteName,
            'auth_register_description' => 'Create your account to unlock a better downloading experience.',
            'auth_button_label' => 'Create account',
            'auth_animation_enabled' => '1',
            'auth_illustration_enabled' => '1',
            'auth_platform_logos_enabled' => '1',
        ];

        if (! Schema::hasTable('site_settings')) {
            return $defaults;
        }

        return array_merge($defaults, SiteSetting::query()->whereIn('key', array_keys($defaults))->pluck('value', 'key')->all());
    }

    private function authPlatforms(): Collection
    {
        if (! Schema::hasTable('supported_sites')) {
            return new Collection;
        }

        return SupportedSite::query()
            ->where('is_enabled', true)
            ->where('is_verified', true)
            ->where('public_visible', true)
            ->whereNull('archived_at')
            ->orderBy('sort_order')
            ->limit(6)
            ->get();
    }
}
