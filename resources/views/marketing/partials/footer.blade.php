@php
    $footerEnabled = ($footerSettings['footer_enabled'] ?? '1') !== '0';
    $legacyFooterName = trim((string) ($footerSettings['footer_company_name'] ?? ''));
    $footerName = ($siteBranding['website_name_configured'] ?? false) || $legacyFooterName === '' || $legacyFooterName === 'VidDownloader'
        ? ($siteBranding['name'] ?? config('app.name', 'VidDownloader'))
        : $legacyFooterName;
    $footerLogo = $siteBranding['logo_url'] ?: ($footerSettings['footer_logo'] ?? '');
    $footerDescription = $footerSettings['footer_description'] ?? 'The fast, focused way to save videos from supported websites.';
    $footerYear = $footerSettings['footer_copyright_year'] ?? date('Y');
    $footerCopyright = $footerSettings['footer_copyright_text'] ?? 'All rights reserved.';
    $footerNewsletterEnabled = ($footerSettings['footer_newsletter_enabled'] ?? '1') !== '0';
    $footerBackground = $footerSettings['footer_background_color'] ?? '#101638';
    $footerTextColor = $footerSettings['footer_text_color'] ?? '#ffffff';
@endphp

@if($footerEnabled)
    <footer class="footer-shell text-white" style="--footer-bg: {{ $footerBackground }}; --footer-text: {{ $footerTextColor }};">
        <div class="section-shell grid gap-5 py-8 md:grid-cols-2 lg:grid-cols-[1.35fr_.9fr_.9fr_.9fr_1.2fr]">
            <div>
                <a href="{{ route('home') }}" class="flex items-center gap-2.5 font-semibold">
                    @if($footerLogo)
                        <img src="{{ $footerLogo }}" alt="{{ $footerName }} logo" class="footer-logo-image">
                    @else
                        <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none"><path d="M7 5.5v13l11-6.5L7 5.5Z" stroke="currentColor" stroke-width="2.2" stroke-linejoin="round"/></svg></span>
                    @endif
                    <span class="text-lg">{{ $footerName }}</span>
                </a>
                <p class="mt-3 max-w-[270px] text-sm leading-6 text-indigo-200">{{ $footerDescription }}</p>
                @if($footerSocials->isNotEmpty())
                    <div class="footer-brand-socials mt-5 flex items-center gap-3 text-white" aria-label="Social networks">
                        @foreach($footerSocials as $social)
                            <a href="{{ $social->url }}" @if($social->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif class="footer-social-item" aria-label="{{ $social->name }}"><x-brand-icon :name="$social->icon" /></a>
                        @endforeach
                    </div>
                @endif
            </div>

            @foreach($footerSections as $section)
                <div>
                    <h3 class="text-sm font-semibold">{{ $section->name }}</h3>
                    <div class="mt-3 grid gap-2 text-sm text-indigo-200">
                        @foreach($section->links as $link)
                            <a href="{{ $link->link_type === 'internal' ? url($link->url) : $link->url }}" @if($link->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif>{{ $link->label }}</a>
                        @endforeach
                    </div>
                </div>
            @endforeach

            @if($footerNewsletterEnabled)
                <div>
                    <h3 class="text-sm font-semibold">{{ $footerSettings['footer_newsletter_heading'] ?? 'Stay Updated' }}</h3>
                    <p class="mt-2 text-sm leading-5 text-indigo-200">{{ $footerSettings['footer_newsletter_description'] ?? 'Get the latest product notes and features.' }}</p>
                    <form action="{{ route('newsletter') }}" method="POST" class="mt-3 flex rounded-xl border border-white/20 bg-white/10 p-1">
                        @csrf
                        <input class="min-w-0 flex-1 bg-transparent px-3 text-sm text-white outline-none placeholder:text-indigo-300" type="email" name="email" placeholder="{{ $footerSettings['footer_newsletter_placeholder'] ?? 'Enter your email' }}" aria-label="Email address" required>
                        <button class="primary-button rounded-lg px-3 text-sm" type="submit">{{ $footerSettings['footer_newsletter_button'] ?? 'Subscribe' }}</button>
                    </form>
                    @if(session('newsletter_notice'))
                        <p class="mt-2 text-xs text-emerald-300">{{ session('newsletter_notice') }}</p>
                    @elseif($errors->has('email'))
                        <p class="mt-2 text-xs text-rose-300">{{ $footerSettings['footer_newsletter_error'] ?? 'We could not subscribe you right now. Please try again.' }}</p>
                    @endif
                </div>
            @endif
        </div>

        <div class="section-shell flex flex-col justify-between gap-3 border-t border-white/10 py-4 text-sm text-indigo-300 sm:flex-row sm:items-center">
            <span>© {{ $footerYear ?: date('Y') }} {{ $footerName }}. {{ $footerCopyright }}</span>
            @if($footerSocials->isNotEmpty())
                <div class="flex gap-3 text-white" aria-label="Social networks">
                    @foreach($footerSocials as $social)
                        <a href="{{ $social->url }}" @if($social->open_in_new_tab) target="_blank" rel="noopener noreferrer" @endif class="footer-social-item" aria-label="{{ $social->name }}"><x-brand-icon :name="$social->icon" /></a>
                    @endforeach
                </div>
            @endif
        </div>
    </footer>
@endif
