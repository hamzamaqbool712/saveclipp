<?php

namespace App\Http\Controllers;

use App\Http\Requests\PasswordUpdateRequest;
use App\Http\Requests\ProfileUpdateRequest;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class CustomerAccountController extends Controller
{
    public function profile(Request $request): View
    {
        return view('customer.profile', ['user' => $request->user()]);
    }

    public function updateProfile(ProfileUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $attributes = $request->validated();
        if ($attributes['email'] !== $user->email) {
            $attributes['email_verified_at'] = null;
        }
        $user->update($attributes);
        if (array_key_exists('email_verified_at', $attributes)) {
            $user->sendEmailVerificationNotification();
        }

        return back()->with('account_notice', 'Your profile has been updated.');
    }

    public function updatePassword(PasswordUpdateRequest $request, EmailTemplateService $emails): RedirectResponse
    {
        $user = $request->user();
        $user->update(['password' => Hash::make($request->validated('password'))]);
        $emails->queue('password_changed', $user->email, ['user_name' => $user->name, 'user_email' => $user->email, 'support_email' => config('mail.from.address')], 'Authentication · password changed');

        return back()->with('account_notice', 'Your password has been changed.');
    }

    public function downloads(Request $request): View
    {
        $downloads = $request->user()->downloads()->latest()->paginate(12)->withQueryString();

        return view('customer.downloads', compact('downloads'));
    }

    public function payments(Request $request): View
    {
        $payments = $request->user()->payments()->with('subscription.plan')->latest()->paginate(12)->withQueryString();

        return view('customer.payments', compact('payments'));
    }
}
