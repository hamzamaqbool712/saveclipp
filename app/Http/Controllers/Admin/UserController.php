<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Plan;
use App\Models\User;
use App\Models\UserRestriction;
use App\Services\CustomerSubscriptionService;
use App\Services\EmailTemplateService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class UserController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim($request->string('q')->toString());
        $status = $request->string('status')->toString();
        $users = User::query()->with(['subscriptions' => fn ($query) => $query->with('plan')->latest()])->when($search, fn ($query) => $query->where(fn ($inner) => $inner->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%")))->when(in_array($status, ['active', 'suspended', 'banned'], true), fn ($query) => $query->where('status', $status))->latest()->paginate(15)->withQueryString();

        return view('admin.users.index', compact('users', 'search', 'status'));
    }

    public function show(Request $request, User $user): View
    {
        $subscription = $user->subscriptions()->with('plan')->latest()->first();
        $subscriptions = $user->subscriptions()->with('plan')->latest()->get();
        $downloads = $user->downloads()->latest()->limit(10)->get();
        $payments = $user->payments()->with('subscription.plan')->latest()->limit(10)->get();
        $invoices = $user->invoices()->latest()->limit(10)->get();
        $plans = Plan::query()->where('is_active', true)->orderBy('sort_order')->get();
        $activity = AdminActivityLog::query()->where('target_type', User::class)->where('target_id', $user->id)->latest()->limit(20)->get();
        $downloadCount = $user->downloads()->count();
        $lastDownloadAt = $user->downloads()->latest()->value('created_at');
        $activeTab = $request->string('tab')->toString();
        $activeTab = in_array($activeTab, ['activity', 'downloads', 'payments', 'subscriptions', 'invoices', 'logins'], true) ? $activeTab : 'activity';
        $dailyLimit = $subscription?->plan?->download_limit;
        $today = today();
        $usedToday = $user->downloads()
            ->where('created_at', '>=', $today)
            ->where('created_at', '<', $today->copy()->addDay())
            ->count();
        $usagePercent = $dailyLimit ? min(100, (int) round(($usedToday / $dailyLimit) * 100)) : 0;

        return view('admin.users.show', compact('user', 'subscription', 'subscriptions', 'invoices', 'activity', 'plans', 'downloads', 'payments', 'activeTab', 'dailyLimit', 'usedToday', 'usagePercent', 'downloadCount', 'lastDownloadAt'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'status' => ['required', 'in:active,suspended,banned'],
        ]);

        $emailChanged = $user->email !== $data['email'];
        $user->fill($data);
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        $user->save();
        $this->log($request, 'user.updated', $user, ['email_changed' => $emailChanged]);

        return back()->with('notice', $emailChanged ? 'User details saved. Email verification is required for the new address.' : 'User details saved.');
    }

    public function resendVerification(Request $request, User $user): RedirectResponse
    {
        if ($user->hasVerifiedEmail()) {
            return back()->with('notice', 'This user is already verified.');
        }

        try {
            $user->sendEmailVerificationNotification();
        } catch (\Throwable $exception) {
            report($exception);

            return back()->withErrors(['email' => 'The verification email could not be sent. Check the email configuration and try again.']);
        }

        $this->log($request, 'user.verification_resent', $user);

        return back()->with('notice', 'Verification email queued for '.$user->email.'.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        $data = $request->validate(['status' => ['required', 'in:active,suspended,banned'], 'reason' => ['nullable', 'string', 'max:1000'], 'restriction_type' => ['nullable', 'in:temporary,permanent'], 'expires_at' => ['nullable', 'date', 'after:now'], 'notify_user' => ['sometimes', 'boolean'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $this->applyStatus($request, $user, $data);

        return back()->with('notice', 'User status updated.');
    }

    public function manageSubscription(Request $request, User $user, CustomerSubscriptionService $subscriptions): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', 'in:upgrade,downgrade,grant,reactivate,cancel'], 'plan_id' => ['nullable', 'integer', 'exists:plans,id'], 'billing_cycle' => ['nullable', 'in:monthly,annual']]);
        if (in_array($data['action'], ['upgrade', 'downgrade', 'grant'], true)) {
            $plan = Plan::query()->whereKey($data['plan_id'] ?? 0)->where('is_active', true)->firstOrFail();
            $subscriptions->changePlan($user, $plan, $data['billing_cycle'] ?? 'monthly', $data['action'] === 'grant');
        } elseif ($data['action'] === 'cancel') {
            $subscriptions->cancelAtPeriodEnd($user);
        } else {
            $subscriptions->reactivate($user);
        }
        $this->log($request, 'user.subscription_'.$data['action'], $user, ['plan_id' => $data['plan_id'] ?? null]);

        return back()->with('notice', 'Subscription action completed.');
    }

    public function sendEmail(Request $request, User $user, EmailTemplateService $emails): RedirectResponse
    {
        $data = $request->validate(['subject' => ['required', 'string', 'max:180'], 'message' => ['required', 'string', 'max:5000']]);
        $log = $emails->queue('admin_user_message', $user->email, ['user_name' => $user->name, 'email_subject' => $data['subject'], 'message' => $data['message'], 'support_email' => config('mail.from.address')], 'Admin · customer message');
        if (! $log) {
            return back()->withErrors(['email' => 'Email could not be queued because SMTP is disabled or incomplete.']);
        }
        $this->log($request, 'user.email_sent', $user);

        return back()->with('notice', 'Email queued for '.$user->email.'.');
    }

    public function destroy(Request $request, User $user): RedirectResponse
    {
        abort_if($user->is_admin, 422, 'Administrator accounts cannot be deleted from this screen.');
        $id = $user->id;
        $user->delete();
        $this->log($request, 'user.deleted', null, ['user_id' => $id]);

        return redirect()->route('admin.users.index')->with('notice', 'User deleted.');
    }

    private function log(Request $request, string $action, ?User $target, array $metadata = []): void
    {
        AdminActivityLog::create(['admin_user_id' => $request->user('admin')->id, 'action' => $action, 'target_type' => $target ? User::class : null, 'target_id' => $target?->id, 'ip_address' => $request->ip(), 'metadata' => $metadata]);
    }

    /** @param array<string, mixed> $data */
    private function applyStatus(Request $request, User $user, array $data): void
    {
        $status = $data['status'];
        if ($status === 'active') {
            $previousStatus = $user->status;
            UserRestriction::query()->where('user_id', $user->id)->whereNull('lifted_at')->update(['lifted_at' => now()]);
            $user->update(['status' => 'active']);
            if ($previousStatus !== 'active') {
                app(EmailTemplateService::class)->queue('account_restored', $user->email, ['user_name' => $user->name, 'dashboard_url' => route('dashboard')], 'Account · restored');
            }
            $this->log($request, 'user.restored', $user, ['previous_status' => $previousStatus]);

            return;
        }
        UserRestriction::query()->where('user_id', $user->id)->whereNull('lifted_at')->update(['lifted_at' => now()]);
        UserRestriction::create(['user_id' => $user->id, 'admin_user_id' => $request->user('admin')->id, 'type' => $status, 'reason' => $data['reason'] ?? 'Administrative restriction', 'is_permanent' => ($data['restriction_type'] ?? 'permanent') === 'permanent', 'expires_at' => ($data['restriction_type'] ?? 'permanent') === 'temporary' ? ($data['expires_at'] ?? null) : null, 'notify_user' => $request->boolean('notify_user'), 'notes' => $data['notes'] ?? null]);
        $user->update(['status' => $status]);
        if ($request->boolean('notify_user')) {
            app(EmailTemplateService::class)->queue($status === 'banned' ? 'account_banned' : 'account_suspended', $user->email, ['user_name' => $user->name, 'support_email' => config('mail.from.address')], 'Account · '.$status);
        }
        $this->log($request, 'user.status_updated', $user, ['status' => $status, 'reason' => $data['reason'] ?? null, 'temporary' => ($data['restriction_type'] ?? 'permanent') === 'temporary']);
    }
}
