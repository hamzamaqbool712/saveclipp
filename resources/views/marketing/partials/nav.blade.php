@php($navTools = ($advancedTools ?? collect())->filter(fn ($tool) => $tool->is_enabled ?? true)->values())

<header class="site-nav public-navbar" x-data="{ toolsOpen: false, mobileMenu: false }" @keydown.escape.window="toolsOpen = false; mobileMenu = false">
    <div class="public-navbar-shell">
        <a href="{{ route('home') }}" class="site-nav-brand public-navbar-brand" aria-label="{{ $siteBranding['name'] ?? 'VidDownloader' }} home">
            @if(!empty($siteBranding['logo_url']))
                <img src="{{ $siteBranding['logo_url'] }}" alt="{{ $siteBranding['name'] ?? 'Website' }} logo" class="site-logo-image">
            @else
                <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" aria-hidden="true"><path d="M7 5.5v13l11-6.5L7 5.5Z" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"/></svg></span>
            @endif
            <span>{{ $siteBranding['name'] ?? 'VidDownloader' }}</span>
        </a>

        <nav class="site-nav-links public-navbar-links" aria-label="Primary navigation">
            <a class="nav-link {{ request()->routeIs('home') ? 'is-active' : '' }}" href="{{ route('home') }}">Home</a>
            <a class="nav-link {{ request()->routeIs('supported-sites') ? 'is-active' : '' }}" href="{{ route('supported-sites') }}">Platforms</a>
            <div class="public-navbar-menu-anchor">
                <button type="button" class="nav-link public-navbar-trigger {{ request()->routeIs('advanced-media.tools.*') ? 'is-active' : '' }}" @mouseenter="toolsOpen = true" @focus="toolsOpen = true" :aria-expanded="toolsOpen" aria-haspopup="true">
                    <span>Tools</span><i data-lucide="chevron-down" class="nav-chevron" :class="toolsOpen ? 'is-open' : ''" aria-hidden="true"></i>
                </button>
                <div x-cloak x-show="toolsOpen" x-transition:enter="nav-menu-enter" x-transition:enter-start="nav-menu-enter-start" x-transition:enter-end="nav-menu-enter-end" x-transition:leave="nav-menu-leave" x-transition:leave-start="nav-menu-leave-start" x-transition:leave-end="nav-menu-leave-end" @mouseenter="toolsOpen = true" @mouseleave="toolsOpen = false" @click.outside="toolsOpen = false" class="site-nav-tools-menu public-tools-menu">
                    <div class="public-tools-heading"><strong>Explore media tools</strong><a href="{{ route('advanced-media.tools.index') }}" @click="toolsOpen = false">Explore all tools <span aria-hidden="true">→</span></a></div>
                    <div class="public-tools-columns">
                        @foreach($navTools->groupBy('category')->take(3) as $category => $tools)
                            <section class="public-tools-column">
                                <h3><i data-lucide="{{ $category === 'audio' ? 'headphones' : ($category === 'conversion' ? 'refresh-cw' : 'video') }}" aria-hidden="true"></i>{{ ucfirst($category ?: 'Media') }}</h3>
                                @foreach($tools as $tool)
                                    <a href="{{ route('advanced-media.tools.show', $tool->slug) }}" @click="toolsOpen = false"><i data-lucide="{{ $tool->icon ?: 'wand-sparkles' }}" aria-hidden="true"></i><span>{{ $tool->name }}</span></a>
                                @endforeach
                            </section>
                        @endforeach
                    </div>
                </div>
            </div>
            <a class="nav-link {{ request()->routeIs('features') ? 'is-active' : '' }}" href="{{ route('features') }}">Features</a>
            <a class="nav-link {{ request()->routeIs('pricing') ? 'is-active' : '' }}" href="{{ route('pricing') }}">Pricing</a>
            <a class="nav-link {{ request()->routeIs('blog*') ? 'is-active' : '' }}" href="{{ route('blog') }}">Blog</a>
        </nav>

        <div class="public-navbar-actions">
            <label class="sr-only" for="marketing-locale">Language</label>
            <select id="marketing-locale" data-searchable="true" data-search-placeholder="Search languages" data-menu-width="270" class="marketing-preference-select" onchange="if(this.value) window.location.href=this.value" aria-label="Language">
                <option value="">{{ strtoupper($currentLocale) }}</option>
                @foreach($availableLocales as $locale => $nativeName)<option value="{{ route('preferences.locale', $locale) }}">{{ strtoupper($locale) }} · {{ $nativeName }}</option>@endforeach
            </select>
            <label class="sr-only" for="marketing-currency">Currency</label>
            <select id="marketing-currency" data-searchable="true" data-search-placeholder="Search currencies" data-menu-width="340" class="marketing-preference-select" onchange="if(this.value) window.location.href=this.value" aria-label="Currency">
                <option value="">{{ $currentCurrency }}</option>
                @foreach($availableCurrencies as $currency)<option value="{{ route('preferences.currency', $currency['code']) }}">{{ $currency['code'] }} · {{ $currency['symbol'] }} · {{ $currency['name'] }}</option>@endforeach
            </select>
            <button type="button" class="public-navbar-icon-button" @click="toggleTheme()" :aria-pressed="darkMode" aria-label="Toggle theme"><span x-text="darkMode ? '☀' : '☾'">☾</span></button>
            @guest
                <a href="{{ route('login') }}" class="public-navbar-profile public-navbar-login">Login</a>
            @else
                <x-customer-profile-menu />
            @endguest
            <a href="{{ $navCta['url'] ?? route('pricing') }}" class="public-navbar-premium"><i data-lucide="crown" aria-hidden="true"></i><span>{{ $navCta['label'] ?? 'Get Premium' }}</span></a>
        </div>

        <button type="button" class="public-navbar-mobile-toggle" @click="mobileMenu = !mobileMenu" :aria-expanded="mobileMenu" aria-controls="mobile-navigation" aria-label="Toggle menu"><span x-text="mobileMenu ? '×' : '☰'">☰</span></button>
    </div>

    <div id="mobile-navigation" x-cloak x-show="mobileMenu" x-transition.opacity class="public-navbar-mobile">
        <nav class="public-navbar-mobile-links" aria-label="Mobile navigation">
            <a @click="mobileMenu = false" href="{{ route('home') }}">Home</a>
            <a @click="mobileMenu = false" href="{{ route('supported-sites') }}">Platforms</a>
            <a @click="mobileMenu = false" href="{{ route('advanced-media.tools.index') }}">Tools</a>
            <a @click="mobileMenu = false" href="{{ route('features') }}">Features</a>
            <a @click="mobileMenu = false" href="{{ route('pricing') }}">Pricing</a>
            @foreach($navTools as $tool)<a class="public-navbar-mobile-tool" @click="mobileMenu = false" href="{{ route('advanced-media.tools.show', $tool->slug) }}"><i data-lucide="{{ $tool->icon ?: 'wand-sparkles' }}" aria-hidden="true"></i>{{ $tool->name }}</a>@endforeach
            <a @click="mobileMenu = false" href="{{ route('blog') }}">Blog</a>
            <div class="public-navbar-mobile-preferences">
                <select data-searchable="true" data-search-placeholder="Search languages" data-menu-width="270" class="marketing-preference-select" onchange="if(this.value) window.location.href=this.value" aria-label="Language"><option value="">{{ strtoupper($currentLocale) }}</option>@foreach($availableLocales as $locale => $nativeName)<option value="{{ route('preferences.locale', $locale) }}">{{ strtoupper($locale) }} · {{ $nativeName }}</option>@endforeach</select>
                <select data-searchable="true" data-search-placeholder="Search currencies" data-menu-width="340" class="marketing-preference-select" onchange="if(this.value) window.location.href=this.value" aria-label="Currency"><option value="">{{ $currentCurrency }}</option>@foreach($availableCurrencies as $currency)<option value="{{ route('preferences.currency', $currency['code']) }}">{{ $currency['code'] }} · {{ $currency['symbol'] }} · {{ $currency['name'] }}</option>@endforeach</select>
            </div>
            <button type="button" class="public-navbar-mobile-theme" @click="toggleTheme()"><span x-text="darkMode ? '☀' : '☾'">☾</span> Toggle theme</button>
            @guest<a @click="mobileMenu = false" href="{{ route('login') }}" class="public-navbar-mobile-action">Login</a>@else<a @click="mobileMenu = false" href="{{ route('dashboard') }}" class="public-navbar-mobile-action">Dashboard</a>@endguest
            <a @click="mobileMenu = false" href="{{ $navCta['url'] ?? route('pricing') }}" class="public-navbar-mobile-premium">{{ $navCta['label'] ?? 'Get Premium' }}</a>
        </nav>
    </div>
</header>
