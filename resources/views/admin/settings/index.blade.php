@extends('layouts.admin')

@section('content')
<div class="admin-page-heading">
    <div><p class="admin-eyebrow">System</p><h1>Settings</h1><p>Configure the operational values used by the downloader and public website.</p></div>
</div>

<div class="admin-settings-layout" data-settings-workspace data-settings-current="{{ $section }}">
    <aside class="admin-settings-nav" aria-label="Settings sections">
        @foreach($sections as $key => $label)
            @php($target = $key === 'providers' ? 'engine' : ($key === 'platforms' ? 'platforms' : $key))
            <a href="{{ route('admin.settings.index', ['section' => $target]) }}{{ $key === 'providers' ? '#providers' : '' }}" data-settings-section="{{ $key }}" class="{{ $section === $key ? 'is-active' : '' }}"><i data-lucide="{{ $sectionIcons[$key] }}"></i><span>{{ $label }}</span></a>
        @endforeach
    </aside>

    <div class="admin-settings-main">
        <form method="POST" action="{{ route('admin.settings.section.update', 'general') }}" class="admin-settings-form" data-settings-panel="general">
            @csrf @method('PUT')
            <section id="general" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="settings"></i> General</h2><p>Identity, URL and regional defaults used throughout the platform.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Website name</span><input name="website_name" value="{{ $settings['website_name'] ?? ($siteBranding['name'] ?? 'VidDownloader') }}" required></label>
                    <label class="admin-field"><span>Brand tagline</span><input name="brand_tagline" value="{{ $settings['brand_tagline'] ?? '' }}" placeholder="All-in-one media toolkit"></label>
                    <label class="admin-field"><span>Website slug</span><input name="website_slug" value="{{ $settings['website_slug'] ?? '' }}" placeholder="saveclipp"></label>
                    <label class="admin-field"><span>Marketing headline</span><input name="marketing_headline" value="{{ $settings['marketing_headline'] ?? '' }}" placeholder="Download videos in seconds"></label>
                    <label class="admin-field sm:col-span-2"><span>Brand description</span><textarea name="brand_description" rows="2" placeholder="Describe your website brand.">{{ $settings['brand_description'] ?? '' }}</textarea></label>
                    <label class="admin-field"><span>Website URL</span><input type="url" name="website_url" value="{{ $settings['website_url'] ?? '' }}" placeholder="https://example.com"></label>
                    <label class="admin-field"><span>Contact email</span><input type="email" name="contact_email" value="{{ $settings['contact_email'] ?? '' }}"></label>
                    <label class="admin-field"><span>Default language</span><select name="locale_default" class="admin-select">@foreach(config('locales.available', []) as $locale => $nativeName)<option value="{{ $locale }}" @selected(($settings['locale_default'] ?? config('locales.default', 'en')) === $locale)>{{ strtoupper($locale) }} · {{ $nativeName }}</option>@endforeach</select></label>
                    <label class="admin-field"><span>Default currency</span><select name="currency_default" class="admin-select">@foreach(config('currencies.available', []) as $currency)<option value="{{ $currency['code'] }}" @selected(($settings['currency_default'] ?? 'USD') === $currency['code'])>{{ $currency['code'] }} · {{ $currency['symbol'] }} · {{ $currency['name'] }}</option>@endforeach</select></label>
                    <label class="admin-field"><span>Timezone</span><select name="timezone" class="admin-select"><option value="UTC" @selected(($settings['timezone'] ?? 'UTC') === 'UTC')>UTC</option><option value="Asia/Karachi" @selected(($settings['timezone'] ?? '') === 'Asia/Karachi')>Asia/Karachi</option><option value="America/New_York" @selected(($settings['timezone'] ?? '') === 'America/New_York')>America/New_York</option></select></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save general settings <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'branding') }}" class="admin-settings-form" data-settings-panel="branding" enctype="multipart/form-data">
            @csrf @method('PUT')
            <section id="branding" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="palette"></i> Website &amp; Branding</h2><p>Set the identity visitors see on the public website, including uploaded assets and brand colors.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Website logo</span><input type="file" name="website_logo" accept=".png,.jpg,.jpeg,.webp,.svg"><small>PNG, JPG, WEBP or SVG · 2 MB maximum.</small></label>
                    <label class="admin-field"><span>Favicon</span><input type="file" name="favicon" accept=".png,.jpg,.jpeg,.webp,.ico,.svg"><small>PNG, ICO or SVG · 1 MB maximum.</small></label>
                    <label class="admin-field"><span>Logo URL or stored asset</span><input name="website_logo_url" value="{{ $settings['website_logo_url'] ?? '' }}" placeholder="/storage/branding/logo.svg"></label>
                    <label class="admin-field"><span>Favicon URL or stored asset</span><input name="favicon_url" value="{{ $settings['favicon_url'] ?? '' }}" placeholder="/storage/branding/favicon.ico"></label>
                    <label class="admin-field"><span>Primary color</span><input type="color" name="primary_color" value="{{ $settings['primary_color'] ?? '#7c3aed' }}" required></label>
                    <label class="admin-field"><span>Secondary color</span><input type="color" name="secondary_color" value="{{ $settings['secondary_color'] ?? '#101638' }}" required></label>
                    <label class="admin-field"><span>Accent color</span><input type="color" name="accent_color" value="{{ $settings['accent_color'] ?? '#a855f7' }}" required></label>
                </div>
                <div class="admin-branding-preview">
                    @if(!empty($settings['website_logo_url']))<img src="{{ $settings['website_logo_url'] }}" alt="Current website logo">@else<span class="brand-mark"><i data-lucide="play"></i></span>@endif
                    <strong>{{ $settings['website_name'] ?? ($siteBranding['name'] ?? 'VidDownloader') }}</strong>
                    <small>Live public header preview</small>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save branding <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'downloader') }}" class="admin-settings-form" data-settings-panel="downloader">
            @csrf @method('PUT')
            <section id="downloader" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="download-cloud"></i> Downloader</h2><p>Public download defaults and server-side request limits.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Default format</span><select name="default_format" class="admin-select"><option value="mp4" @selected(($settings['default_format'] ?? 'mp4') === 'mp4')>MP4 Video</option><option value="mp3" @selected(($settings['default_format'] ?? '') === 'mp3')>MP3 Audio</option><option value="webm" @selected(($settings['default_format'] ?? '') === 'webm')>WebM Video</option></select></label>
                    <label class="admin-field"><span>Free downloads per day</span><input type="number" name="free_download_limit" min="0" value="{{ $settings['free_download_limit'] ?? 5 }}" required></label>
                    <label class="admin-field"><span>Processing timeout (seconds)</span><input type="number" name="processing_timeout" min="1" value="{{ $settings['processing_timeout'] ?? 25 }}" required></label>
                    <label class="admin-field"><span>Maximum concurrent downloads</span><input type="number" name="max_concurrent_downloads" min="1" max="100" value="{{ $settings['max_concurrent_downloads'] ?? 2 }}" required></label>
                    <label class="admin-toggle"><input type="checkbox" name="allow_guest_downloads" value="1" @checked(($settings['allow_guest_downloads'] ?? '1') === '1')><span></span><b>Allow guest downloads</b></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save downloader settings <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <section id="download-engine" class="admin-card admin-settings-card" data-settings-panel="engine">
            <div class="admin-card-heading">
                <div><h2><i data-lucide="cpu"></i> SaveClipp Engine</h2><p>Connect the self-hosted processing worker through a private server-to-server API.</p></div>
                <span class="admin-status {{ $engine['enabled'] && $engine['url'] && $engine['secret'] ? 'status-active' : 'status-suspended' }}">{{ $engine['enabled'] && $engine['url'] && $engine['secret'] ? 'Configured' : 'Not configured' }}</span>
            </div>
            @if($engineHealth)
                <div class="admin-kpi-grid admin-kpi-grid-four mb-5">
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-blue"><i data-lucide="activity"></i></span><div><p>Connection</p><strong>{{ ucfirst($engineHealth['status'] ?? 'unknown') }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-purple"><i data-lucide="layers-3"></i></span><div><p>Active downloads</p><strong>{{ number_format((int) ($engineHealth['active_downloads'] ?? 0)) }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-amber"><i data-lucide="list-ordered"></i></span><div><p>Queued</p><strong>{{ number_format((int) ($engineHealth['queued_downloads'] ?? 0)) }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-green"><i data-lucide="hard-drive"></i></span><div><p>Storage</p><strong>{{ number_format(((int) ($engineHealth['storage_used_bytes'] ?? 0)) / 1048576, 1) }} MB</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-blue"><i data-lucide="cpu"></i></span><div><p>CPU</p><strong>{{ $engineHealth['cpu_percent'] !== null ? number_format((float) $engineHealth['cpu_percent'], 1).'%' : 'Unavailable' }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-purple"><i data-lucide="memory-stick"></i></span><div><p>Memory</p><strong>{{ $engineHealth['memory_percent'] !== null ? number_format((float) $engineHealth['memory_percent'], 1).'%' : 'Unavailable' }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-red"><i data-lucide="circle-x"></i></span><div><p>Failed</p><strong>{{ number_format((int) ($engineHealth['failed_downloads'] ?? 0)) }}</strong></div></article>
                    <article class="admin-kpi-card"><span class="admin-kpi-icon tone-amber"><i data-lucide="package-check"></i></span><div><p>Engine / FFmpeg</p><strong>{{ $engineHealth['version'] ?? '—' }} / {{ $engineHealth['ffmpeg_version'] ?? '—' }}</strong></div></article>
                </div>
            @endif
            <form method="POST" action="{{ route('admin.settings.download-engine.update') }}" class="admin-settings-form">
                @csrf @method('PUT')
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Engine mode</span><select name="engine_mode" class="admin-select"><option value="free" @selected($engine['mode'] === 'free')>Free — self-hosted</option><option value="paid" @selected($engine['mode'] === 'paid')>Paid — external API</option><option value="hybrid" @selected($engine['mode'] === 'hybrid')>Hybrid — free with paid fallback</option></select></label>
                    <label class="admin-field"><span>Free engine execution</span><select name="engine_execution_method" class="admin-select"><option value="fastapi" @selected($engine['execution_method'] === 'fastapi')>FastAPI private service</option><option value="local" @selected($engine['execution_method'] === 'local')>Local yt-dlp executable</option></select></label>
                    <label class="admin-field"><span>Default paid provider</span><select name="engine_default_provider_id" class="admin-select"><option value="">No paid provider</option>@foreach($providers as $provider)<option value="{{ $provider->id }}" @selected($engine['default_provider_id'] === $provider->id)>{{ $provider->name }}{{ $provider->is_enabled ? '' : ' (disabled)' }}</option>@endforeach</select></label>
                    <label class="admin-toggle"><input type="checkbox" name="engine_hybrid_fallback_enabled" value="1" @checked($engine['hybrid_fallback_enabled'])><span></span><b>Allow paid fallback in hybrid mode</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="engine_enabled" value="1" @checked($engine['enabled'])><span></span><b>Enable download engine</b></label>
                    <label class="admin-field"><span>Engine API URL</span><input type="url" name="engine_url" value="{{ $engine['url'] }}" placeholder="http://saveclipp-engine:8090" @required($engine['enabled'])></label>
                    <label class="admin-field"><span>Engine API secret</span><input type="password" name="engine_secret" placeholder="{{ $engine['masked_secret'] ?: 'Enter a long random secret' }}" autocomplete="new-password"><small>Leave blank to keep the encrypted secret.</small></label>
                    <label class="admin-field"><span>Maximum file size (MB)</span><input type="number" name="engine_max_file_size" min="1" max="10240" value="{{ $engine['max_file_size'] }}" required></label>
                    <label class="admin-field"><span>Maximum video duration (seconds)</span><input type="number" name="engine_max_duration" min="1" max="86400" value="{{ $engine['max_duration'] }}" required></label>
                    <label class="admin-field"><span>Download timeout (seconds)</span><input type="number" name="engine_timeout" min="30" max="3600" value="{{ $engine['timeout'] }}" required></label>
                    <label class="admin-field"><span>Concurrent workers</span><input type="number" name="engine_workers" min="1" max="32" value="{{ $engine['workers'] }}" required></label>
                    <label class="admin-field"><span>Retry limit</span><input type="number" name="engine_retry_limit" min="0" max="10" value="{{ $engine['retry_limit'] }}" required></label>
                    <label class="admin-field"><span>File expiration (minutes)</span><input type="number" name="engine_file_expiration" min="5" max="10080" value="{{ $engine['file_expiration'] }}" required></label>
                    <label class="admin-field"><span>Automatic cleanup interval (minutes)</span><input type="number" name="engine_cleanup_interval" min="5" max="1440" value="{{ $engine['cleanup_interval'] }}" required></label>
                </div>
                <div class="admin-settings-submit flex flex-wrap gap-3">
                    <button class="admin-primary-button" type="submit">Save engine settings <i data-lucide="save"></i></button>
                </div>
            </form>
            <form method="POST" action="{{ route('admin.settings.download-engine.test') }}" class="admin-settings-submit">
                @csrf
                <button class="admin-secondary-button" type="submit">Test connection <i data-lucide="activity"></i></button>
            </form>
            <section id="providers" class="admin-card admin-detail-card mt-5">
                <div class="admin-card-heading"><div><h2><i data-lucide="plug-zap"></i> API Providers</h2><p>Optional encrypted connectors for compatible external REST providers. Free Engine does not require one.</p></div></div>
                <form method="POST" action="{{ route('admin.settings.download-engine.providers.store') }}" class="admin-form-grid">
                    @csrf
                    <label class="admin-field"><span>Provider name</span><input name="name" required placeholder="Example Provider"></label>
                    <label class="admin-field"><span>Provider type</span><select name="provider_type" class="admin-select"><option value="custom_rest">Custom REST</option><option value="rapidapi_compatible">RapidAPI-compatible</option></select></label>
                    <label class="admin-field"><span>HTTPS base URL</span><input type="url" name="base_url" required placeholder="https://api.example.com"></label>
                    <label class="admin-field"><span>Authentication</span><select name="auth_method" class="admin-select"><option value="bearer">Bearer token</option><option value="api_key_header">API key header</option><option value="rapidapi">RapidAPI headers</option><option value="none">None</option></select></label>
                    <label class="admin-field"><span>API key</span><input type="password" name="api_key" autocomplete="new-password"></label>
                    <label class="admin-field"><span>API secret</span><input type="password" name="api_secret" autocomplete="new-password"></label>
                    <label class="admin-field"><span>API host (RapidAPI only)</span><input name="api_host" placeholder="provider-host.p.rapidapi.com"></label>
                    <label class="admin-field"><span>Analysis endpoint</span><input name="analysis_endpoint" placeholder="/analyze"></label>
                    <label class="admin-field"><span>Download endpoint</span><input name="download_endpoint" placeholder="/download"></label>
                    <label class="admin-field"><span>HTTP method</span><select name="http_method" class="admin-select"><option>POST</option><option>GET</option></select></label>
                    <label class="admin-field"><span>Timeout seconds</span><input type="number" name="timeout_seconds" value="60" min="5" max="300" required></label>
                    <label class="admin-field"><span>Priority</span><input type="number" name="priority" value="100" min="0" max="10000" required></label>
                    <label class="admin-field"><span>Daily request limit</span><input type="number" name="daily_request_limit" min="1" placeholder="Optional"></label>
                    <label class="admin-field"><span>Monthly request limit</span><input type="number" name="monthly_request_limit" min="1" placeholder="Optional"></label>
                    <label class="admin-field"><span>Estimated cost per request</span><input type="number" step="0.000001" name="estimated_cost_per_request" value="0" min="0" required></label>
                    <label class="admin-field"><span>Monthly spending limit</span><input type="number" step="0.01" name="monthly_spending_limit" min="0" placeholder="Optional"></label>
                    <label class="admin-field sm:col-span-2"><span>Request mapping JSON</span><textarea name="request_mapping" rows="2" placeholder='{"url":"url","format_id":"format_id"}'></textarea></label>
                    <label class="admin-field sm:col-span-2"><span>Response mapping JSON</span><textarea name="response_mapping" rows="2" placeholder='{"title":"data.title","download_url":"data.url"}'></textarea></label>
                    <label class="admin-field sm:col-span-2"><span>Additional request headers JSON</span><textarea name="request_headers" rows="2" placeholder='{"Accept":"application/json"}'></textarea></label>
                    <label class="admin-field sm:col-span-2"><span>Supported platforms (comma separated)</span><input name="supported_platforms" placeholder="youtube.com,vimeo.com"></label>
                    <div class="admin-settings-submit sm:col-span-2"><button class="admin-primary-button" type="submit">Add provider <i data-lucide="plus"></i></button></div>
                </form>
                <div class="admin-table-wrap mt-5"><table class="admin-table"><thead><tr><th>Provider</th><th>Type</th><th>Status</th><th>Usage this month</th><th>Actions</th></tr></thead><tbody>
                    @forelse($providers as $provider)
                        <tr><td><strong>{{ $provider->name }}</strong><small>{{ $provider->base_url }}</small></td><td>{{ $provider->provider_type === 'rapidapi_compatible' ? 'RapidAPI-compatible' : 'Custom REST' }}</td><td><span class="admin-status {{ $provider->is_enabled ? 'status-active' : 'status-suspended' }}">{{ $provider->is_enabled ? 'Enabled' : 'Disabled' }}</span><small>{{ ucfirst(str_replace('_', ' ', $provider->health_status)) }}</small></td><td>{{ $providerUsage[$provider->id]['requests'] ?? 0 }} requests · ${{ number_format($providerUsage[$provider->id]['estimated_cost'] ?? 0, 4) }} est.</td><td><span class="admin-table-actions"><form method="POST" action="{{ route('admin.settings.download-engine.providers.toggle', $provider) }}">@csrf @method('PATCH')<button class="admin-table-action" type="submit" aria-label="Toggle {{ $provider->name }}"><i data-lucide="power"></i></button></form><form method="POST" action="{{ route('admin.settings.download-engine.providers.test', $provider) }}">@csrf<button class="admin-table-action" type="submit" aria-label="Test {{ $provider->name }}"><i data-lucide="activity"></i></button></form><form method="POST" action="{{ route('admin.settings.download-engine.providers.destroy', $provider) }}" onsubmit="return confirm('Delete this provider?')">@csrf @method('DELETE')<button class="admin-table-action text-rose-600" type="submit" aria-label="Delete {{ $provider->name }}"><i data-lucide="trash-2"></i></button></form></span></td></tr>
                        <tr><td colspan="5"><details class="admin-provider-editor"><summary><span><i data-lucide="pencil"></i> Edit {{ $provider->name }}</span><small>Credentials remain masked; leave them blank to keep the saved values.</small></summary><form method="POST" action="{{ route('admin.settings.download-engine.providers.update', $provider) }}" class="admin-form-grid mt-4">@csrf @method('PUT')<label class="admin-field"><span>Provider name</span><input name="name" value="{{ $provider->name }}" required></label><label class="admin-field"><span>Provider type</span><select name="provider_type" class="admin-select"><option value="custom_rest" @selected($provider->provider_type === 'custom_rest')>Custom REST</option><option value="rapidapi_compatible" @selected($provider->provider_type === 'rapidapi_compatible')>RapidAPI-compatible</option></select></label><label class="admin-field"><span>HTTPS base URL</span><input type="url" name="base_url" value="{{ $provider->base_url }}" required></label><label class="admin-field"><span>Authentication</span><select name="auth_method" class="admin-select"><option value="bearer" @selected($provider->auth_method === 'bearer')>Bearer token</option><option value="api_key_header" @selected($provider->auth_method === 'api_key_header')>API key header</option><option value="rapidapi" @selected($provider->auth_method === 'rapidapi')>RapidAPI headers</option><option value="none" @selected($provider->auth_method === 'none')>None</option></select></label><label class="admin-field"><span>Replace API key</span><input type="password" name="api_key" placeholder="Leave unchanged" autocomplete="new-password"></label><label class="admin-field"><span>Replace API secret</span><input type="password" name="api_secret" placeholder="Leave unchanged" autocomplete="new-password"></label><label class="admin-field"><span>API host</span><input name="api_host" value="{{ $provider->api_host }}"></label><label class="admin-field"><span>Analysis endpoint</span><input name="analysis_endpoint" value="{{ $provider->analysis_endpoint }}"></label><label class="admin-field"><span>Download endpoint</span><input name="download_endpoint" value="{{ $provider->download_endpoint }}"></label><label class="admin-field"><span>HTTP method</span><select name="http_method" class="admin-select"><option @selected($provider->http_method === 'POST')>POST</option><option @selected($provider->http_method === 'GET')>GET</option></select></label><label class="admin-field"><span>Timeout seconds</span><input type="number" name="timeout_seconds" value="{{ $provider->timeout_seconds }}" min="5" max="300" required></label><label class="admin-field"><span>Retry limit</span><input type="number" name="retry_limit" value="{{ $provider->retry_limit }}" min="0" max="5" required></label><label class="admin-field"><span>Priority</span><input type="number" name="priority" value="{{ $provider->priority }}" min="0" max="10000" required></label><label class="admin-field"><span>Daily request limit</span><input type="number" name="daily_request_limit" value="{{ $provider->daily_request_limit }}" min="1"></label><label class="admin-field"><span>Monthly request limit</span><input type="number" name="monthly_request_limit" value="{{ $provider->monthly_request_limit }}" min="1"></label><label class="admin-field"><span>Estimated cost per request</span><input type="number" step="0.000001" name="estimated_cost_per_request" value="{{ $provider->estimated_cost_per_request }}" min="0" required></label><label class="admin-field"><span>Monthly spending limit</span><input type="number" step="0.01" name="monthly_spending_limit" value="{{ $provider->monthly_spending_limit }}" min="0"></label><label class="admin-field sm:col-span-2"><span>Request mapping JSON</span><textarea name="request_mapping" rows="2">{{ $provider->request_mapping ? json_encode($provider->request_mapping, JSON_PRETTY_PRINT) : '' }}</textarea></label><label class="admin-field sm:col-span-2"><span>Response mapping JSON</span><textarea name="response_mapping" rows="2">{{ $provider->response_mapping ? json_encode($provider->response_mapping, JSON_PRETTY_PRINT) : '' }}</textarea></label><label class="admin-field sm:col-span-2"><span>Additional request headers JSON</span><textarea name="request_headers" rows="2" placeholder="Saved headers are never displayed."></textarea></label><label class="admin-field sm:col-span-2"><span>Supported platforms</span><input name="supported_platforms" value="{{ implode(',', $provider->supported_platforms ?? []) }}"></label><div class="admin-settings-submit sm:col-span-2"><button class="admin-primary-button" type="submit">Save provider changes <i data-lucide="save"></i></button></div></form></details></td></tr>
                    @empty
                        <tr><td colspan="5"><div class="admin-empty-state"><i data-lucide="plug-zap"></i><p>No paid providers configured. Free Engine is ready to use.</p></div></td></tr>
                    @endforelse
                </tbody></table></div>
            </section>
        </section>

        <form method="POST" action="{{ route('admin.settings.section.update', 'monetization') }}" class="admin-settings-form" data-settings-panel="monetization">
            @csrf @method('PUT')
            <section id="monetization" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="megaphone"></i> Monetization</h2><p>Advertisement visibility and publisher slots for eligible plans.</p></div></div>
                <div class="flex flex-wrap items-center gap-5"><label class="admin-toggle"><input type="checkbox" name="ads_enabled" value="1" @checked(($settings['ads_enabled'] ?? '1') === '1')><span></span><b>Enable advertisements for eligible plans</b></label><label class="admin-field min-w-[220px] flex-1"><span>Advertisement mode</span><select name="ads_mode" class="admin-select"><option value="disabled" @selected(($settings['ads_mode'] ?? '') === 'disabled')>Disabled</option><option value="dummy" @selected(($settings['ads_mode'] ?? '') === 'dummy')>Dummy Preview</option><option value="live" @selected(($settings['ads_mode'] ?? '') === 'live' || empty($settings['ads_mode']))>Live Ads</option></select></label></div>
                <div class="admin-form-grid mt-5">
                    <label class="admin-field"><span>Ad network</span><input name="ad_network" value="{{ $settings['ad_network'] ?? '' }}" placeholder="Google AdSense, Carbon Ads…"></label>
                    <label class="admin-field"><span>Header slot ID</span><input name="ad_header_code" value="{{ $settings['ad_header_code'] ?? '' }}"></label>
                    <label class="admin-field"><span>Footer slot ID</span><input name="ad_footer_code" value="{{ $settings['ad_footer_code'] ?? '' }}"></label>
                </div>
            </section>
            <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save monetization <i data-lucide="save"></i></button></div>
        </form>

        @include('admin.settings.partials.platforms')

        <section id="stripe" class="admin-card admin-settings-card stripe-settings-card" data-settings-panel="stripe">
            <div class="admin-card-heading"><div><h2><i data-lucide="credit-card"></i> Stripe Payment Gateway</h2><p>Encrypted credentials, verified webhooks and server-side payment confirmation.</p></div><span class="admin-status {{ ($stripe['enabled'] ?? false) ? 'status-active' : 'status-suspended' }}">{{ ($stripe['enabled'] ?? false) ? 'Enabled' : 'Disabled' }}</span></div>
            <form method="POST" action="{{ route('admin.settings.stripe.update') }}" class="stripe-settings-form">
                @csrf @method('PUT')
                <div class="stripe-settings-grid">
                    <label class="admin-toggle"><input type="checkbox" name="stripe_enabled" value="1" @checked($stripe['enabled'] ?? false)><span></span><b>Enable Stripe</b></label>
                    <fieldset class="stripe-mode"><legend>Mode</legend><label><input type="radio" name="stripe_mode" value="test" @checked(($stripe['mode'] ?? 'test') === 'test')> Test Mode</label><label><input type="radio" name="stripe_mode" value="live" @checked(($stripe['mode'] ?? 'test') === 'live')> Live Mode</label></fieldset>
                    <label class="admin-field"><span>Publishable Key</span><input name="stripe_publishable_key" value="{{ $stripe['publishable_key'] ?? '' }}" placeholder="pk_test_..."></label>
                    <label class="admin-field"><span>Secret Key</span><input name="stripe_secret_key" type="password" placeholder="{{ $stripe['secret_key_masked'] ?? 'sk_test_...' }}" autocomplete="new-password"></label>
                    <label class="admin-field"><span>Webhook Signing Secret</span><input name="stripe_webhook_secret" type="password" placeholder="{{ $stripe['webhook_secret_masked'] ?? 'whsec_...' }}" autocomplete="new-password"></label>
                    <label class="admin-field"><span>Currency</span><select name="stripe_currency" class="admin-select"><option value="usd" @selected(($stripe['currency'] ?? 'usd') === 'usd')>USD (United States Dollar)</option><option value="eur" @selected(($stripe['currency'] ?? '') === 'eur')>EUR (Euro)</option><option value="gbp" @selected(($stripe['currency'] ?? '') === 'gbp')>GBP (Pound Sterling)</option></select></label>
                </div>
                <div class="stripe-webhook"><div><strong>Webhook Endpoint</strong><code id="stripe-webhook-url">{{ route('stripe.webhook') }}</code></div><button type="button" class="admin-secondary-button" data-copy-target="stripe-webhook-url"><i data-lucide="copy"></i> Copy URL</button></div>
                <div class="stripe-actions"><button class="admin-primary-button" type="submit">Save Stripe Configuration <i data-lucide="save"></i></button></div>
            </form>
            <form method="POST" action="{{ route('admin.settings.stripe.test') }}" class="stripe-test-form">@csrf<button class="admin-secondary-button" type="submit">Test Stripe Connection <i data-lucide="activity"></i></button></form>
        </section>
        <form method="POST" action="{{ route('admin.settings.invoices.update') }}" class="admin-settings-form" enctype="multipart/form-data">
            @csrf @method('PUT')
            <section id="invoices" class="admin-card admin-settings-card" data-settings-panel="invoices">
                <div class="admin-card-heading"><div><h2><i data-lucide="file-text"></i> Invoice settings</h2><p>Company details and defaults used for server-generated invoices.</p></div></div>
                <div class="admin-form-grid">
                    <div class="admin-settings-subcard sm:col-span-2"><h3>Invoice branding</h3><p>Private assets are stored outside the public disk and are only used by authorised invoice generation.</p></div>
                    <label class="admin-field"><span>Company logo</span><input type="file" name="invoice_company_logo" accept=".png,.jpg,.jpeg,.webp,.svg"><small>PNG, JPG, WEBP or sanitised SVG · 2 MB.</small></label>
                    <label class="admin-field"><span>PDF letterhead / template</span><input type="file" name="invoice_pdf_template" accept="application/pdf"><small>Optional PDF background · 10 MB.</small></label>
                    <label class="admin-field"><span>Signature image</span><input type="file" name="invoice_signature_image" accept=".png,.jpg,.jpeg,.webp"></label>
                    <label class="admin-field"><span>Company stamp</span><input type="file" name="invoice_company_stamp" accept=".png,.jpg,.jpeg,.webp"></label>
                    <label class="admin-toggle"><input type="checkbox" name="invoice_auto_generate" value="1" @checked(($settings['invoice_auto_generate'] ?? '1') === '1')><span></span><b>Generate invoices automatically</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="invoice_auto_email" value="1" @checked(($settings['invoice_auto_email'] ?? '1') === '1')><span></span><b>Email issued invoices automatically</b></label>
                    <label class="admin-field"><span>Invoice number prefix</span><input name="invoice_number_prefix" value="{{ $settings['invoice_number_prefix'] ?? 'INV-' }}" required></label>
                    <label class="admin-field"><span>Next invoice number</span><input type="number" name="invoice_next_number" value="{{ $settings['invoice_next_number'] ?? 1001 }}" min="1" required></label>
                    <label class="admin-field"><span>Legal company name</span><input name="invoice_company_legal_name" value="{{ $settings['invoice_company_legal_name'] ?? '' }}"></label>
                    <label class="admin-field"><span>Trading name</span><input name="invoice_company_trading_name" value="{{ $settings['invoice_company_trading_name'] ?? '' }}"></label>
                    <label class="admin-field"><span>Billing email</span><input type="email" name="invoice_billing_email" value="{{ $settings['invoice_billing_email'] ?? '' }}"></label>
                    <label class="admin-field"><span>Telephone</span><input name="invoice_company_telephone" value="{{ $settings['invoice_company_telephone'] ?? '' }}"></label>
                    <label class="admin-field"><span>Website URL</span><input type="url" name="invoice_company_website" value="{{ $settings['invoice_company_website'] ?? '' }}"></label>
                    <label class="admin-field sm:col-span-2"><span>Registered address</span><textarea name="invoice_company_address" rows="2">{{ $settings['invoice_company_address'] ?? '' }}</textarea></label>
                    <label class="admin-field"><span>Registration number</span><input name="invoice_registration_number" value="{{ $settings['invoice_registration_number'] ?? '' }}"></label>
                    <label class="admin-field"><span>Tax registration number</span><input name="invoice_tax_registration_number" value="{{ $settings['invoice_tax_registration_number'] ?? '' }}"></label>
                    <label class="admin-field"><span>Default currency</span><input name="invoice_default_currency" value="{{ $settings['invoice_default_currency'] ?? 'USD' }}" maxlength="3" required></label>
                    <label class="admin-field"><span>Default tax rate (%)</span><input type="number" step="0.001" name="invoice_default_tax_rate" value="{{ $settings['invoice_default_tax_rate'] ?? 0 }}" min="0" max="100" required></label>
                    <label class="admin-field"><span>Payment terms</span><input name="invoice_default_payment_terms" value="{{ $settings['invoice_default_payment_terms'] ?? 'Due on receipt' }}" required></label>
                    <label class="admin-field"><span>Date format</span><select name="invoice_date_format" class="admin-select"><option value="M j, Y" @selected(($settings['invoice_date_format'] ?? 'M j, Y') === 'M j, Y')>Jan 1, 2026</option><option value="d/m/Y" @selected(($settings['invoice_date_format'] ?? '') === 'd/m/Y')>01/01/2026</option><option value="Y-m-d" @selected(($settings['invoice_date_format'] ?? '') === 'Y-m-d')>2026-01-01</option></select></label>
                    <label class="admin-field"><span>Accent colour</span><input type="color" name="invoice_accent_color" value="{{ $settings['invoice_accent_color'] ?? '#5b45d8' }}" required></label>
                    <label class="admin-field sm:col-span-2"><span>Payment instructions</span><textarea name="invoice_payment_instructions" rows="2">{{ $settings['invoice_payment_instructions'] ?? '' }}</textarea></label>
                    <label class="admin-field sm:col-span-2"><span>Footer notes</span><textarea name="invoice_footer_notes" rows="2">{{ $settings['invoice_footer_notes'] ?? '' }}</textarea></label>
                </div>
                <div class="invoice-settings-preview"><div><h3>Live invoice preview</h3><p>Sample data only — actual customer and payment data is rendered when an invoice is generated.</p></div><article><strong>{{ $settings['invoice_company_trading_name'] ?? $settings['invoice_company_legal_name'] ?? ($settings['website_name'] ?? ($siteBranding['name'] ?? 'VidDownloader')) }}</strong><h4>INVOICE</h4><p>{{ $settings['invoice_number_prefix'] ?? 'INV-' }}{{ $settings['invoice_next_number'] ?? '1001' }} · Sample customer</p><hr><b>BILL TO</b><p>Sample Customer<br>customer@example.com</p><div class="invoice-preview-total"><span>Pro subscription</span><strong>{{ $settings['invoice_default_currency'] ?? 'USD' }} 4.99</strong></div><hr><div class="invoice-preview-total"><b>Total</b><strong>{{ $settings['invoice_default_currency'] ?? 'USD' }} 4.99</strong></div></article></div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save invoice settings <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <section id="restrictions" class="admin-card admin-settings-card" data-settings-panel="restrictions">
            <div class="admin-card-heading"><div><h2><i data-lucide="shield-alert"></i> Content Restrictions</h2><p>These controls are checked server-side before analysis and download jobs are created.</p></div><span class="admin-status {{ $restrictionSettings->enabled ? 'status-active' : 'status-suspended' }}">{{ $restrictionSettings->enabled ? 'Enabled' : 'Disabled' }}</span></div>
            <form method="POST" action="{{ route('admin.settings.content-restrictions.update') }}" class="admin-settings-form">
                @csrf @method('PUT')
                <div class="admin-form-grid">
                    @foreach([['enabled','Enable restrictions'],['block_adult','Block adult content'],['block_explicit','Block explicit content'],['block_age_restricted','Block age-restricted videos'],['block_private','Block private videos'],['block_prohibited_websites','Block prohibited websites'],['block_prohibited_urls','Block prohibited URLs'],['block_unsupported','Block unsupported websites'],['block_keywords','Block restricted keywords'],['block_drm','Block DRM content'],['block_live_streams','Block live streams'],['block_playlists','Block playlist downloads']] as [$key, $label])
                        <label class="admin-toggle"><input type="checkbox" name="{{ $key }}" value="1" @checked($restrictionSettings->{$key})><span></span><b>{{ $label }}</b></label>
                    @endforeach
                    <label class="admin-field"><span>Activity period (days)</span><input type="number" name="activity_period_days" min="1" max="3650" value="{{ $restrictionSettings->activity_period_days }}" required></label>
                    <label class="admin-field"><span>Unclassifiable policy</span><select name="unclassifiable_policy" class="admin-select"><option value="allow" @selected($restrictionSettings->unclassifiable_policy === 'allow')>Allow</option><option value="block" @selected($restrictionSettings->unclassifiable_policy === 'block')>Block</option></select></label>
                    <label class="admin-field"><span>Moderation provider</span><input name="moderation_provider" value="{{ $restrictionSettings->moderation_provider }}"></label>
                </div>
                <div class="admin-settings-submit flex flex-wrap gap-3"><button class="admin-primary-button" type="submit">Save restrictions <i data-lucide="save"></i></button><a class="admin-secondary-button" href="{{ route('admin.settings.content-restrictions') }}">Manage blocked domains, URLs and keywords <i data-lucide="arrow-up-right"></i></a></div>
            </form>
        </section>

        <section id="email" class="admin-card admin-settings-card" data-settings-panel="email">
            <div class="admin-card-heading"><div><h2><i data-lucide="mail"></i> Email &amp; SMTP</h2><p>SMTP credentials are encrypted at rest and never rendered back into the form.</p></div><span class="admin-status {{ $emailReady ? 'status-active' : 'status-suspended' }}">{{ $emailReady ? 'Ready' : 'Not ready' }}</span></div>
            <form method="POST" action="{{ route('admin.settings.email.update') }}" class="admin-settings-form">
                @csrf @method('PUT')
                <div class="admin-form-grid">
                    <label class="admin-toggle"><input type="checkbox" name="email_enabled" value="1" @checked($emailSettings['enabled'])><span></span><b>Enable SMTP delivery</b></label>
                    <label class="admin-field"><span>Provider</span><input name="email_smtp_provider" value="{{ $emailSettings['provider'] }}" required></label>
                    <label class="admin-field"><span>SMTP host</span><input name="email_smtp_host" value="{{ $emailSettings['host'] }}" placeholder="smtp.example.com"></label>
                    <label class="admin-field"><span>SMTP port</span><input type="number" name="email_smtp_port" value="{{ $emailSettings['port'] }}" min="1" max="65535" required></label>
                    <label class="admin-field"><span>Encryption</span><select name="email_smtp_encryption" class="admin-select"><option value="tls" @selected($emailSettings['encryption'] === 'tls')>TLS</option><option value="ssl" @selected($emailSettings['encryption'] === 'ssl')>SSL</option><option value="none" @selected($emailSettings['encryption'] === 'none')>None</option></select></label>
                    <label class="admin-field"><span>SMTP username</span><input name="email_smtp_username" value="{{ $emailSettings['username'] }}"></label>
                    <label class="admin-field"><span>SMTP password</span><input type="password" name="email_smtp_password" placeholder="Leave blank to keep saved password" autocomplete="new-password"></label>
                    <label class="admin-field"><span>From name</span><input name="email_from_name" value="{{ $emailSettings['from_name'] }}" required></label>
                    <label class="admin-field"><span>From address</span><input type="email" name="email_from_address" value="{{ $emailSettings['from_address'] }}"></label>
                    <label class="admin-field"><span>Reply-to address</span><input type="email" name="email_reply_to" value="{{ $emailSettings['reply_to'] }}"></label>
                    <label class="admin-field"><span>Connection timeout (seconds)</span><input type="number" name="email_timeout" value="{{ $emailSettings['timeout'] }}" min="1" max="120" required></label>
                </div>
                <div class="admin-settings-submit flex flex-wrap gap-3"><button class="admin-primary-button" type="submit">Save SMTP settings <i data-lucide="save"></i></button><a class="admin-secondary-button" href="{{ route('admin.settings.email') }}">Open email templates and logs <i data-lucide="arrow-up-right"></i></a></div>
            </form>
            <form method="POST" action="{{ route('admin.settings.email.test-connection') }}" class="admin-settings-submit mt-3">@csrf<button class="admin-secondary-button" type="submit">Test SMTP connection <i data-lucide="activity"></i></button></form>
        </section>

        <form method="POST" action="{{ route('admin.settings.section.update', 'seo') }}" class="admin-settings-form" data-settings-panel="seo" enctype="multipart/form-data" x-data="{ seoTab: 'general' }">
            @csrf @method('PUT')
            <section id="seo" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="chart-no-axes-combined"></i> SEO &amp; Analytics</h2><p>Control the public page metadata and optional analytics identifiers.</p></div></div>
                <div class="settings-tabs" role="tablist"><button type="button" :class="seoTab === 'general' ? 'is-active' : ''" @click="seoTab = 'general'">General SEO</button><button type="button" :class="seoTab === 'social' ? 'is-active' : ''" @click="seoTab = 'social'">Social sharing</button><button type="button" :class="seoTab === 'analytics' ? 'is-active' : ''" @click="seoTab = 'analytics'">Analytics</button><button type="button" :class="seoTab === 'indexing' ? 'is-active' : ''" @click="seoTab = 'indexing'">Indexing</button></div>
                <div class="admin-form-grid" x-show="seoTab === 'general'">
                    <label class="admin-field"><span>Default site title</span><input name="seo_site_title" value="{{ $settings['seo_site_title'] ?? (($siteBranding['name'] ?? 'VidDownloader').' — Download videos in seconds') }}" required></label>
                    <label class="admin-field"><span>Canonical URL</span><input type="url" name="seo_canonical_url" value="{{ $settings['seo_canonical_url'] ?? '' }}"></label>
                    <label class="admin-field sm:col-span-2"><span>Meta description</span><textarea name="seo_meta_description" rows="3" required>{{ $settings['seo_meta_description'] ?? (($siteBranding['name'] ?? 'VidDownloader').' — save videos from supported websites in seconds.') }}</textarea></label>
                    <label class="admin-field sm:col-span-2"><span>Keywords</span><input name="seo_keywords" value="{{ $settings['seo_keywords'] ?? '' }}" placeholder="video downloader, save videos"></label>
                    <label class="admin-field"><span>Open Graph title</span><input name="seo_og_title" value="{{ $settings['seo_og_title'] ?? '' }}"></label>
                    <label class="admin-field"><span>Open Graph description</span><input name="seo_og_description" value="{{ $settings['seo_og_description'] ?? '' }}"></label>
                    <div class="seo-search-preview sm:col-span-2"><small>Google search preview</small><strong>{{ $settings['seo_site_title'] ?? (($siteBranding['name'] ?? 'VidDownloader').' — Download videos in seconds') }}</strong><span>{{ $settings['seo_canonical_url'] ?? url('/') }}</span><p>{{ $settings['seo_meta_description'] ?? 'Download videos from supported platforms in your preferred format and quality.' }}</p></div>
                </div>
                <div class="admin-form-grid" x-show="seoTab === 'social'" x-cloak>
                    <label class="admin-field"><span>Social sharing image</span><input type="file" name="seo_social_image" accept=".png,.jpg,.jpeg,.webp"><small>PNG/JPG/WEBP · 4 MB.</small></label>
                    <label class="admin-field"><span>Twitter/X card</span><select name="seo_twitter_card" class="admin-select"><option value="summary_large_image" @selected(($settings['seo_twitter_card'] ?? 'summary_large_image') === 'summary_large_image')>Summary with large image</option><option value="summary" @selected(($settings['seo_twitter_card'] ?? '') === 'summary')>Summary</option></select></label>
                </div>
                <div class="admin-form-grid" x-show="seoTab === 'analytics'" x-cloak>
                    <label class="admin-field"><span>Robots policy</span><select name="seo_robots" class="admin-select"><option value="index,follow" @selected(($settings['seo_robots'] ?? 'index,follow') === 'index,follow')>Index, follow</option><option value="noindex,follow" @selected(($settings['seo_robots'] ?? '') === 'noindex,follow')>No index, follow</option><option value="noindex,nofollow" @selected(($settings['seo_robots'] ?? '') === 'noindex,nofollow')>No index, no follow</option></select></label>
                    <label class="admin-field"><span>Google Analytics ID</span><input name="google_analytics_id" value="{{ $settings['google_analytics_id'] ?? '' }}" placeholder="G-XXXXXXXXXX"></label>
                    <label class="admin-field"><span>Google Tag Manager ID</span><input name="google_tag_manager_id" value="{{ $settings['google_tag_manager_id'] ?? '' }}" placeholder="GTM-XXXXXXX"></label>
                    <label class="admin-toggle"><input type="checkbox" name="seo_analytics_enabled" value="1" @checked(($settings['seo_analytics_enabled'] ?? '1') === '1')><span></span><b>Enable analytics (respect consent)</b></label>
                </div>
                <div class="admin-form-grid" x-show="seoTab === 'indexing'" x-cloak>
                    <label class="admin-toggle"><input type="checkbox" name="seo_index_enabled" value="1" @checked(($settings['seo_index_enabled'] ?? '1') === '1')><span></span><b>Allow public pages to be indexed</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="seo_follow_enabled" value="1" @checked(($settings['seo_follow_enabled'] ?? '1') === '1')><span></span><b>Allow crawlers to follow links</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="seo_sitemap_enabled" value="1" @checked(($settings['seo_sitemap_enabled'] ?? '1') === '1')><span></span><b>Enable XML sitemap</b></label>
                    <label class="admin-field sm:col-span-2"><span>Robots.txt configuration</span><textarea name="seo_robots_txt" rows="4">{{ $settings['seo_robots_txt'] ?? "User-agent: *\nDisallow: /admin\nDisallow: /account\nDisallow: /download/" }}</textarea></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save SEO settings <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'authentication') }}" class="admin-settings-form" data-settings-panel="authentication">
            @csrf @method('PUT')
            <section id="authentication" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="key-round"></i> Authentication</h2><p>Account registration, verification and session defaults.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-toggle"><input type="checkbox" name="allow_registration" value="1" @checked(($settings['allow_registration'] ?? '1') === '1')><span></span><b>Allow new registrations</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="require_email_verification" value="1" @checked(($settings['require_email_verification'] ?? '1') === '1')><span></span><b>Require email verification</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="social_login_enabled" value="1" @checked(($settings['social_login_enabled'] ?? '0') === '1')><span></span><b>Enable social login providers</b></label>
                    <label class="admin-field"><span>Session lifetime (minutes)</span><input type="number" name="session_lifetime" value="{{ $settings['session_lifetime'] ?? 120 }}" min="5" max="43200" required></label>
                    <label class="admin-field"><span>Minimum password length</span><input type="number" name="password_min_length" value="{{ $settings['password_min_length'] ?? 8 }}" min="8" max="128" required></label>
                    <label class="admin-field sm:col-span-2"><span>Enabled social providers</span><input name="social_login_providers" value="{{ $settings['social_login_providers'] ?? '' }}" placeholder="Google, GitHub"></label>
                    <div class="sm:col-span-2 mt-3 border-t border-slate-200 pt-5"><strong class="text-sm text-slate-900">Customer authentication appearance</strong><p class="mt-1 text-xs text-slate-500">Manage the shared customer login, registration, recovery and verification presentation. Admin login is unchanged.</p></div>
                    <label class="admin-field"><span>Sidebar logo URL</span><input name="auth_sidebar_logo_url" value="{{ $settings['auth_sidebar_logo_url'] ?? '' }}" placeholder="Optional /storage/branding/logo.svg"></label>
                    <label class="admin-field"><span>Logo subtitle</span><input name="auth_brand_subtitle" value="{{ $settings['auth_brand_subtitle'] ?? 'All-in-One Video Downloader' }}" required></label>
                    <label class="admin-field"><span>Sidebar heading</span><input name="auth_sidebar_heading" value="{{ $settings['auth_sidebar_heading'] ?? 'A sharper way to download' }}" required></label>
                    <label class="admin-field"><span>Highlighted heading text</span><input name="auth_sidebar_highlight" value="{{ $settings['auth_sidebar_highlight'] ?? 'videos.' }}" required></label>
                    <label class="admin-field sm:col-span-2"><span>Sidebar description</span><textarea name="auth_sidebar_description" rows="2" required>{{ $settings['auth_sidebar_description'] ?? 'Save your favourite videos in high quality. Enjoy faster downloads, flexible formats and a seamless experience.' }}</textarea></label>
                    <label class="admin-field"><span>Login heading</span><input name="auth_login_heading" value="{{ $settings['auth_login_heading'] ?? 'Sign in to '.($siteBranding['name'] ?? 'VidDownloader') }}" required></label>
                    <label class="admin-field"><span>Registration heading</span><input name="auth_register_heading" value="{{ $settings['auth_register_heading'] ?? 'Start with '.($siteBranding['name'] ?? 'VidDownloader') }}" required></label>
                    <label class="admin-field sm:col-span-2"><span>Login description</span><input name="auth_login_description" value="{{ $settings['auth_login_description'] ?? 'Access your account and continue your downloading experience.' }}" required></label>
                    <label class="admin-field sm:col-span-2"><span>Registration description</span><input name="auth_register_description" value="{{ $settings['auth_register_description'] ?? 'Create your account to unlock a better downloading experience.' }}" required></label>
                    <label class="admin-field"><span>Registration button label</span><input name="auth_button_label" value="{{ $settings['auth_button_label'] ?? 'Create account' }}" required></label>
                    <label class="admin-toggle"><input type="checkbox" name="auth_animation_enabled" value="1" @checked(($settings['auth_animation_enabled'] ?? '1') === '1')><span></span><b>Enable animations</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="auth_illustration_enabled" value="1" @checked(($settings['auth_illustration_enabled'] ?? '1') === '1')><span></span><b>Show illustration</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="auth_platform_logos_enabled" value="1" @checked(($settings['auth_platform_logos_enabled'] ?? '1') === '1')><span></span><b>Show verified platform logos</b></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save authentication <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'security') }}" class="admin-settings-form" data-settings-panel="security">
            @csrf @method('PUT')
            <section id="security" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="shield-check"></i> Security</h2><p>Protect account access and retain an auditable security baseline.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Maximum login attempts</span><input type="number" name="max_login_attempts" value="{{ $settings['max_login_attempts'] ?? 5 }}" min="1" max="20" required></label>
                    <label class="admin-field"><span>Lockout duration (minutes)</span><input type="number" name="lockout_minutes" value="{{ $settings['lockout_minutes'] ?? 15 }}" min="1" max="1440" required></label>
                    <label class="admin-field"><span>Admin session timeout (minutes)</span><input type="number" name="admin_session_timeout" value="{{ $settings['admin_session_timeout'] ?? 120 }}" min="5" max="43200" required></label>
                    <label class="admin-field"><span>Audit log retention (days)</span><input type="number" name="audit_log_retention_days" value="{{ $settings['audit_log_retention_days'] ?? 365 }}" min="1" max="3650" required></label>
                    <label class="admin-toggle"><input type="checkbox" name="require_strong_passwords" value="1" @checked(($settings['require_strong_passwords'] ?? '1') === '1')><span></span><b>Require strong passwords</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="force_https" value="1" @checked(($settings['force_https'] ?? '0') === '1')><span></span><b>Force HTTPS redirects</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="security_headers_enabled" value="1" @checked(($settings['security_headers_enabled'] ?? '1') === '1')><span></span><b>Enable security headers</b></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save security <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'contact-security') }}" class="admin-settings-form" data-settings-panel="contact-security">
            @csrf @method('PUT')
            <section id="contact-security" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="mail-check"></i> Contact &amp; Email Security</h2><p>Protect contact submissions without rejecting legitimate personal or business mailboxes.</p></div></div>
                <div class="admin-form-grid">
                    @foreach([['contact_require_email_verification','Require email verification'],['contact_block_disposable_emails','Block disposable email domains'],['contact_validate_email_domain','Validate domain mail records'],['contact_spam_protection','Enable spam protection'],['contact_duplicate_detection','Detect duplicate messages'],['contact_suspicious_url_filtering','Filter suspicious URLs'],['contact_spam_keyword_filtering','Filter spam keywords'],['contact_spam_quarantine','Quarantine suspicious submissions']] as [$key,$label])<label class="admin-toggle"><input type="checkbox" name="{{ $key }}" value="1" @checked(($settings[$key] ?? '1') === '1')><span></span><b>{{ $label }}</b></label>@endforeach
                    <label class="admin-field"><span>CAPTCHA provider</span><select class="admin-select" name="contact_captcha_provider"><option value="none" @selected(($settings['contact_captcha_provider'] ?? 'none') === 'none')>Disabled</option><option value="turnstile" @selected(($settings['contact_captcha_provider'] ?? '') === 'turnstile')>Cloudflare Turnstile</option><option value="recaptcha" @selected(($settings['contact_captcha_provider'] ?? '') === 'recaptcha')>Google reCAPTCHA</option></select></label>
                    <label class="admin-field"><span>CAPTCHA secret</span><input type="password" name="contact_captcha_secret" autocomplete="new-password" placeholder="Leave blank to keep saved secret"></label>
                    <label class="admin-field"><span>OTP expiry (minutes)</span><input type="number" name="contact_otp_expiration" min="2" max="60" value="{{ $settings['contact_otp_expiration'] ?? 10 }}" required></label><label class="admin-field"><span>OTP resend cooldown (seconds)</span><input type="number" name="contact_otp_resend_cooldown" min="15" max="3600" value="{{ $settings['contact_otp_resend_cooldown'] ?? 60 }}" required></label><label class="admin-field"><span>Maximum OTP attempts</span><input type="number" name="contact_otp_max_attempts" min="1" max="10" value="{{ $settings['contact_otp_max_attempts'] ?? 5 }}" required></label><label class="admin-field"><span>Maximum submissions per IP/hour</span><input type="number" name="contact_max_submissions_ip" min="1" max="100" value="{{ $settings['contact_max_submissions_ip'] ?? 5 }}" required></label><label class="admin-field"><span>Maximum submissions per email/hour</span><input type="number" name="contact_max_submissions_email" min="1" max="50" value="{{ $settings['contact_max_submissions_email'] ?? 3 }}" required></label><label class="admin-field"><span>Maximum subject length</span><input type="number" name="contact_max_subject_length" min="20" max="500" value="{{ $settings['contact_max_subject_length'] ?? 180 }}" required></label><label class="admin-field"><span>Maximum message length</span><input type="number" name="contact_max_message_length" min="100" max="20000" value="{{ $settings['contact_max_message_length'] ?? 4000 }}" required></label>
                    <label class="admin-field sm:col-span-2"><span>Disposable/domain blacklist</span><textarea name="contact_domain_blacklist" rows="3" placeholder="One domain per line">{{ $settings['contact_domain_blacklist'] ?? '' }}</textarea></label><label class="admin-field"><span>Email blacklist</span><textarea name="contact_email_blacklist" rows="3">{{ $settings['contact_email_blacklist'] ?? '' }}</textarea></label><label class="admin-field"><span>IP blacklist</span><textarea name="contact_ip_blacklist" rows="3">{{ $settings['contact_ip_blacklist'] ?? '' }}</textarea></label><label class="admin-field sm:col-span-2"><span>Email/domain allowlist</span><textarea name="contact_email_allowlist" rows="3">{{ $settings['contact_email_allowlist'] ?? '' }}</textarea></label>
                </div><div class="admin-settings-submit flex flex-wrap gap-3"><button class="admin-primary-button" type="submit"><i data-lucide="save"></i> Save contact security</button></div>
            </section>
        </form>
        <section class="admin-card admin-settings-card" data-settings-panel="contact-security"><div class="admin-card-heading"><div><h2><i data-lucide="rotate-ccw"></i> Reset defaults</h2><p>Restore the secure contact defaults after confirmation.</p></div><form method="POST" action="{{ route('admin.settings.contact-security.reset') }}" onsubmit="return confirm('Restore contact security defaults?')">@csrf<button class="admin-secondary-button" type="submit">Reset defaults</button></form></div></section>

        <form method="POST" action="{{ route('admin.settings.section.update', 'localization') }}" class="admin-settings-form" data-settings-panel="localization">
            @csrf @method('PUT')
            <section id="localization" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="languages"></i> Languages &amp; Currency</h2><p>Configure the available visitor languages, display currency and manual conversion rates.</p></div></div>
                <div class="admin-form-grid">
                    <label class="admin-field"><span>Default language</span><select name="locale_default" class="admin-select">@foreach(config('locales.available', []) as $locale => $name)<option value="{{ $locale }}" @selected(($settings['locale_default'] ?? 'en') === $locale)>{{ $name }} ({{ $locale }})</option>@endforeach</select></label>
                    <label class="admin-field"><span>Enabled languages</span><input name="locale_enabled" value="{{ $settings['locale_enabled'] ?? implode(',', array_keys(config('locales.available', []))) }}"><small>Comma-separated locale codes. Missing translations fall back to English.</small></label>
                    <label class="admin-field"><span>Default currency</span><select name="currency_default" class="admin-select">@foreach(config('currencies.available', []) as $currency)<option value="{{ $currency['code'] }}" @selected(($settings['currency_default'] ?? 'USD') === $currency['code'] )>{{ $currency['name'] }} ({{ $currency['code'] }} · {{ $currency['symbol'] }})</option>@endforeach</select></label>
                    <label class="admin-field"><span>Enabled currencies</span><input name="currency_enabled" value="{{ $settings['currency_enabled'] ?? implode(',', config('currencies.default_enabled', [])) }}"><small>Comma-separated ISO 4217 codes. Stripe checkout remains on the configured provider currency.</small></label>
                    <label class="admin-field sm:col-span-2"><span>Exchange rates relative to USD</span><textarea name="currency_rates" rows="4" placeholder='{"EUR":0.92,"GBP":0.79,"PKR":278}'>{{ $settings['currency_rates'] ?? '{}' }}</textarea><small>Use verified manual rates only. USD may be omitted and defaults to 1.</small></label>
                </div>
                <div class="admin-settings-submit"><button class="admin-primary-button" type="submit">Save localization settings <i data-lucide="save"></i></button></div>
            </section>
        </form>

        <form method="POST" action="{{ route('admin.settings.section.update', 'maintenance') }}" class="admin-settings-form" data-settings-panel="maintenance">
            @csrf @method('PUT')
            <section id="maintenance" class="admin-card admin-settings-card">
                <div class="admin-card-heading"><div><h2><i data-lucide="wrench"></i> Maintenance</h2><p>Prepare a controlled maintenance window without touching customer data.</p></div><span class="admin-status {{ ($settings['maintenance_mode'] ?? '0') === '1' ? 'status-suspended' : 'status-active' }}">{{ ($settings['maintenance_mode'] ?? '0') === '1' ? 'Maintenance on' : 'Online' }}</span></div>
                <div class="admin-form-grid">
                    <div class="admin-settings-subcard sm:col-span-2"><h3>Maintenance experience</h3><p>All public requests receive a server-side 503 while administrators and integrations remain available.</p></div>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_mode" value="1" @checked(($settings['maintenance_mode'] ?? '0') === '1')><span></span><b>Enable maintenance mode</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_show_admin_link" value="1" @checked(($settings['maintenance_show_admin_link'] ?? '1') === '1')><span></span><b>Show administrator link</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_countdown_enabled" value="1" @checked(($settings['maintenance_countdown_enabled'] ?? '1') === '1')><span></span><b>Show countdown</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_auto_reopen" value="1" @checked(($settings['maintenance_auto_reopen'] ?? '0') === '1')><span></span><b>Automatically reopen at completion</b></label>
                    <label class="admin-field"><span>Page heading</span><input name="maintenance_heading" value="{{ $settings['maintenance_heading'] ?? "We'll be back shortly." }}" required></label>
                    <label class="admin-field"><span>Support email</span><input type="email" name="maintenance_support_email" value="{{ $settings['maintenance_support_email'] ?? ($settings['contact_email'] ?? '') }}"></label>
                    <label class="admin-field sm:col-span-2"><span>Description</span><textarea name="maintenance_message" rows="3" required>{{ $settings['maintenance_message'] ?? "We're making a few improvements to deliver a better downloading experience. Thank you for your patience." }}</textarea></label>
                    <label class="admin-field"><span>Expected completion</span><input type="datetime-local" name="maintenance_completion_at" value="{{ !empty($settings['maintenance_completion_at']) ? \Carbon\CarbonImmutable::parse($settings['maintenance_completion_at'])->format('Y-m-d\\TH:i') : '' }}"></label>
                    <label class="admin-field"><span>Timezone</span><select name="maintenance_timezone" class="admin-select"><option value="UTC" @selected(($settings['maintenance_timezone'] ?? 'UTC') === 'UTC')>UTC</option><option value="Asia/Karachi" @selected(($settings['maintenance_timezone'] ?? '') === 'Asia/Karachi')>Asia/Karachi</option><option value="America/New_York" @selected(($settings['maintenance_timezone'] ?? '') === 'America/New_York')>America/New_York</option></select></label>
                    <label class="admin-field"><span>Background colour</span><input type="color" name="maintenance_background_color" value="{{ $settings['maintenance_background_color'] ?? '#f7f5ff' }}"></label>
                    <label class="admin-field"><span>Accent colour</span><input type="color" name="maintenance_accent_color" value="{{ $settings['maintenance_accent_color'] ?? '#7c3aed' }}"></label>
                    <label class="admin-field"><span>Logo URL</span><input name="maintenance_logo_url" value="{{ $settings['maintenance_logo_url'] ?? '' }}" placeholder="/storage/branding/logo.svg"></label>
                    <label class="admin-field"><span>Background image</span><input type="file" name="maintenance_background_image" accept=".png,.jpg,.jpeg,.webp"></label>
                    <label class="admin-field"><span>Maintenance icon</span><select name="maintenance_icon" class="admin-select"><option value="wrench" @selected(($settings['maintenance_icon'] ?? 'wrench') === 'wrench')>Wrench</option><option value="settings-2" @selected(($settings['maintenance_icon'] ?? '') === 'settings-2')>Settings</option><option value="construction" @selected(($settings['maintenance_icon'] ?? '') === 'construction')>Construction</option></select></label>
                    <label class="admin-field"><span>Retry-After fallback (seconds)</span><input type="number" name="maintenance_retry_after" value="{{ $settings['maintenance_retry_after'] ?? 3600 }}" min="60" max="86400"></label>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_social_links" value="1" @checked(($settings['maintenance_social_links'] ?? '0') === '1')><span></span><b>Show social links</b></label>
                    <label class="admin-toggle"><input type="checkbox" name="maintenance_footer_enabled" value="1" @checked(($settings['maintenance_footer_enabled'] ?? '1') === '1')><span></span><b>Show copyright footer</b></label>
                    <label class="admin-field sm:col-span-2"><span>Allowed IP addresses</span><textarea name="maintenance_allowed_ips" rows="2" placeholder="One IP address per line">{{ $settings['maintenance_allowed_ips'] ?? '' }}</textarea></label>
                </div>
                <div class="admin-settings-submit flex flex-wrap gap-3"><button class="admin-primary-button" type="submit">Save maintenance settings <i data-lucide="save"></i></button><a class="admin-secondary-button" href="{{ route('admin.settings.maintenance.preview') }}" target="_blank"><i data-lucide="eye"></i> Preview page</a></div>
            </section>
        </form>
    </div>
</div>
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const workspace = document.querySelector('[data-settings-workspace]');
    if (!workspace) return;
    const aliases = { providers: 'engine' };
    const links = [...workspace.querySelectorAll('[data-settings-section]')];
    const panels = [...workspace.querySelectorAll('[data-settings-panel]')];
    const allowed = new Set(links.map((link) => link.dataset.settingsSection));
    const select = (requested, updateUrl = false) => {
        const section = allowed.has(requested) ? requested : 'general';
        const panel = aliases[section] || section;
        panels.forEach((item) => { item.hidden = item.dataset.settingsPanel !== panel; });
        links.forEach((link) => link.classList.toggle('is-active', link.dataset.settingsSection === section));
        workspace.dataset.settingsCurrent = section;
        if (updateUrl) {
            const url = new URL(window.location.href);
            url.searchParams.set('section', panel);
            window.history.pushState({ section }, '', url);
        }
        if (section === 'providers') document.querySelector('#providers')?.scrollIntoView({ block: 'nearest' });
    };
    links.forEach((link) => link.addEventListener('click', (event) => {
        event.preventDefault();
        select(link.dataset.settingsSection, true);
    }));
    window.addEventListener('popstate', () => select(new URL(window.location.href).searchParams.get('section') || 'general'));
    select(workspace.dataset.settingsCurrent || 'general');
});
</script>
@endpush
@endsection
