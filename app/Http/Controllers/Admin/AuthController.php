<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AdminPasswordResetNotification;
use App\Services\EmailTemplateService;
use App\Services\SiteBrandingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        return Auth::guard('admin')->user()?->is_admin
            ? redirect()->route('admin.dashboard')
            : view('admin.auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);

        $admin = Auth::guard('admin');
        if (! $admin->attempt($credentials, $request->boolean('remember')) || ! $admin->user()?->is_admin || in_array($admin->user()?->status, ['suspended', 'inactive', 'banned'], true)) {
            $admin->logout();

            return back()->withErrors(['email' => 'Those credentials do not have administrator access.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        // Admin authentication must never honor a customer-facing intended URL.
        return redirect()->route('admin.dashboard');
    }

    public function showForgotPassword(): View
    {
        return view('admin.auth.password', ['mode' => 'forgot']);
    }

    public function sendResetLink(Request $request, EmailTemplateService $emails): RedirectResponse
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        $status = Password::broker('admins')->sendResetLink(['email' => $email], function (User $user, string $token) use ($emails): string {
            if (! $user->is_admin || in_array($user->status, ['suspended', 'inactive', 'banned'], true)) {
                return Password::INVALID_USER;
            }

            $resetUrl = route('admin.password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
            $queued = $emails->queue('password_reset', $user->email, [
                'user_name' => $user->name,
                'user_email' => $user->email,
                'password_reset_url' => $resetUrl,
                'website_name' => app(SiteBrandingService::class)->name(),
                'support_email' => config('mail.from.address'),
            ], 'Admin authentication · password reset');

            if ($queued === null) {
                $user->notify(new AdminPasswordResetNotification($resetUrl));
            }

            return Password::RESET_LINK_SENT;
        });

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }

    public function showResetPassword(Request $request, string $token): View
    {
        return view('admin.auth.password', ['mode' => 'reset', 'token' => $token, 'email' => $request->string('email')->toString()]);
    }

    public function resetPassword(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['token' => ['required'], 'email' => ['required', 'email'], 'password' => ['required', 'confirmed', 'min:8']]);
        $status = Password::broker('admins')->reset($credentials, function (User $user, string $password): void {
            $user->forceFill(['password' => Hash::make($password), 'remember_token' => null])->save();
        });

        return $status === Password::PASSWORD_RESET
            ? redirect()->route('admin.login')->with('status', __($status))
            : back()->withErrors(['email' => __($status)])->onlyInput('email');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
