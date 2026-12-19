@php
    $platformCount = method_exists($sites, 'total') ? $sites->total() : $sites->count();
@endphp

<section id="platforms" class="admin-card admin-settings-card platforms-workspace" data-settings-panel="platforms" data-platform-workspace>
    <div class="platforms-heading admin-card-heading">
        <div>
            <span class="admin-eyebrow">Platform catalogue</span>
            <h2><i data-lucide="globe-2"></i> Supported platforms</h2>
            <p>Control capability, branding and public visibility from one database-backed catalogue.</p>
        </div>
        <div class="platforms-heading-actions">
            <span class="admin-status status-info">{{ $platformCount }} records</span>
            <button type="button" class="admin-primary-button" data-platform-new><i data-lucide="plus"></i> Add platform</button>
        </div>
    </div>

    <div class="platforms-toolbar">
        <form method="GET" action="{{ route('admin.settings.index') }}" class="platforms-filter-form">
            <input type="hidden" name="section" value="platforms">
            <label class="platforms-search"><i data-lucide="search"></i><input name="site_q" value="{{ $siteSearch }}" placeholder="Search name, domain or extractor" aria-label="Search platforms"></label>
            <select name="site_category" class="admin-select" aria-label="Filter by category"><option value="">All categories</option>@foreach($siteCategories as $category)<option value="{{ $category }}" @selected($siteCategory === $category)>{{ $category }}</option>@endforeach</select>
            <select name="site_engine" class="admin-select" aria-label="Filter by engine"><option value="">All engines</option>@foreach($siteEngineModes as $engineMode)<option value="{{ $engineMode }}" @selected($siteEngine === $engineMode)>{{ ucfirst($engineMode) }}</option>@endforeach</select>
            <select name="site_provider" class="admin-select" aria-label="Filter by provider"><option value="">All providers</option>@foreach($providers as $provider)<option value="{{ $provider->id }}" @selected((int) $siteProvider === $provider->id)>{{ $provider->name }}</option>@endforeach</select>
            <select name="site_status" class="admin-select" aria-label="Filter by enabled status"><option value="">All availability</option><option value="enabled" @selected($siteStatus === 'enabled')>Enabled</option><option value="disabled" @selected($siteStatus === 'disabled')>Disabled</option></select>
            <select name="site_verification" class="admin-select" aria-label="Filter by verification"><option value="">All verification</option><option value="verified" @selected($siteVerification === 'verified')>Verified</option><option value="unverified" @selected($siteVerification === 'unverified')>Unverified</option></select>
            <button class="admin-secondary-button" type="submit"><i data-lucide="filter"></i> Filter</button>
            <a class="admin-secondary-button" href="{{ route('admin.settings.index', ['section' => 'platforms']) }}">Reset</a>
        </form>
        <div class="platforms-import-actions">
            <a class="admin-secondary-button" href="{{ route('admin.settings.sites.template') }}"><i data-lucide="file-down"></i> Template</a>
            <a class="admin-secondary-button" href="{{ route('admin.settings.sites.export') }}"><i data-lucide="download"></i> Export</a>
            <form method="POST" action="{{ route('admin.settings.sites.import') }}" enctype="multipart/form-data" class="platforms-import-form">@csrf<input type="file" name="platform_file" accept=".csv,.xlsx" required aria-label="Platform import file"><select name="duplicate_mode" class="admin-select" aria-label="Duplicate handling"><option value="skip">Skip duplicates</option><option value="update">Update duplicates</option></select><button class="admin-secondary-button" type="submit"><i data-lucide="upload"></i> Import</button></form>
        </div>
    </div>

    <form id="platform-bulk-form" method="POST" action="{{ route('admin.settings.sites.bulk') }}">@csrf</form>
    <div class="platforms-bulkbar">
        <span><strong data-platform-selected>0</strong> selected</span>
        <select name="action" form="platform-bulk-form" class="admin-select" aria-label="Bulk platform action">
            <option value="enable">Enable</option><option value="disable">Disable</option><option value="verify">Mark verified</option><option value="unverify">Remove verification</option><option value="publish">Show publicly</option><option value="unpublish">Hide publicly</option><option value="homepage">Show on homepage</option><option value="hide_homepage">Hide from homepage</option><option value="restore_logo">Restore default logos</option><option value="set_engine">Set engine</option><option value="set_provider">Set primary provider</option><option value="set_fallback_provider">Set fallback provider</option><option value="archive">Archive</option><option value="delete">Delete</option>
        </select>
        <select name="engine_mode" form="platform-bulk-form" class="admin-select" aria-label="Bulk engine mode"><option value="">Engine mode</option><option value="global">Global</option><option value="free">Free</option><option value="paid">Paid</option><option value="hybrid">Hybrid</option><option value="disabled">Disabled</option></select>
        <select name="engine_provider_id" form="platform-bulk-form" class="admin-select" aria-label="Bulk primary provider"><option value="">Primary provider</option>@foreach($providers as $provider)<option value="{{ $provider->id }}">{{ $provider->name }}</option>@endforeach</select>
        <select name="fallback_provider_id" form="platform-bulk-form" class="admin-select" aria-label="Bulk fallback provider"><option value="">Fallback provider</option>@foreach($providers as $provider)<option value="{{ $provider->id }}">{{ $provider->name }}</option>@endforeach</select>
        <button class="admin-secondary-button" type="submit" form="platform-bulk-form" data-platform-bulk-submit>Apply to selected</button>
    </div>

    <div class="platform-table-scroll">
        <table class="admin-table platforms-table">
            <thead><tr><th class="platform-select-col"><input type="checkbox" data-platform-select-all aria-label="Select all platforms on this page"></th><th>Platform</th><th>Engine</th><th>Primary provider</th><th>Verification</th><th>Public</th><th>Homepage</th><th>Enabled</th><th class="platform-actions-col">Actions</th></tr></thead>
            <tbody>
                @forelse($sites as $site)
                    <tr>
                        <td class="platform-select-col"><input form="platform-bulk-form" type="checkbox" name="site_ids[]" value="{{ $site->id }}" data-platform-select aria-label="Select {{ $site->name }}"></td>
                        <td class="platform-identity-cell"><div class="platform-identity"><x-platform-icon :platform="$site" size="sm" /><span><strong>{{ $site->name }}</strong><small>{{ $site->domain }}</small></span></div></td>
                        <td><span class="platform-cell-main">{{ ucfirst($site->engine_mode ?: 'global') }}</span><small class="platform-cell-sub">{{ $site->backend_key ?: $site->extractor_key ?: 'Default identifier' }}</small></td>
                        <td><span class="platform-cell-main">{{ $site->engineProvider?->name ?: 'Global engine' }}</span><small class="platform-cell-sub">{{ $site->fallback_enabled && $site->fallbackProvider ? 'Fallback: '.$site->fallbackProvider->name : 'No fallback' }}</small></td>
                        <td><span class="platform-status {{ $site->is_verified ? 'is-good' : 'is-muted' }}">{{ $site->is_verified ? 'Verified' : 'Unverified' }}</span></td>
                        <td><form method="POST" action="{{ route('admin.settings.sites.flag', $site) }}">@csrf @method('PATCH')<input type="hidden" name="flag" value="public_visible"><button type="submit" class="platform-quick-toggle {{ $site->public_visible ? 'is-on' : '' }}" aria-label="{{ $site->public_visible ? 'Hide' : 'Show' }} {{ $site->name }} publicly"><span></span><b>{{ $site->public_visible ? 'Visible' : 'Hidden' }}</b></button></form></td>
                        <td><form method="POST" action="{{ route('admin.settings.sites.flag', $site) }}">@csrf @method('PATCH')<input type="hidden" name="flag" value="is_featured"><button type="submit" class="platform-quick-toggle {{ $site->is_featured ? 'is-on' : '' }}" aria-label="{{ $site->is_featured ? 'Hide' : 'Show' }} {{ $site->name }} on homepage"><span></span><b>{{ $site->is_featured ? 'Shown' : 'Hidden' }}</b></button></form></td>
                        <td><form method="POST" action="{{ route('admin.settings.sites.flag', $site) }}">@csrf @method('PATCH')<input type="hidden" name="flag" value="is_enabled"><button type="submit" class="platform-quick-toggle {{ $site->is_enabled ? 'is-on' : '' }}" aria-label="{{ $site->is_enabled ? 'Disable' : 'Enable' }} {{ $site->name }}"><span></span><b>{{ $site->is_enabled ? 'Enabled' : 'Disabled' }}</b></button></form></td>
                        <td class="platform-actions-col"><div class="platform-row-actions"><button type="button" class="admin-table-action" data-platform-edit="{{ $site->id }}" aria-label="Edit {{ $site->name }}"><i data-lucide="pencil"></i></button><form method="POST" action="{{ route('admin.settings.sites.destroy', $site) }}" data-confirm="Delete {{ $site->name }} permanently?">@csrf @method('DELETE')<button type="submit" class="admin-table-action platform-delete-action" aria-label="Delete {{ $site->name }}"><i data-lucide="trash-2"></i></button></form></div></td>
                    </tr>
                @empty
                    <tr><td colspan="9"><div class="admin-empty-state"><i data-lucide="globe-2"></i><strong>No platform records match these filters.</strong><p>Try clearing a filter or add a verified platform.</p></div></td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="platforms-table-footer"><span>Showing {{ $sites->firstItem() ?: 0 }}–{{ $sites->lastItem() ?: 0 }} of {{ $platformCount }}</span><div class="admin-pagination">{{ $sites->links() }}</div></div>
</section>

<div class="platform-drawer-shell" data-platform-drawer-shell hidden>
    <button type="button" class="platform-drawer-overlay" data-platform-drawer-close aria-label="Close platform editor"></button>
    <aside class="platform-drawer" data-platform-drawer role="dialog" aria-modal="true" aria-labelledby="platform-drawer-title" tabindex="-1">
        <div class="platform-drawer-header"><div><span class="admin-eyebrow">Platform editor</span><h2 id="platform-drawer-title" data-platform-drawer-title>Add platform</h2><p data-platform-drawer-description>New records start disabled and unverified.</p></div><button type="button" class="admin-table-action" data-platform-drawer-close aria-label="Close"><i data-lucide="x"></i></button></div>
        <form method="POST" action="{{ route('admin.settings.sites.store') }}" enctype="multipart/form-data" data-platform-drawer-form data-update-template="{{ route('admin.settings.sites.update', ['site' => '__SITE__']) }}">
            @csrf
            <input type="hidden" name="_method" value="POST" data-platform-method>
            <div class="platform-drawer-body">
                <div class="platform-drawer-section"><h3>General information</h3><div class="platform-drawer-grid"><label class="admin-field"><span>Name</span><input name="name" data-platform-field="name" required></label><label class="admin-field"><span>Domain</span><input name="domain" data-platform-field="domain" placeholder="example.com" required></label><label class="admin-field"><span>Official website URL</span><input type="url" name="website_url" data-platform-field="website_url"></label><label class="admin-field"><span>Platform identifier</span><input name="backend_key" data-platform-field="backend_key" placeholder="youtube"></label><label class="admin-field"><span>Additional domains</span><input name="domain_aliases" data-platform-field="domain_aliases" placeholder="m.example.com, example.net"></label><label class="admin-field"><span>Category</span><input name="category" data-platform-field="category" value="Video" required></label><label class="admin-field"><span>Display order</span><input type="number" name="sort_order" data-platform-field="sort_order" value="999" min="0" required></label><label class="admin-field platform-drawer-wide"><span>Description</span><textarea name="description" data-platform-field="description" rows="3"></textarea></label></div></div>
                <div class="platform-drawer-section"><h3>Branding</h3><div class="platform-logo-preview"><span class="platform-logo-preview-tile"><img data-platform-logo-preview src="" alt="" hidden><i data-lucide="globe-2" data-platform-logo-fallback></i></span><div><strong data-platform-logo-name>Default local brand asset</strong><small>Use the supplied local logo library or upload a custom asset.</small></div></div><label class="admin-field"><span>Upload custom logo</span><input type="file" name="logo" accept=".png,.jpg,.jpeg,.webp,.svg"><small>SVG uploads are sanitized before storage. Maximum 2 MB.</small></label><label class="platform-check-row admin-toggle"><input type="checkbox" name="clear_logo" value="1"><span></span><b>Restore official default logo</b></label></div>
                <div class="platform-drawer-section"><h3>Engine configuration</h3><div class="platform-drawer-grid"><label class="admin-field"><span>Engine mode</span><select name="engine_mode" data-platform-field="engine_mode" class="admin-select"><option value="global">Global</option><option value="free">Free</option><option value="paid">Paid</option><option value="hybrid">Hybrid</option><option value="disabled">Disabled</option></select></label><label class="admin-field"><span>Primary provider</span><select name="engine_provider_id" data-platform-field="engine_provider_id" class="admin-select"><option value="">Global default</option>@foreach($providers as $provider)<option value="{{ $provider->id }}">{{ $provider->name }}</option>@endforeach</select></label><label class="admin-field"><span>Fallback provider</span><select name="fallback_provider_id" data-platform-field="fallback_provider_id" class="admin-select"><option value="">No fallback</option>@foreach($providers as $provider)<option value="{{ $provider->id }}">{{ $provider->name }}</option>@endforeach</select></label></div><label class="platform-check-row admin-toggle"><input type="checkbox" name="fallback_enabled" value="1" data-platform-field="fallback_enabled"><span></span><b>Allow provider fallback</b></label></div>
                <div class="platform-drawer-section"><h3>Visibility and availability</h3><div class="platform-drawer-toggles"><label class="platform-check-row admin-toggle"><input type="checkbox" name="is_verified" value="1" data-platform-field="is_verified"><span></span><b>Verified capability</b></label><label class="platform-check-row admin-toggle"><input type="checkbox" name="public_visible" value="1" data-platform-field="public_visible"><span></span><b>Show on public platforms page</b></label><label class="platform-check-row admin-toggle"><input type="checkbox" name="is_featured" value="1" data-platform-field="is_featured"><span></span><b>Show on homepage</b></label><label class="platform-check-row admin-toggle"><input type="checkbox" name="is_enabled" value="1" data-platform-field="is_enabled"><span></span><b>Enable platform for processing</b></label></div></div>
            </div>
            <div class="platform-drawer-footer"><button type="button" class="admin-secondary-button" data-platform-drawer-close>Cancel</button><button type="submit" class="admin-primary-button"><i data-lucide="save"></i> Save changes</button></div>
        </form>
    </aside>
</div>

@push('scripts')
@php
    $platformRecords = collect($sites->items())->mapWithKeys(fn ($site) => [$site->id => [
        'id' => $site->id,
        'name' => $site->name,
        'domain' => $site->domain,
        'website_url' => $site->website_url,
        'backend_key' => $site->backend_key,
        'domain_aliases' => implode(', ', $site->domain_aliases ?: []),
        'category' => $site->category,
        'sort_order' => $site->sort_order,
        'description' => $site->description,
        'engine_mode' => $site->engine_mode ?: 'global',
        'engine_provider_id' => $site->engine_provider_id,
        'fallback_provider_id' => $site->fallback_provider_id,
        'fallback_enabled' => $site->fallback_enabled,
        'is_verified' => $site->is_verified,
        'public_visible' => $site->public_visible,
        'is_featured' => $site->is_featured,
        'is_enabled' => $site->is_enabled,
        'logo_path' => $site->logo_path,
    ]])->all();
@endphp
<script>
(() => {
    const root = document.querySelector('[data-platform-workspace]');
    const shell = document.querySelector('[data-platform-drawer-shell]');
    if (!root || !shell) return;
    const drawer = shell.querySelector('[data-platform-drawer]');
    const form = shell.querySelector('[data-platform-drawer-form]');
    const records = @js($platformRecords);
    const updateTemplate = form.dataset.updateTemplate;
    const title = shell.querySelector('[data-platform-drawer-title]');
    const description = shell.querySelector('[data-platform-drawer-description]');
    const selectedCount = root.querySelector('[data-platform-selected]');
    const logo = shell.querySelector('[data-platform-logo-preview]');
    const logoFallback = shell.querySelector('[data-platform-logo-fallback]');
    let lastFocused = null;
    let pristineState = '';
    let submitting = false;

    const formState = () => Array.from(form.elements)
        .filter((field) => field.name && !['_token', '_method', 'logo'].includes(field.name))
        .map((field) => `${field.name}:${field.type === 'checkbox' ? field.checked : field.value}`)
        .join('|');

    const setField = (name, value) => {
        const field = form.querySelector(`[data-platform-field="${name}"]`);
        if (!field) return;
        if (field.type === 'checkbox') field.checked = Boolean(value);
        else field.value = value ?? '';
    };
    const setLogo = (path) => {
        logo.hidden = !path;
        logoFallback.hidden = Boolean(path);
        if (path) { logo.src = path; logo.alt = 'Platform logo'; }
    };
    const open = (record = null, trigger = null) => {
        lastFocused = trigger || document.activeElement;
        title.textContent = record ? `Edit ${record.name}` : 'Add platform';
        description.textContent = record ? 'Changes apply across the admin and public platform surfaces.' : 'New records start disabled and unverified.';
        form.action = record ? updateTemplate.replace('__SITE__', record.id) : '{{ route('admin.settings.sites.store') }}';
        form.reset();
        form.querySelector('[data-platform-method]').value = record ? 'PUT' : 'POST';
        if (record) Object.entries(record).forEach(([key, value]) => setField(key, value));
        setLogo(record?.logo_path || '');
        pristineState = formState();
        submitting = false;
        shell.hidden = false;
        requestAnimationFrame(() => { shell.classList.add('is-open'); drawer.focus(); });
        document.body.classList.add('platform-drawer-open');
    };
    const close = () => {
        if (!submitting && pristineState !== formState() && !window.confirm('Discard unsaved platform changes?')) return;
        shell.classList.remove('is-open');
        document.body.classList.remove('platform-drawer-open');
        window.setTimeout(() => { shell.hidden = true; }, 300);
        if (lastFocused) lastFocused.focus();
    };
    form.addEventListener('submit', () => { submitting = true; });
    root.addEventListener('click', (event) => {
        const edit = event.target.closest('[data-platform-edit]');
        if (edit) open(records[edit.dataset.platformEdit], edit);
        if (event.target.closest('[data-platform-new]')) open(null, event.target.closest('[data-platform-new]'));
    });
    shell.addEventListener('click', (event) => { if (event.target.closest('[data-platform-drawer-close]')) close(); });
    document.addEventListener('keydown', (event) => { if (event.key === 'Escape' && !shell.hidden) close(); });
    root.querySelector('[data-platform-select-all]')?.addEventListener('change', (event) => { root.querySelectorAll('[data-platform-select]').forEach((input) => { input.checked = event.target.checked; }); updateCount(); });
    root.querySelectorAll('[data-platform-select]').forEach((input) => input.addEventListener('change', updateCount));
    root.querySelector('[data-platform-bulk-submit]')?.addEventListener('click', (event) => { if (!root.querySelector('[data-platform-select]:checked')) { event.preventDefault(); window.alert('Select at least one platform first.'); } else if (root.querySelector('[name="action"]').value === 'delete' && !window.confirm('Permanently delete the selected platforms?')) { event.preventDefault(); } });
    function updateCount() { if (selectedCount) selectedCount.textContent = root.querySelectorAll('[data-platform-select]:checked').length; }
})();
</script>
@endpush
