<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title ?? 'Admin · '.($siteBranding['name'] ?? config('app.name', 'VidDownloader')) }}</title>
    @if(!empty($siteBranding['favicon_url']))<link rel="icon" href="{{ $siteBranding['favicon_url'] }}">@endif
    @fonts
    <script>
        (() => {
            const key = 'viddownloader-admin-theme';
            const stored = localStorage.getItem(key);
            const mode = ['light', 'dark', 'system'].includes(stored) ? stored : 'system';
            const dark = mode === 'dark' || (mode === 'system' && window.matchMedia('(prefers-color-scheme: dark)').matches);
            document.documentElement.dataset.theme = mode;
            document.documentElement.dataset.resolvedTheme = dark ? 'dark' : 'light';
            document.documentElement.classList.toggle('dark', dark);
            document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
        })();
    </script>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="admin-body antialiased" x-data="adminShell()" :class="darkMode ? 'dark-mode' : ''" @keydown.escape.window="closeSidebar()">
<div class="admin-app">
    <aside class="admin-sidebar" :class="sidebarOpen ? 'is-open' : ''">
        <div class="admin-brand">
            <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-3">
                @if(!empty($siteBranding['logo_url']))<img src="{{ $siteBranding['logo_url'] }}" alt="{{ $siteBranding['name'] ?? 'Website' }} logo" class="admin-brand-image">@else<span class="admin-brand-mark"><i data-lucide="play" class="h-5 w-5 fill-current"></i></span>@endif
                <span><strong>{{ $siteBranding['name'] ?? config('app.name', 'VidDownloader') }}</strong><small>Admin Panel</small></span>
            </a>
        </div>
        <nav class="admin-nav" aria-label="Admin navigation">
            <a href="{{ route('admin.dashboard') }}" class="admin-nav-link {{ request()->routeIs('admin.dashboard') ? 'is-active' : '' }}"><i data-lucide="layout-dashboard"></i><span>Dashboard</span></a>
            <a href="{{ route('admin.downloads.index') }}" class="admin-nav-link {{ request()->routeIs('admin.downloads.*') ? 'is-active' : '' }}"><i data-lucide="download"></i><span>Downloads</span></a>
            <a href="{{ route('admin.download-experience.index') }}" class="admin-nav-link {{ request()->routeIs('admin.download-experience.*') ? 'is-active' : '' }}"><i data-lucide="sliders-horizontal"></i><span>Download Experience</span></a>
            <a href="{{ route('admin.advanced-media-tools.index') }}" class="admin-nav-link {{ request()->routeIs('admin.advanced-media-tools.*') ? 'is-active' : '' }}"><i data-lucide="wand-sparkles"></i><span>Advanced Media Tools</span></a>
            <a href="{{ route('admin.users.index') }}" class="admin-nav-link {{ request()->routeIs('admin.users.*') ? 'is-active' : '' }}"><i data-lucide="users"></i><span>Users</span></a>
            <a href="{{ route('admin.subscriptions.index') }}" class="admin-nav-link {{ request()->routeIs('admin.subscriptions.*', 'admin.plans.*') ? 'is-active' : '' }}"><i data-lucide="crown"></i><span>Subscriptions</span></a>
            <a href="{{ route('admin.payments.index') }}" class="admin-nav-link {{ request()->routeIs('admin.payments.*') ? 'is-active' : '' }}"><i data-lucide="credit-card"></i><span>Payments</span></a>
            <a href="{{ route('admin.invoices.index') }}" class="admin-nav-link {{ request()->routeIs('admin.invoices.*') ? 'is-active' : '' }}"><i data-lucide="file-text"></i><span>Invoices</span></a>
            <div class="admin-nav-label">Website</div>
            <a href="{{ route('admin.content.index') }}" class="admin-nav-link {{ request()->routeIs('admin.content.index', 'admin.content.articles*', 'admin.content.blog.*', 'admin.content.pricing*', 'admin.content.legal-pages*') ? 'is-active' : '' }}"><i data-lucide="panels-top-left"></i><span>CMS</span></a>
            <a href="{{ route('admin.content.footer') }}" class="admin-nav-link {{ request()->routeIs('admin.content.footer*') ? 'is-active' : '' }}"><i data-lucide="panel-bottom"></i><span>Footer</span></a>
            <a href="{{ route('admin.content.trusted-statistics') }}" class="admin-nav-link {{ request()->routeIs('admin.content.trusted-statistics*') ? 'is-active' : '' }}"><i data-lucide="chart-no-axes-combined"></i><span>Trusted Statistics</span></a>
            <a href="{{ route('admin.ratings.index') }}" class="admin-nav-link {{ request()->routeIs('admin.ratings.*') ? 'is-active' : '' }}"><i data-lucide="star"></i><span>Ratings &amp; Feedback</span></a>
            <a href="{{ route('admin.contact-inbox.index') }}" class="admin-nav-link {{ request()->routeIs('admin.contact-inbox.*') ? 'is-active' : '' }}"><i data-lucide="inbox"></i><span>Contact Inbox</span>@if($unreadContactMessages)<b class="admin-nav-count">{{ $unreadContactMessages > 99 ? '99+' : $unreadContactMessages }}</b>@endif</a>
            <a href="{{ route('admin.newsletter') }}" class="admin-nav-link {{ request()->routeIs('admin.newsletter*') ? 'is-active' : '' }}"><i data-lucide="mail"></i><span>Newsletter</span></a>
            <div class="admin-nav-label">Analytics</div>
            <a href="{{ route('admin.analytics') }}" class="admin-nav-link {{ request()->routeIs('admin.analytics') ? 'is-active' : '' }}"><i data-lucide="chart-no-axes-combined"></i><span>Reports</span></a>
            <a href="{{ route('admin.advertisements') }}" class="admin-nav-link {{ request()->routeIs('admin.advertisements*') ? 'is-active' : '' }}"><i data-lucide="megaphone"></i><span>Advertisements</span></a>
            <div class="admin-nav-label">System</div>
            <a href="{{ route('admin.notifications') }}" class="admin-nav-link {{ request()->routeIs('admin.notifications*') ? 'is-active' : '' }}"><i data-lucide="bell"></i><span>Notifications</span></a>
            <a href="{{ route('admin.staff') }}" class="admin-nav-link {{ request()->routeIs('admin.staff*') ? 'is-active' : '' }}"><i data-lucide="shield-check"></i><span>Admin &amp; Staff</span></a>
            <a href="{{ route('admin.activity') }}" class="admin-nav-link {{ request()->routeIs('admin.activity') ? 'is-active' : '' }}"><i data-lucide="history"></i><span>Activity Logs</span></a>
            <a href="{{ route('admin.settings.index') }}" class="admin-nav-link {{ request()->routeIs('admin.settings.*') ? 'is-active' : '' }}"><i data-lucide="settings"></i><span>Settings</span></a>
            <a href="{{ route('admin.settings.content-restrictions') }}" class="admin-nav-link {{ request()->routeIs('admin.settings.content-restrictions*') ? 'is-active' : '' }}"><i data-lucide="shield-alert"></i><span>Content Restrictions</span></a>
            <a href="{{ route('admin.settings.email') }}" class="admin-nav-link {{ request()->routeIs('admin.settings.email') || request()->routeIs('admin.content.email-templates*') ? 'is-active' : '' }}"><i data-lucide="mail-check"></i><span>Email System</span></a>
        </nav>
        <div class="admin-sidebar-card">
            <i data-lucide="sparkles" class="h-7 w-7 text-amber-300"></i>
            <strong>Platform control</strong>
            <p>Manage your platform.</p>
            <a href="{{ route('home') }}" target="_blank">View website <i data-lucide="arrow-up-right"></i></a>
        </div>
        <div class="admin-sidebar-footer">
            <span class="admin-avatar">{{ strtoupper(substr(auth('admin')->user()->name ?? 'A', 0, 1)) }}</span>
            <span class="min-w-0"><strong class="block truncate">{{ auth('admin')->user()->name ?? 'Administrator' }}</strong><small>{{ str_replace('_', ' ', ucfirst(auth('admin')->user()->admin_role ?? 'admin')) }}</small></span>
            <form method="POST" action="{{ route('admin.logout') }}" class="ml-auto">@csrf<button type="submit" aria-label="Sign out"><i data-lucide="log-out"></i></button></form>
        </div>
    </aside>
    <div class="admin-backdrop" x-show="sidebarOpen" x-transition.opacity @click="closeSidebar()" x-cloak></div>
    <div class="admin-main">
        <header class="admin-header">
            <button type="button" class="admin-menu-button" @click="toggleSidebar()" aria-label="Open admin navigation"><i data-lucide="menu"></i></button>
            <label class="admin-search"><i data-lucide="search"></i><input type="search" placeholder="Search users, downloads, payments..." aria-label="Search admin data"><kbd>⌘ K</kbd></label>
            <div class="admin-header-actions"><span class="admin-online"><i></i> System Online</span><button type="button" class="admin-icon-button" @click="toggleTheme()" :aria-label="darkMode ? 'Use light mode' : 'Use dark mode'"><i :data-lucide="darkMode ? 'sun' : 'moon'"></i></button><div class="relative" x-data="{ notificationsOpen: false }" @click.outside="notificationsOpen = false"><button type="button" class="admin-icon-button" aria-label="Notifications" @click="notificationsOpen = !notificationsOpen" :aria-expanded="notificationsOpen"><i data-lucide="bell"></i>@if($unreadAdminNotifications->count())<b>{{ $unreadAdminNotifications->count() }}</b>@endif</button><div x-cloak x-show="notificationsOpen" x-transition class="admin-notification-menu"><div class="flex items-center justify-between gap-3 border-b border-slate-100 px-4 py-3"><strong>Notifications</strong><form method="POST" action="{{ route('admin.notifications.read-all') }}">@csrf @method('PATCH')<button class="text-xs font-semibold text-blue-600" type="submit">Mark all read</button></form></div>@forelse($unreadAdminNotifications as $notification)<a href="{{ route('admin.notifications') }}" class="block border-b border-slate-50 px-4 py-3 hover:bg-slate-50"><strong class="block text-sm text-slate-900">{{ $notification->title }}</strong><span class="mt-1 block text-xs text-slate-500">{{ $notification->message }} · {{ $notification->created_at->diffForHumans() }}</span></a>@empty<div class="px-4 py-6 text-center text-sm text-slate-500">You’re all caught up.</div>@endforelse<a href="{{ route('admin.notifications') }}" class="block px-4 py-3 text-center text-xs font-semibold text-blue-600">View all notifications</a></div></div><div class="relative" x-data="{ profileOpen: false }" @click.outside="profileOpen = false"><button type="button" class="flex items-center gap-2" @click="profileOpen = !profileOpen" :aria-expanded="profileOpen"><span class="admin-header-avatar">{{ strtoupper(substr(auth('admin')->user()->name ?? 'A', 0, 1)) }}</span><strong class="hidden sm:block">{{ auth('admin')->user()->name ?? 'Admin' }}</strong><i data-lucide="chevron-down" class="hidden sm:block h-4 w-4"></i></button><div x-cloak x-show="profileOpen" x-transition class="admin-profile-menu"><a href="{{ route('admin.profile') }}">My Profile</a><a href="{{ route('admin.profile') }}#password">Change Password</a><a href="{{ route('admin.settings.index') }}">Account Settings</a><form method="POST" action="{{ route('admin.logout') }}">@csrf<button type="submit">Logout</button></form></div></div></div>
        </header>
        @php($isCmsWorkspace = request()->routeIs('admin.content.*', 'admin.ratings.*', 'admin.contact-inbox.*', 'admin.newsletter*', 'admin.advertisements*'))
        <main class="admin-content {{ $isCmsWorkspace ? 'admin-content-cms' : '' }} {{ request()->routeIs('admin.content.legal-pages*') ? 'admin-content-legal' : '' }}">
            <div class="toast-stack" x-data="toastStack()" x-init="boot()" aria-live="polite">
                @if(session('notice'))<div class="app-toast app-toast-success" x-data="{ open: true }" x-show="open" x-transition><i data-lucide="check-circle-2"></i><span>{{ session('notice') }}</span><button @click="open = false" aria-label="Dismiss"><i data-lucide="x"></i></button></div>@endif
                @if($errors->any())<div class="app-toast app-toast-danger" x-data="{ open: true }" x-show="open" x-transition><i data-lucide="triangle-alert"></i><span>{{ $errors->first() }}</span><button @click="open = false" aria-label="Dismiss"><i data-lucide="x"></i></button></div>@endif
            </div>
            @yield('content')
        </main>
    </div>
</div>
@stack('scripts')
</body>
</html>
