@php
    $customer = auth('web')->user();
    $subscription = $customer?->subscriptions()->with('plan')->whereIn('status', ['active', 'trialing'])->where(function ($query): void {
        $query->whereNull('current_period_end')->orWhere('current_period_end', '>', now());
    })->latest('id')->first();
    $plan = $subscription?->plan;
    $showUpgrade = ! $plan?->ad_free;
    $initials = collect(preg_split('/\s+/', trim((string) $customer?->name)) ?: [])->filter()->map(fn ($part) => strtoupper(substr($part, 0, 1)))->take(2)->implode('');
@endphp
@auth('web')
<div class="customer-profile-menu relative" x-data="{ profileMenu: false, focusIndex: -1 }" @click.outside="profileMenu = false; focusIndex = -1" @keydown.escape.window="profileMenu = false; focusIndex = -1">
    <button type="button" class="customer-profile-trigger public-navbar-profile inline-flex items-center gap-2" @click="profileMenu = !profileMenu; focusIndex = -1" @keydown.arrow-down.prevent="profileMenu = true; focusIndex = 0; $nextTick(() => $refs.profileItem0.focus())" :aria-expanded="profileMenu" aria-haspopup="menu">
        <span class="customer-profile-avatar" aria-hidden="true">{{ $initials ?: 'U' }}</span>
        <span class="customer-profile-name">{{ $customer->name }}</span>
        <i data-lucide="chevron-down" class="customer-profile-chevron h-4 w-4" :class="profileMenu ? 'is-open' : ''" aria-hidden="true"></i>
    </button>
    <div x-cloak x-show="profileMenu" x-transition:enter="profile-menu-enter" x-transition:enter-start="profile-menu-enter-start" x-transition:enter-end="profile-menu-enter-end" x-transition:leave="profile-menu-leave" x-transition:leave-start="profile-menu-leave-start" x-transition:leave-end="profile-menu-leave-end" class="customer-profile-dropdown" role="menu" aria-label="Customer account menu">
        <div class="customer-profile-summary"><span class="customer-profile-avatar customer-profile-avatar-large" aria-hidden="true">{{ $initials ?: 'U' }}</span><div class="min-w-0"><strong>{{ $customer->name }}</strong><span class="customer-profile-plan-tag {{ $plan?->ad_free ? 'customer-profile-plan-premium' : 'customer-profile-plan-free' }}">{{ $plan?->name ?? 'Free plan' }}</span></div></div>
        <div class="customer-profile-divider"></div>
        @php($menuItems = [['route' => 'dashboard', 'label' => 'My Dashboard', 'icon' => 'layout-dashboard'], ['route' => 'profile.edit', 'label' => 'My Profile', 'icon' => 'user-round'], ['route' => 'account.downloads', 'label' => 'Download History', 'icon' => 'history'], ['route' => 'account.subscription', 'label' => 'My Subscription', 'icon' => 'crown'], ['route' => 'profile.edit', 'label' => 'Account Settings', 'icon' => 'settings', 'fragment' => '#settings']])
        @foreach($menuItems as $index => $item)
            <a x-ref="profileItem{{ $index }}" href="{{ route($item['route']) }}{{ $item['fragment'] ?? '' }}" class="customer-profile-item" role="menuitem" @click="profileMenu = false" @keydown.arrow-down.prevent="focusIndex = Math.min(focusIndex + 1, {{ count($menuItems) - 1 }}); $refs['profileItem' + focusIndex]?.focus()" @keydown.arrow-up.prevent="focusIndex = Math.max(focusIndex - 1, 0); $refs['profileItem' + focusIndex]?.focus()" @keydown.escape.prevent="profileMenu = false"> <i data-lucide="{{ $item['icon'] }}" aria-hidden="true"></i><span>{{ $item['label'] }}</span></a>
        @endforeach
        @if($showUpgrade)<a href="{{ route('subscription.start', ['plan' => 'pro']) }}" class="customer-profile-item customer-profile-upgrade" role="menuitem" @click="profileMenu = false"><i data-lucide="crown" aria-hidden="true"></i><span>Upgrade to Premium</span><i data-lucide="arrow-up-right" class="customer-profile-trailing" aria-hidden="true"></i></a>@endif
        <div class="customer-profile-divider"></div>
        <form method="POST" action="{{ route('logout') }}" class="customer-profile-logout-form">@csrf<button type="submit" class="customer-profile-item customer-profile-logout" role="menuitem" @click="profileMenu = false"><i data-lucide="log-out" aria-hidden="true"></i><span>Sign out</span></button></form>
    </div>
</div>
@endauth
