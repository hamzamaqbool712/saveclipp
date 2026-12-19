@extends('layouts.admin')

@section('content')
    @php
        $initials = collect(explode(' ', trim($user->name)))->filter()->map(fn ($part) => strtoupper(substr($part, 0, 1)))->take(2)->implode('');
        $plan = $subscription?->plan;
        $planName = $plan?->name ?: 'Free';
        $dailyLimitLabel = $dailyLimit ? number_format($dailyLimit).' per day' : 'Unlimited';
        $activityLabels = ['user.updated' => 'Account details updated', 'user.subscription_upgrade' => 'Subscription upgraded', 'user.subscription_downgrade' => 'Subscription downgraded', 'user.subscription_grant' => 'Complimentary access granted', 'user.subscription_cancel' => 'Subscription cancellation scheduled', 'user.subscription_reactivate' => 'Subscription reactivated', 'user.email_sent' => 'Email sent', 'user.status_updated' => 'Account restriction updated', 'user.restored' => 'Account reactivated', 'user.verification_resent' => 'Verification email resent'];
    @endphp
    <div class="admin-user-page" x-data="{ restrictionOpen: false, restrictionStatus: 'suspended', restrictionType: 'temporary', emailOpen: false, subscriptionOpen: false, subscriptionAction: 'upgrade' }">

    <div class="admin-detail-breadcrumbs">
        <a href="{{ route('admin.users.index') }}"><i data-lucide="users"></i> Users</a>
        <i data-lucide="chevron-right"></i>
        <span>{{ $user->name }}</span>
    </div>

    <div class="admin-page-heading admin-detail-heading">
        <div class="min-w-0">
            <p class="admin-eyebrow">User account</p>
            <h1>{{ $user->name }}</h1>
            <p>User details, subscription, downloads and activity.</p>
        </div>
        <div class="admin-detail-actions">
            <a href="{{ route('admin.users.index') }}" class="admin-secondary-button"><i data-lucide="arrow-left"></i> Back to users</a>
            @if(! $user->hasVerifiedEmail())
                <form method="POST" action="{{ route('admin.users.resend-verification', $user) }}">
                    @csrf
                    <button class="admin-secondary-button" type="submit"><i data-lucide="send"></i> Resend verification</button>
                </form>
            @endif
            <button class="admin-primary-button" type="submit" form="user-details-form"><i data-lucide="save"></i> Save changes</button>
            <div class="relative" x-data="{ open: false }" @click.outside="open = false"><button type="button" class="admin-secondary-button" @click="open = !open" :aria-expanded="open"><i data-lucide="sliders-horizontal"></i> Manage user <i data-lucide="chevron-down"></i></button><div x-cloak x-show="open" x-transition class="admin-user-action-menu"><a href="#user-details-form">Edit account</a><form method="POST" action="{{ route('admin.users.resend-verification', $user) }}">@csrf<button type="submit">Resend verification</button></form><a href="{{ route('admin.invoices.create', ['user_id' => $user->id]) }}">Generate invoice</a><button type="button" @click="subscriptionOpen = true; open = false">Manage subscription</button><button type="button" @click="emailOpen = true; open = false">Send email</button>@if($user->status === 'active')<button type="button" @click="restrictionStatus = 'suspended'; restrictionOpen = true; open = false">Suspend account</button><button type="button" @click="restrictionStatus = 'banned'; restrictionOpen = true; open = false">Ban account</button>@else<form method="POST" action="{{ route('admin.users.status', $user) }}">@csrf @method('PATCH')<input type="hidden" name="status" value="active"><button type="submit">Reactivate account</button></form>@endif<form method="POST" action="{{ route('admin.users.destroy', $user) }}" class="border-t border-slate-100 pt-1">@csrf @method('DELETE')<button class="text-rose-600" type="submit" data-confirm="Delete this customer account?">Delete account</button></form></div></div>
        </div>
    </div>

    <div class="user-summary-grid">
        <article class="admin-card user-profile-card">
            <div class="user-profile-main">
                <span class="user-profile-avatar">{{ $initials ?: 'U' }}</span>
                <div class="min-w-0">
                    <h2>{{ $user->name }}</h2>
                    <p class="user-email"><i data-lucide="mail"></i> <span>{{ $user->email }}</span></p>
                    <p class="user-joined"><i data-lucide="calendar-days"></i> Joined {{ $user->created_at?->format('F j, Y') ?: 'Unknown date' }}</p>
                </div>
                <span class="admin-status status-{{ $user->status }} user-summary-status">{{ ucfirst($user->status) }}</span>
            </div>
            <div class="user-summary-metrics">
                <div><i data-lucide="download"></i><strong>{{ number_format($downloadCount) }}</strong><span>Total downloads</span></div>
                <div><i data-lucide="crown"></i><strong>{{ $planName }}</strong><span>Current plan</span></div>
                <div class="is-warning"><i data-lucide="shield-check"></i><strong>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}</strong><span>Email status</span></div>
                <div><i data-lucide="clock-3"></i><strong>{{ $lastDownloadAt ? \Illuminate\Support\Carbon::parse($lastDownloadAt)->format('M j') : '—' }}</strong><span>Last active</span></div>
            </div>
        </article>

        <article class="admin-card user-subscription-card">
            <div class="admin-card-heading">
                <h2><i data-lucide="crown"></i> Subscription details</h2>
                <span class="admin-pill pill-purple">{{ $planName }} plan</span>
            </div>
            <dl class="user-subscription-list">
                <div><dt>Plan</dt><dd>{{ $planName }}</dd></div>
                <div><dt>Status</dt><dd><span class="admin-status status-{{ $subscription?->status ?: 'active' }}">{{ ucfirst($subscription?->status ?: 'active') }}</span></dd></div>
                <div><dt>Started at</dt><dd>{{ $subscription?->current_period_start?->format('F j, Y') ?: ($subscription?->created_at?->format('F j, Y') ?: 'Not available') }}</dd></div>
                <div><dt>Renews at</dt><dd>{{ $subscription?->current_period_end?->format('F j, Y') ?: 'Not scheduled' }}</dd></div>
                <div><dt>Download limit</dt><dd>{{ $dailyLimitLabel }}</dd></div>
                <div class="user-usage-row"><dt>Used today</dt><dd><strong>{{ $usedToday }}{{ $dailyLimit ? ' / '.$dailyLimit : '' }}</strong><span class="user-progress"><i style="width: {{ $usagePercent }}%"></i></span></dd></div>
            </dl>
            <div id="manage-subscription" class="user-subscription-actions"><h3>Subscription management</h3><p class="user-subscription-note">Current plan and usage are shown above. Use the action drawer for provider-aware changes.</p><button type="button" class="admin-secondary-button" @click="subscriptionOpen = true">Open subscription actions <i data-lucide="arrow-right"></i></button></div>
        </article>
    </div>

    <div class="user-content-grid">
        <article class="admin-card user-account-card">
            <div class="admin-card-heading">
                <div>
                    <h2><i data-lucide="user-round-cog"></i> Account details</h2>
                    <p>Edit profile information and account status.</p>
                </div>
                <span class="admin-pill {{ $user->hasVerifiedEmail() ? 'pill-green' : 'pill-red' }}">{{ $user->hasVerifiedEmail() ? 'Verified email' : 'Unverified email' }}</span>
            </div>
            <form id="user-details-form" method="POST" action="{{ route('admin.users.update', $user) }}" class="user-details-form">
                @csrf
                @method('PUT')
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Full name</span><input name="name" value="{{ old('name', $user->name) }}" required></label>
                    <label class="admin-field"><span>Email address</span><input type="email" name="email" value="{{ old('email', $user->email) }}" required></label>
                    <label class="admin-field"><span>Verification status</span><input value="{{ $user->hasVerifiedEmail() ? 'Verified' : 'Unverified' }}" readonly aria-readonly="true"></label>
                    <label class="admin-field"><span>Account status</span><select name="status" required><option value="active" @selected(old('status', $user->status) === 'active')>Active</option><option value="suspended" @selected(old('status', $user->status) === 'suspended')>Suspended</option><option value="banned" @selected(old('status', $user->status) === 'banned')>Banned</option></select></label>
                </div>
                <div class="user-verification-note"><i data-lucide="info"></i><span>Email verification is read-only. Use “Resend verification” to send a fresh signed link.</span></div>
            </form>
        </article>

        <article class="admin-card user-history-card">
            <nav class="user-detail-tabs" aria-label="User detail sections">
                @foreach(['activity' => 'Activity', 'downloads' => 'Downloads', 'payments' => 'Payments', 'subscriptions' => 'Subscription history', 'invoices' => 'Invoices', 'logins' => 'Login history'] as $tab => $label)
                    <a href="{{ route('admin.users.show', ['user' => $user, 'tab' => $tab]) }}" class="{{ $activeTab === $tab ? 'is-active' : '' }}"><i data-lucide="{{ ['activity' => 'activity', 'downloads' => 'download', 'payments' => 'credit-card', 'subscriptions' => 'refresh-cw', 'invoices' => 'file-text', 'logins' => 'lock-keyhole'][$tab] }}"></i>{{ $label }}</a>
                @endforeach
            </nav>

            @if($activeTab === 'activity')
                <div class="user-activity-list">
                    <div class="user-activity-item"><span class="admin-mini-icon tone-purple"><i data-lucide="user-plus"></i></span><div><strong>Account created</strong><small>User registered in {{ $siteBranding['name'] ?? 'VidDownloader' }}.</small></div><time>{{ $user->created_at?->format('M j, Y H:i') }}</time></div>
                    @foreach($activity as $entry)<div class="user-activity-item"><span class="admin-mini-icon tone-blue"><i data-lucide="shield-check"></i></span><div><strong>{{ $activityLabels[$entry->action] ?? str_replace(['.', '_'], [' · ', ' '], ucfirst($entry->action)) }}</strong><small>{{ $entry->metadata['reason'] ?? 'Administrative activity' }}</small></div><time>{{ $entry->created_at?->format('M j, Y H:i') }}</time></div>@endforeach
                    @foreach($downloads->take(4) as $download)
                        <div class="user-activity-item"><span class="admin-mini-icon tone-blue"><i data-lucide="download"></i></span><div><strong>Video downloaded</strong><small>{{ $download->source_platform ?: 'Supported source' }} · {{ strtoupper($download->format ?: '—') }} · {{ $download->title ?: 'Untitled video' }}</small></div><time>{{ $download->created_at?->format('M j, Y H:i') }}</time></div>
                    @endforeach
                </div>
            @elseif($activeTab === 'downloads')
                <div class="user-tab-table-wrap">@include('admin.users.partials.downloads-table', ['downloads' => $downloads])</div>
            @elseif($activeTab === 'payments')
                <div class="user-tab-table-wrap">@include('admin.users.partials.payments-table', ['payments' => $payments])</div>
            @elseif($activeTab === 'subscriptions')
                <div class="user-tab-table-wrap"><table class="admin-table user-history-table"><thead><tr><th>Plan</th><th>Status</th><th>Billing</th><th>Period end</th></tr></thead><tbody>@forelse($subscriptions as $item)<tr><td><strong>{{ $item->plan?->name ?: 'Unknown plan' }}</strong></td><td><span class="admin-status status-{{ $item->status }}">{{ ucfirst($item->status) }}</span></td><td>{{ ucfirst($item->billing_cycle ?: 'monthly') }}</td><td>{{ $item->current_period_end?->format('M j, Y') ?: 'Not scheduled' }}</td></tr>@empty<tr><td colspan="4"><div class="admin-empty-state"><i data-lucide="crown"></i><p>No subscription history.</p></div></td></tr>@endforelse</tbody></table></div>
            @elseif($activeTab === 'invoices')
                <div class="user-tab-table-wrap"><table class="admin-table user-history-table"><thead><tr><th>Invoice</th><th>Amount</th><th>Status</th><th>Issue date</th><th></th></tr></thead><tbody>@forelse($invoices as $invoice)<tr><td><strong>{{ $invoice->invoice_number }}</strong></td><td>{{ strtoupper($invoice->currency) }} {{ number_format((float) $invoice->total, 2) }}</td><td><span class="admin-status status-{{ $invoice->status }}">{{ ucfirst($invoice->status) }}</span></td><td>{{ $invoice->issue_date?->format('M j, Y') ?: 'Draft' }}</td><td><a class="admin-table-action" href="{{ route('admin.invoices.show', $invoice) }}" aria-label="View invoice"><i data-lucide="eye"></i></a></td></tr>@empty<tr><td colspan="5"><div class="admin-empty-state"><i data-lucide="file-text"></i><p>No invoices for this customer.</p></div></td></tr>@endforelse</tbody></table></div>
            @else
                <div class="admin-empty-state user-login-empty"><i data-lucide="lock-keyhole"></i><p>Login history is not available for this account yet.</p></div>
            @endif
        </article>
    </div>

    <article class="admin-card user-recent-card">
        <div class="admin-card-heading"><div><h2><i data-lucide="download"></i> Recent downloads</h2><p>Latest download records associated with this user.</p></div><a href="{{ route('admin.downloads.index', ['q' => $user->email]) }}">View all <i data-lucide="arrow-up-right"></i></a></div>
        <div class="user-tab-table-wrap">@include('admin.users.partials.downloads-table', ['downloads' => $downloads, 'compact' => true])</div>
    </article>
    <div x-cloak x-show="emailOpen" x-transition class="admin-modal-backdrop" @click.self="emailOpen = false"><div class="admin-modal-card"><div class="admin-card-heading"><div><h2>Send email</h2><p>Send a templated message to {{ $user->email }}.</p></div><button type="button" class="admin-table-action" data-admin-modal-close @click="emailOpen = false"><i data-lucide="x"></i></button></div><form method="POST" action="{{ route('admin.users.email', $user) }}" class="admin-form-grid">@csrf<label class="admin-field sm:col-span-2"><span>Recipient</span><input value="{{ $user->email }}" readonly></label><label class="admin-field sm:col-span-2"><span>Subject</span><input name="subject" value="Message from {{ $siteBranding['name'] ?? 'VidDownloader' }}" required maxlength="180"></label><label class="admin-field sm:col-span-2"><span>Message</span><textarea name="message" rows="7" required maxlength="5000"></textarea></label><div class="admin-settings-submit sm:col-span-2"><button type="button" class="admin-secondary-button" data-admin-modal-close @click="emailOpen = false">Cancel</button><button class="admin-primary-button" type="submit">Queue email <i data-lucide="send"></i></button></div></form></div></div>
    <div x-cloak x-show="subscriptionOpen" x-transition class="admin-modal-backdrop" @click.self="subscriptionOpen = false"><div class="admin-modal-card"><div class="admin-card-heading"><div><h2>Manage subscription</h2><p>Current plan: <strong>{{ $planName }}</strong>. Paid changes remain Stripe-backed; complimentary access is recorded separately.</p></div><button type="button" class="admin-table-action" data-admin-modal-close @click="subscriptionOpen = false"><i data-lucide="x"></i></button></div><form method="POST" action="{{ route('admin.users.subscription', $user) }}" class="admin-form-grid">@csrf<label class="admin-field"><span>Plan</span><span class="admin-select-wrap"><select name="plan_id" class="admin-select" required>@foreach($plans as $availablePlan)<option value="{{ $availablePlan->id }}" @selected($availablePlan->id === $plan?->id)>{{ $availablePlan->name }} · {{ number_format((float) $availablePlan->monthly_price, 2) }}/mo</option>@endforeach</select><i data-lucide="chevron-down"></i></span></label><label class="admin-field"><span>Action</span><span class="admin-select-wrap"><select name="action" class="admin-select" x-model="subscriptionAction"><option value="upgrade">Upgrade / assign plan</option><option value="downgrade">Downgrade / assign plan</option><option value="grant">Grant complimentary access</option><option value="cancel">Cancel at period end</option><option value="reactivate">Reactivate</option></select><i data-lucide="chevron-down"></i></span></label><label class="admin-field" x-show="['upgrade', 'downgrade', 'grant'].includes(subscriptionAction)"><span>Billing cycle</span><span class="admin-select-wrap"><select name="billing_cycle" class="admin-select"><option value="monthly">Monthly</option><option value="annual">Annual</option></select><i data-lucide="chevron-down"></i></span></label><div class="admin-settings-submit sm:col-span-2"><button type="button" class="admin-secondary-button" data-admin-modal-close @click="subscriptionOpen = false">Cancel</button><button class="admin-primary-button" type="submit">Apply action</button></div></form></div></div>
    <div x-cloak x-show="restrictionOpen" x-transition class="admin-modal-backdrop" @click.self="restrictionOpen = false"><div class="admin-modal-card"><div class="admin-card-heading"><div><h2>Restrict account</h2><p>Access is blocked server-side and the action is recorded.</p></div><button type="button" class="admin-table-action" data-admin-modal-close @click="restrictionOpen = false"><i data-lucide="x"></i></button></div><form method="POST" action="{{ route('admin.users.status', $user) }}" class="admin-form-grid">@csrf @method('PATCH')<input type="hidden" name="status" :value="restrictionStatus"><label class="admin-field sm:col-span-2"><span>Reason</span><textarea name="reason" rows="3" required></textarea></label><label class="admin-field"><span>Restriction</span><span class="admin-select-wrap"><select name="restriction_type" class="admin-select" x-model="restrictionType"><option value="temporary">Temporary</option><option value="permanent">Permanent</option></select><i data-lucide="chevron-down"></i></span></label><label class="admin-field" x-show="restrictionType === 'temporary'"><span>Expiry date and time</span><input type="datetime-local" name="expires_at" :required="restrictionType === 'temporary'"></label><label class="admin-toggle sm:col-span-2"><input type="checkbox" name="notify_user" value="1" checked><span></span><b>Notify customer by email</b></label><label class="admin-field sm:col-span-2"><span>Internal notes</span><textarea name="notes" rows="2"></textarea></label><div class="admin-settings-submit sm:col-span-2"><button type="button" class="admin-secondary-button" data-admin-modal-close @click="restrictionOpen = false">Cancel</button><button class="admin-danger-button" type="submit">Apply restriction</button></div></form></div></div>
    </div>
@endsection
