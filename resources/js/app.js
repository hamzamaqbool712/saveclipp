import Alpine from 'alpinejs';
import { createIcons, icons } from 'lucide';

window.Alpine = Alpine;

const iconKey = (name) => String(name || '')
    .trim()
    .replace(/([a-z])([A-Z])/g, '$1-$2')
    .replace(/[_\s]+/g, '-')
    .split('-')
    .filter(Boolean)
    .map((part) => `${part.charAt(0).toUpperCase()}${part.slice(1).toLowerCase()}`)
    .join('');

const hydrateIcons = () => {
    document.querySelectorAll('[data-lucide]').forEach((element) => {
        const requested = element.dataset.lucide;

        if (!requested || !icons[iconKey(requested)]) element.dataset.lucide = 'circle-help';
    });

    try {
        createIcons({ icons });
    } catch (error) {
        console.warn('Some interface icons could not be hydrated.', error);
    }
};

const trackingUrlParameters = new Set(['si', 'feature', 'pp', 'sp', 'vd', 'ab_channel', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'fbclid', 'gclid']);

const normalizeMediaUrl = (value) => {
    const raw = String(value ?? '').trim().replace(/\s+/g, '');
    if (!raw) return '';

    try {
        const parsed = new URL(raw);
        if (!['http:', 'https:'].includes(parsed.protocol)) return raw;
        const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
        const segments = parsed.pathname.split('/').filter(Boolean);
        const videoId = parsed.searchParams.get('v') || (host === 'youtu.be' ? segments[0] : (['shorts', 'embed', 'live'].includes((segments[0] || '').toLowerCase()) ? segments[1] : ''));
        const playlistId = parsed.searchParams.get('list');

        trackingUrlParameters.forEach((parameter) => parsed.searchParams.delete(parameter));
        [...parsed.searchParams.keys()].filter((parameter) => parameter.toLowerCase().startsWith('utm_')).forEach((parameter) => parsed.searchParams.delete(parameter));

        if (host === 'youtu.be' || host === 'youtube.com' || host.endsWith('.youtube.com')) {
            parsed.hostname = 'www.youtube.com';
            if (playlistId) {
                parsed.pathname = '/playlist';
                parsed.search = '';
                parsed.searchParams.set('list', playlistId);
                if (videoId) parsed.searchParams.set('v', videoId);
            } else if (videoId) {
                parsed.pathname = '/watch';
                parsed.search = '';
                parsed.searchParams.set('v', videoId);
            }
        }

        return parsed.toString();
    } catch {
        return raw;
    }
};

window.normalizeMediaUrl = normalizeMediaUrl;

const interactionMotionSelector = 'a, button, input, select, textarea, [role="button"], [role="option"]';

const animateInteraction = (element) => {
    if (!element || element.disabled || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;

    element.classList.remove('interaction-motion');
    void element.offsetWidth;
    element.classList.add('interaction-motion');
    window.setTimeout(() => element.classList.remove('interaction-motion'), 650);
};

document.addEventListener('pointerdown', (event) => {
    animateInteraction(event.target.closest?.(interactionMotionSelector));
}, true);

document.addEventListener('keydown', (event) => {
    if (!['Enter', ' '].includes(event.key)) return;
    animateInteraction(event.target.closest?.(interactionMotionSelector));
}, true);

document.addEventListener('change', (event) => {
    animateInteraction(event.target.closest?.(interactionMotionSelector));
}, true);

const createThemeState = (storageKey, defaults = {}) => ({
    ...defaults,
    themeStorageKey: storageKey,
    themeMode: ['light', 'dark', 'system'].includes(localStorage.getItem(storageKey))
        ? localStorage.getItem(storageKey)
        : 'system',
    darkMode: false,
    mediaQuery: null,

    initTheme() {
        this.applyTheme();
        this.mediaQuery = window.matchMedia('(prefers-color-scheme: dark)');
        this.mediaQuery.addEventListener?.('change', () => {
            if (this.themeMode === 'system') this.applyTheme();
        });
    },

    resolvedTheme() {
        return this.themeMode === 'system'
            ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light')
            : this.themeMode;
    },

    toggleTheme() {
        this.themeMode = { system: 'light', light: 'dark', dark: 'system' }[this.themeMode] ?? 'system';
        localStorage.setItem(this.themeStorageKey, this.themeMode);
        this.applyTheme();
    },

    applyTheme() {
        const resolvedTheme = this.resolvedTheme();
        this.darkMode = resolvedTheme === 'dark';
        document.documentElement.style.colorScheme = resolvedTheme;
        document.documentElement.classList.toggle('dark', this.darkMode);
        document.documentElement.dataset.theme = this.themeMode;
        document.documentElement.dataset.resolvedTheme = resolvedTheme;
        document.body.classList.toggle('dark-mode', this.darkMode);
    },
});

window.lucide = { hydrate: hydrateIcons };

window.adminDownloadExperience = (initialTab = 'general') => ({
    tab: initialTab,
    dirty: false,
    loading: false,
    requestId: 0,
    init() {
        this.handlePopState = () => {
            const nextTab = new URL(window.location.href).searchParams.get('tab') || 'general';
            if (nextTab !== this.tab) {
                this.switchTab(nextTab, { currentTarget: { href: window.location.href } });
            }
        };
        window.addEventListener('popstate', this.handlePopState);
    },
    destroy() {
        window.removeEventListener('popstate', this.handlePopState);
    },
    async switchTab(nextTab, event) {
        if (nextTab === this.tab || this.loading) return;
        if (this.dirty && !window.confirm('You have unsaved changes. Leave this section?')) {
            return;
        }

        const link = event?.currentTarget;
        const url = new URL(link?.href || window.location.href, window.location.origin);
        url.searchParams.set('fragment', '1');
        const requestId = ++this.requestId;
        const content = document.querySelector('#download-experience-content');

        this.loading = true;
        content?.classList.add('is-loading');

        try {
            const response = await fetch(url, {
                headers: {
                    Accept: 'text/html',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });

            if (!response.ok) throw new Error(`Unable to load settings section (${response.status})`);
            const html = await response.text();
            if (requestId !== this.requestId || !content) return;

            if (window.Alpine?.destroyTree) window.Alpine.destroyTree(content);
            content.innerHTML = html;
            this.tab = nextTab;
            this.dirty = false;
            window.history.pushState({}, '', link?.href || url.pathname + url.search);
            window.Alpine?.initTree(content);
            enhanceSelectInputs();
            hydrateIcons();
        } catch (error) {
            console.error(error);
            window.alert('The settings section could not be loaded. Please try again.');
        } finally {
            if (requestId === this.requestId) {
                this.loading = false;
                content?.classList.remove('is-loading');
            }
        }
    },
});

const positionViewportMenu = (anchor, menu, maxMenuHeight = 260, gap = 8) => {
    const bounds = anchor.getBoundingClientRect();
    const availableBelow = window.innerHeight - bounds.bottom - 12;
    const availableAbove = bounds.top - 12;
    const maxHeight = Math.min(maxMenuHeight, Math.max(120, Math.max(availableBelow, availableAbove)));
    const menuHeight = Math.min(menu.scrollHeight || maxHeight, maxHeight);
    const opensUpward = availableBelow < menuHeight && availableAbove > availableBelow;
    const viewportTop = opensUpward ? bounds.top - menuHeight - gap : bounds.bottom + gap;
    const top = Math.max(8, Math.min(viewportTop, window.innerHeight - menuHeight - 8));
    const requestedWidth = Number(menu.dataset.menuWidth || 0);
    const width = Math.min(requestedWidth > 0 ? requestedWidth : bounds.width, window.innerWidth - 16);
    const left = Math.max(8, Math.min(bounds.left, window.innerWidth - width - 8));

    let containingBlock = menu.parentElement;
    while (containingBlock && containingBlock !== document.body) {
        const style = getComputedStyle(containingBlock);
        if (style.transform !== 'none' || style.perspective !== 'none' || style.filter !== 'none') break;
        containingBlock = containingBlock.parentElement;
    }

    const containerBounds = containingBlock && containingBlock !== document.body
        ? containingBlock.getBoundingClientRect()
        : null;

    Object.assign(menu.style, {
        position: 'fixed',
        zIndex: '10000',
        left: `${containerBounds ? left - containerBounds.left : left}px`,
        right: 'auto',
        width: `${width}px`,
        maxHeight: `${maxHeight}px`,
        top: `${containerBounds ? top - containerBounds.top : top}px`,
        marginTop: '0',
    });
};

window.adminMultiSelect = (options = [], selected = [], field = '') => ({
    options: options.map((option) => ({ id: String(option.id), label: String(option.label) })),
    selected: (selected || []).map(String),
    field,
    open: false,
    query: '',
    init() {
        this.reposition = () => {
            if (this.open) this.positionMenu();
        };
        this.$watch('open', (open) => {
            if (open) this.$nextTick(() => this.positionMenu());
        });
        window.addEventListener('resize', this.reposition);
        window.addEventListener('scroll', this.reposition, true);
    },
    destroy() {
        window.removeEventListener('resize', this.reposition);
        window.removeEventListener('scroll', this.reposition, true);
    },
    closeMenu() {
        this.open = false;
    },
    handleDocumentClick(event) {
        if (!this.$el.contains(event.target)) this.closeMenu();
    },
    positionMenu() {
        const anchor = this.$el.querySelector('.admin-multiselect-input');
        const menu = this.$el.querySelector('.admin-multiselect-options');
        if (!anchor || !menu) return;

        positionViewportMenu(anchor, menu, 240, 8);
    },
    get filteredOptions() {
        const query = this.query.trim().toLowerCase();

        return query
            ? this.options.filter((option) => option.label.toLowerCase().includes(query))
            : this.options;
    },
    get selectedOptions() {
        return this.options.filter((option) => this.selected.includes(option.id));
    },
    isSelected(id) {
        return this.selected.includes(String(id));
    },
    toggle(id) {
        const value = String(id);
        this.selected = this.isSelected(value)
            ? this.selected.filter((selectedId) => selectedId !== value)
            : [...this.selected, value];
    },
    remove(id) {
        this.selected = this.selected.filter((selectedId) => selectedId !== String(id));
    },
    selectAll() {
        this.selected = this.options.map((option) => option.id);
    },
    clearAll() {
        this.selected = [];
    },
});

window.advancedAdminTools = (tools = [], plans = [], categoryOptions = []) => ({
    tools,
    plans,
    categoryOptions: categoryOptions.map(String),
    activeTab: window.location.hash.replace('#', '') || 'overview',
    search: '',
    category: '',
    status: '',
    pageSize: 20,
    currentPage: 1,
    selected: [],
    bulkAction: 'enable',
    bulkAccessMode: 'everyone',
    bulkPlanIds: [],
    bulkPlanOpen: false,
    bulkPlanQuery: '',
    drawerOpen: false,
    planOpen: false,
    planQuery: '',
    dropdownOpen: null,
    dropdownStyle: {},
    planMenuStyle: {},
    dropdownIndex: 0,
    saving: false,
    saveError: '',
    saveSuccess: '',
    formSnapshot: '',
    previousBodyOverflow: '',
    accessOptions: [
        { value: 'everyone', label: 'Everyone' },
        { value: 'registered', label: 'Registered users' },
        { value: 'premium', label: 'Premium users' },
        { value: 'plans', label: 'Selected subscription plans' },
        { value: 'disabled', label: 'Disabled' },
    ],
    form: { plan_ids: [] },
    iconNames: ['scissors', 'file-down', 'smartphone', 'layers-3', 'repeat-2', 'audio-lines', 'music-2', 'maximize-2', 'crop', 'rotate-cw', 'gauge', 'volume-2', 'sliders-horizontal', 'sparkles', 'image', 'captions', 'film', 'volume-x', 'info', 'wand-sparkles'],
    init() {
        window.addEventListener('hashchange', () => {
            const tab = window.location.hash.replace('#', '');
            if (['overview', 'tools', 'jobs', 'presets', 'limits', 'content', 'settings'].includes(tab)) this.activeTab = tab;
        });
        ['search', 'category', 'status', 'pageSize'].forEach((field) => {
            this.$watch(field, () => {
                this.currentPage = 1;
            });
        });
        this.$nextTick(() => hydrateIcons());
        this.repositionOpenMenus = () => {
            if (this.dropdownOpen) this.positionDropdown(this.dropdownOpen);
            if (this.planOpen) this.positionPlanMenu();
        };
        window.addEventListener('resize', this.repositionOpenMenus);
        window.addEventListener('scroll', this.repositionOpenMenus, true);
    },
    setTab(tab) {
        this.activeTab = tab;
        window.history.replaceState(null, '', `#${tab}`);
        this.$nextTick(() => hydrateIcons());
    },
    get categories() {
        return [...new Set(this.tools.map((tool) => tool.category))].sort();
    },
    get matchingTools() {
        const query = this.search.trim().toLowerCase();

        return this.tools.filter((tool) => {
            const matchesQuery = !query || `${tool.name} ${tool.description || ''} ${tool.category}`.toLowerCase().includes(query);
            const matchesCategory = !this.category || tool.category === this.category;
            const matchesStatus = !this.status || (this.status === 'enabled' ? tool.is_enabled : !tool.is_enabled);

            return matchesQuery && matchesCategory && matchesStatus;
        });
    },
    get filteredTools() {
        const start = (this.currentPage - 1) * this.pageSize;

        return this.matchingTools.slice(start, start + this.pageSize);
    },
    get pageCount() {
        return Math.max(1, Math.ceil(this.matchingTools.length / this.pageSize));
    },
    get pageStart() {
        return this.matchingTools.length ? ((this.currentPage - 1) * this.pageSize) + 1 : 0;
    },
    get pageEnd() {
        return Math.min(this.currentPage * this.pageSize, this.matchingTools.length);
    },
    get pageNumbers() {
        return Array.from({ length: this.pageCount }, (_, index) => index + 1);
    },
    previousPage() {
        this.currentPage = Math.max(1, this.currentPage - 1);
    },
    nextPage() {
        this.currentPage = Math.min(this.pageCount, this.currentPage + 1);
    },
    validIcon(icon) {
        return this.iconNames.includes(icon) ? icon : 'wand-sparkles';
    },
    accessLabel(access) {
        return { everyone: 'Everyone', registered: 'Registered', premium: 'Premium', plans: 'Selected plans', disabled: 'Disabled' }[access] || access;
    },
    toggle(id) {
        this.selected = this.selected.includes(id) ? this.selected.filter((value) => value !== id) : [...this.selected, id];
    },
    toggleAll(event) {
        const ids = this.filteredTools.map((tool) => tool.id);
        this.selected = event.target.checked ? [...new Set([...this.selected, ...ids])] : this.selected.filter((id) => !ids.includes(id));
    },
    openEdit(tool) {
        if (document.activeElement?.classList.contains('advanced-toggle')) {
            this.toggleEnabled(tool);

            return;
        }

        this.form = JSON.parse(JSON.stringify(tool));
        this.form.plan_ids = (this.form.plan_ids || []).map(Number);
        this.formSnapshot = this.serializedForm();
        this.planOpen = false;
        this.dropdownOpen = null;
        this.planQuery = '';
        this.saveError = '';
        this.saveSuccess = '';
        this.drawerOpen = true;
        this.$nextTick(() => this.$refs.drawerBody?.scrollTo({ top: 0, behavior: 'auto' }));
        this.previousBodyOverflow = document.body.style.overflow;
        document.body.classList.add('admin-drawer-open');
        document.body.dataset.adminModalLocked = 'true';
        this.$nextTick(() => hydrateIcons());
    },
    async toggleEnabled(tool) {
        if (tool._busy) return;

        const previous = tool.is_enabled;
        tool._busy = true;
        tool.is_enabled = !previous;

        try {
            const response = await fetch(tool.toggle_action, {
                method: 'PATCH',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({ is_enabled: tool.is_enabled }),
            });

            if (!response.ok) throw new Error('The tool status could not be updated.');
        } catch (error) {
            tool.is_enabled = previous;
            window.dispatchEvent(new CustomEvent('admin-toast', { detail: { type: 'error', message: error.message } }));
        } finally {
            tool._busy = false;
        }
    },
    closeEdit() {
        if (this.saving) return;
        this.drawerOpen = false;
        this.planOpen = false;
        this.dropdownOpen = null;
        this.saveError = '';
        this.saveSuccess = '';
        document.body.dataset.adminModalLocked = 'false';
        document.body.classList.remove('admin-drawer-open');
        document.body.style.overflow = this.previousBodyOverflow;
    },
    serializedForm() {
        return JSON.stringify({
            name: this.form.name || '',
            description: this.form.description || '',
            category: this.form.category || '',
            access_mode: this.form.access_mode || '',
            sort_order: Number(this.form.sort_order || 0),
            is_enabled: Boolean(this.form.is_enabled),
            show_on_landing: Boolean(this.form.show_on_landing),
            show_in_download_card: Boolean(this.form.show_in_download_card),
            plan_ids: [...(this.form.plan_ids || [])].map(Number).sort((a, b) => a - b),
        });
    },
    get hasChanges() {
        return this.serializedForm() !== this.formSnapshot;
    },
    toggleDropdown(name) {
        if (this.dropdownOpen === name) {
            this.dropdownOpen = null;
            return;
        }

        this.closePlanMenu();
        this.dropdownOpen = name;
        this.dropdownIndex = 0;
        this.$nextTick(() => this.positionDropdown(name));
    },
    closeDropdown(name) {
        if (this.dropdownOpen === name) this.dropdownOpen = null;
    },
    closeDropdowns() {
        this.dropdownOpen = null;
        this.closePlanMenu();
    },
    dropdownOptions(name) {
        return name === 'category' ? this.categoryOptions : this.accessOptions;
    },
    selectDropdown(name, value) {
        if (name === 'category') this.form.category = value;
        if (name === 'access') {
            this.form.access_mode = value;
            if (value !== 'plans') this.form.plan_ids = [];
        }
        this.dropdownOpen = null;
    },
    positionDropdown(name) {
        const button = this.$refs[`${name}Button`];
        const menu = this.$refs[`${name}Menu`];
        if (!button || !menu) return;

        positionViewportMenu(button, menu, 260, 6);

        this.dropdownStyle = {
            left: menu.style.left,
            top: menu.style.top,
            width: menu.style.width,
            maxHeight: menu.style.maxHeight,
        };
    },
    handleDropdownKeydown(name, event) {
        const options = this.dropdownOptions(name);
        if (event.key === 'Escape') {
            event.preventDefault();
            this.dropdownOpen = null;
            return;
        }
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            this.dropdownOpen = name;
            this.dropdownIndex = Math.max(0, Math.min(options.length - 1, this.dropdownIndex + (event.key === 'ArrowDown' ? 1 : -1)));
            this.$nextTick(() => {
                this.positionDropdown(name);
                this.$refs[`${name}Menu`]?.querySelectorAll('button')[this.dropdownIndex]?.focus();
            });
            return;
        }
        if (event.key === 'Enter' && this.dropdownOpen === name) {
            event.preventDefault();
            const option = options[this.dropdownIndex];
            if (option) this.selectDropdown(name, name === 'category' ? option : option.value);
        }
    },
    togglePlanMenu() {
        if (this.planOpen) {
            this.closePlanMenu();
            return;
        }
        this.dropdownOpen = null;
        this.planOpen = true;
        this.$nextTick(() => {
            this.positionPlanMenu();
            this.$refs.planMenu?.querySelector('input')?.focus();
        });
    },
    closePlanMenu() {
        this.planOpen = false;
    },
    positionPlanMenu() {
        const button = this.$refs.planButton;
        const menu = this.$refs.planMenu;
        if (!button || !menu) return;

        const anchor = button.closest('.advanced-plan-multiselect') || button;
        positionViewportMenu(anchor, menu, 260, 6);

        this.planMenuStyle = {
            left: menu.style.left,
            top: menu.style.top,
            width: menu.style.width,
            maxHeight: menu.style.maxHeight,
        };
    },
    get filteredPlans() {
        const query = this.planQuery.trim().toLowerCase();

        return query ? this.plans.filter((plan) => plan.label.toLowerCase().includes(query)) : this.plans;
    },
    async saveTool(event) {
        if (this.saving || !this.hasChanges) return;
        if (this.form.access_mode === 'plans' && !(this.form.plan_ids || []).length) {
            this.saveError = 'Select at least one eligible subscription plan.';
            return;
        }

        this.saving = true;
        this.saveError = '';
        this.saveSuccess = '';
        const body = new FormData(event.target);

        try {
            const response = await fetch(this.form.action, {
                method: 'POST',
                body,
                headers: {
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                credentials: 'same-origin',
            });
            const payload = await response.json();
            if (!response.ok) throw new Error(Object.values(payload.errors || {})[0]?.[0] || payload.message || 'The tool settings could not be saved.');

            const updated = payload.tool;
            const index = this.tools.findIndex((tool) => Number(tool.id) === Number(updated.id));
            if (index !== -1) this.tools.splice(index, 1, updated);
            this.form = JSON.parse(JSON.stringify(updated));
            this.form.plan_ids = (this.form.plan_ids || []).map(Number);
            this.formSnapshot = this.serializedForm();
            this.saveSuccess = payload.message || 'Changes saved.';
            this.$nextTick(() => hydrateIcons());
            window.dispatchEvent(new CustomEvent('admin-toast', { detail: { type: 'success', message: this.saveSuccess } }));
        } catch (error) {
            this.saveError = error.message;
            window.dispatchEvent(new CustomEvent('admin-toast', { detail: { type: 'error', message: this.saveError } }));
        } finally {
            this.saving = false;
        }
    },
    planLabel(id) {
        return this.plans.find((plan) => Number(plan.id) === Number(id))?.label || 'Plan';
    },
    togglePlan(id) {
        const value = Number(id);
        this.form.plan_ids = this.form.plan_ids.includes(value) ? this.form.plan_ids.filter((planId) => planId !== value) : [...this.form.plan_ids, value];
    },
    removePlan(id) {
        this.form.plan_ids = this.form.plan_ids.filter((planId) => Number(planId) !== Number(id));
    },
    selectAllPlans() {
        this.form.plan_ids = this.plans.map((plan) => Number(plan.id));
    },
    clearPlans() {
        this.form.plan_ids = [];
    },
    toggleBulkPlan(id) {
        const value = Number(id);
        this.bulkPlanIds = this.bulkPlanIds.includes(value)
            ? this.bulkPlanIds.filter((planId) => planId !== value)
            : [...this.bulkPlanIds, value];
    },
    selectAllBulkPlans() {
        this.bulkPlanIds = this.plans.map((plan) => Number(plan.id));
    },
    clearBulkPlans() {
        this.bulkPlanIds = [];
    },
});

window.marketingShell = () => ({
    mobileMenu: false,
    ...createThemeState('viddownloader-marketing-theme'),

    init() {
        this.initTheme();
    },
});

window.advancedMediaTool = (config = {}) => ({
    file: null,
    sourceMode: 'upload',
    sourceUrl: config.sourceUrl || '',
    previewUrl: '',
    sourceAnalysis: null,
    sourceAnalysisError: '',
    sourceAnalysisLoading: false,
    sourceAnalysisInFlightUrl: '',
    sourceAnalysisAbortController: null,
    sourceAnalysisTimer: null,
    outputFormat: '',
    settings: { ...(config.initialSettings || {}) },
    busy: false,
    error: '',
    job: null,
    statusUrl: '',
    cancelUrl: '',
    fileUrl: '',
    pollTimer: null,
    pollFailures: 0,
    requestToken: 0,
    stages: [
        { key: 'analyzing', label: 'Analyzing media' },
        { key: 'retrieving', label: 'Retrieving media' },
        { key: 'processing', label: 'Processing media' },
        { key: 'finalizing', label: 'Finalizing output' },
    ],
    buttonLabel: config.buttonLabel || 'Process Media',
    processingLabel: config.processingLabel || 'Processing media...',
    init() {
        if (this.sourceUrl) this.sourceMode = 'url';
        if (this.sourceUrl) this.scheduleSourceAnalysis(0);
        this.$nextTick(() => hydrateIcons());
    },
    normalizeUrl(value) {
        return normalizeMediaUrl(value);
    },
    get sourcePlatform() {
        if (!this.sourceUrl) return null;
        try {
            const host = new URL(this.sourceUrl).hostname.toLowerCase().replace(/^www\./, '');
            const platforms = Array.isArray(window.viddownloaderPlatforms) ? window.viddownloaderPlatforms : [];

            return platforms.map((platform) => ({
                ...platform,
                hosts: [platform.domain, ...(Array.isArray(platform.domain_aliases) ? platform.domain_aliases : [])].filter(Boolean).map((domain) => String(domain).toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/$/, '')),
                class: platform.tone || String(platform.name || 'platform').toLowerCase().replace(/[^a-z0-9]+/g, '-'),
            })).find((platform) => platform.hosts.some((domain) => host === domain || host.endsWith(`.${domain}`))) ?? null;
        } catch {
            return null;
        }
    },
    handleSourceUrlInput() {
        const normalized = this.normalizeUrl(this.sourceUrl);
        if (normalized !== this.sourceUrl) this.sourceUrl = normalized;
        this.resetSourceAnalysis();
        this.scheduleSourceAnalysis(350);
    },
    handleSourceUrlPaste() {
        window.setTimeout(() => {
            this.sourceUrl = this.normalizeUrl(this.sourceUrl);
            this.resetSourceAnalysis();
            this.scheduleSourceAnalysis(0);
        }, 0);
    },
    async pasteSourceUrl() {
        try {
            if (!navigator.clipboard?.readText) throw new Error('Clipboard unavailable');
            this.sourceUrl = this.normalizeUrl(await navigator.clipboard.readText());
            this.resetSourceAnalysis();
            this.scheduleSourceAnalysis(0);
        } catch {
            this.sourceAnalysisError = 'Clipboard access was blocked. Paste the URL manually.';
        }
    },
    clearSourceUrl() {
        window.clearTimeout(this.sourceAnalysisTimer);
        this.sourceAnalysisAbortController?.abort();
        this.sourceUrl = '';
        this.resetSourceAnalysis();
        this.$refs.sourceUrl?.focus();
    },
    resetSourceAnalysis() {
        this.sourceAnalysisAbortController?.abort();
        this.sourceAnalysis = null;
        this.sourceAnalysisError = '';
        this.sourceAnalysisLoading = false;
        this.sourceAnalysisInFlightUrl = '';
    },
    scheduleSourceAnalysis(delay = 350) {
        window.clearTimeout(this.sourceAnalysisTimer);
        const requestedUrl = this.normalizeUrl(this.sourceUrl);
        if (!requestedUrl || !/^https?:\/\//i.test(requestedUrl)) return;
        this.sourceAnalysisTimer = window.setTimeout(() => {
            if (this.normalizeUrl(this.sourceUrl) === requestedUrl) this.analyzeSource(requestedUrl);
        }, delay);
    },
    async analyzeSource(requestedUrl) {
        if (!requestedUrl || this.sourceAnalysisInFlightUrl === requestedUrl) return;
        this.sourceAnalysisAbortController?.abort();
        const controller = new AbortController();
        this.sourceAnalysisAbortController = controller;
        this.sourceAnalysisInFlightUrl = requestedUrl;
        this.sourceAnalysisLoading = true;
        this.sourceAnalysisError = '';
        const timeout = window.setTimeout(() => controller.abort(), 30000);
        try {
            const response = await fetch('/downloads/analyze', {
                method: 'POST',
                headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({ url: requestedUrl }),
                signal: controller.signal,
            });
            const payload = await response.json();
            if (!response.ok || payload.status === 'error') throw new Error(payload.message || 'The source could not be analyzed.');
            if (this.normalizeUrl(this.sourceUrl) !== requestedUrl) return;
            this.sourceAnalysis = payload.data || null;
            this.applySourceDefaults(this.sourceAnalysis);
        } catch (exception) {
            if (exception.name !== 'AbortError' && this.normalizeUrl(this.sourceUrl) === requestedUrl) this.sourceAnalysisError = exception.message || 'The source could not be analyzed.';
        } finally {
            window.clearTimeout(timeout);
            if (this.sourceAnalysisInFlightUrl === requestedUrl) {
                this.sourceAnalysisInFlightUrl = '';
                this.sourceAnalysisLoading = false;
            }
        }
    },
    applySourceDefaults(metadata) {
        const duration = Number(metadata?.duration || 0);
        const width = Number(metadata?.video?.width || metadata?.width || 0);
        const height = Number(metadata?.video?.height || metadata?.height || 0);
        if (duration > 0 && Object.prototype.hasOwnProperty.call(this.settings, 'end')) this.settings.end = duration;
        if (width > 0 && height > 0) {
            if (Object.prototype.hasOwnProperty.call(this.settings, 'width')) this.settings.width = width;
            if (Object.prototype.hasOwnProperty.call(this.settings, 'height')) this.settings.height = height;
        }
        if (duration > 0 && Object.prototype.hasOwnProperty.call(this.settings, 'timestamp')) this.settings.timestamp = 0;
    },
    inspectLocalFile(file) {
        if (!file || !file.type.startsWith('video/')) return;
        const url = URL.createObjectURL(file);
        const media = document.createElement('video');
        media.preload = 'metadata';
        media.onloadedmetadata = () => {
            this.sourceAnalysis = { title: file.name, duration: media.duration, video: { width: media.videoWidth, height: media.videoHeight }, local: true };
            this.applySourceDefaults(this.sourceAnalysis);
            URL.revokeObjectURL(url);
        };
        media.onerror = () => URL.revokeObjectURL(url);
        media.src = url;
    },
    selectFile(event) {
        this.file = event.target.files?.[0] ?? null;
        this.error = '';
        this.previewUrl = this.file && this.file.type.startsWith('video/') ? URL.createObjectURL(this.file) : '';
        this.inspectLocalFile(this.file);
    },
    selectDrop(event) {
        const file = event.dataTransfer.files?.[0];
        if (!file) return;
        this.file = file;
        this.$refs.file.files = event.dataTransfer.files;
        this.error = '';
        this.previewUrl = file.type.startsWith('video/') ? URL.createObjectURL(file) : '';
        this.inspectLocalFile(file);
    },
    clearFile() {
        if (this.previewUrl) URL.revokeObjectURL(this.previewUrl);
        this.file = null;
        this.previewUrl = '';
        this.resetSourceAnalysis();
        if (this.$refs.file) this.$refs.file.value = '';
    },
    formatBytes(bytes) {
        if (!Number.isFinite(bytes) || bytes < 1) return 'Unknown size';
        const units = ['B', 'KB', 'MB', 'GB'];
        const index = Math.min(Math.floor(Math.log(bytes) / Math.log(1024)), units.length - 1);

        return (bytes / (1024 ** index)).toFixed(index ? 1 : 0) + ' ' + units[index];
    },
    get canSubmit() {
        const active = ['queued', 'processing'].includes(this.job?.status);

        return !active && (this.sourceMode === 'url' ? Boolean(this.sourceUrl) : Boolean(this.file));
    },
    async submit() {
        if (!this.canSubmit || this.busy || !config.canUse) return;
        const token = ++this.requestToken;
        this.busy = true;
        this.error = '';
        this.job = null;
        this.pollFailures = 0;
        window.clearTimeout(this.pollTimer);
        const body = new FormData(this.$refs.form);
        if (this.file) body.set('media', this.file);
        try {
            const response = await fetch(config.storeUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '', 'X-Requested-With': 'XMLHttpRequest' }, body });
            const payload = await response.json();
            if (!response.ok) throw new Error(payload.message || 'The media job could not be started.');
            if (token !== this.requestToken) return;
            this.job = payload.job;
            this.statusUrl = payload.status_url;
            this.cancelUrl = payload.cancel_url;
            this.fileUrl = payload.file_url;
            this.poll();
        } catch (exception) {
            this.error = exception.message || 'The media job could not be started.';
        } finally {
            this.busy = false;
        }
    },
    poll() {
        window.clearTimeout(this.pollTimer);
        if (!this.statusUrl) return;
        this.pollTimer = window.setTimeout(async () => {
            try {
                const response = await fetch(this.statusUrl, { headers: { Accept: 'application/json' } });
                const payload = await response.json().catch(() => ({}));
                if (!response.ok) {
                    const failure = new Error(payload.message || (response.status === 403 ? 'The processing authorization is invalid or expired. Please start again.' : 'Status could not be loaded.'));
                    failure.status = response.status;
                    throw failure;
                }
                if (!this.statusUrl || payload.job.uuid !== this.job?.uuid) return;
                this.pollFailures = 0;
                this.job = payload.job;
                if (['queued', 'processing'].includes(this.job.status)) this.poll();
                if (this.job.status === 'failed') this.error = this.job.error || 'The media processing failed.';
            } catch (exception) {
                if (exception?.status === 401 || exception?.status === 403) {
                    window.clearTimeout(this.pollTimer);
                    this.statusUrl = '';
                    this.cancelUrl = '';
                    this.fileUrl = '';
                    this.job = this.job ? { ...this.job, status: 'failed', stage: 'failed', error: exception.message } : null;
                    this.error = exception.message;
                    return;
                }
                this.pollFailures++;
                if (this.pollFailures < 4 && ['queued', 'processing'].includes(this.job?.status)) {
                    this.pollTimer = window.setTimeout(() => this.poll(), 1500);
                } else {
                    this.error = exception.message || 'Status could not be loaded.';
                }
            }
        }, 1000);
    },
    async cancel() {
        if (!this.cancelUrl) return;
        await fetch(this.cancelUrl, { method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '' } });
        this.requestToken++;
        this.job = { ...this.job, status: 'cancelled', stage: 'cancelled', progress: Math.min(Number(this.job?.progress || 0), 99) };
        window.clearTimeout(this.pollTimer);
    },
    resetJob() {
        window.clearTimeout(this.pollTimer);
        this.job = null;
        this.statusUrl = '';
        this.cancelUrl = '';
        this.fileUrl = '';
        this.error = '';
        this.pollFailures = 0;
    },
    retry() {
        if (!this.job || this.job.status !== 'failed') return;
        this.resetJob();
        this.submit();
    },
    formatElapsed(seconds, pending = false) {
        if (!Number.isFinite(Number(seconds)) || Number(seconds) < 0) return pending ? '—' : '0 sec';
        const value = Math.round(Number(seconds));
        if (value < 60) return value + ' sec';
        return Math.floor(value / 60) + 'm ' + (value % 60) + 's';
    },
    formatSpeed(bytes) {
        if (!Number.isFinite(Number(bytes)) || Number(bytes) <= 0) return '—';
        return this.formatBytes(Number(bytes)) + '/s';
    },
    formatTransfer(downloaded, total) {
        if (!Number.isFinite(Number(downloaded)) || Number(downloaded) <= 0) return '—';
        const value = this.formatBytes(Number(downloaded));
        return Number(total) > 0 ? value + ' / ' + this.formatBytes(Number(total)) : value;
    },
    stageIndex(key) {
        return this.stages.findIndex((stage) => stage.key === key);
    },
    stageState(key) {
        if (!this.job) return 'is-pending';
        if (this.job.status === 'failed') {
            return this.stageIndex(key) < this.stageIndex(this.job.stage) ? 'is-complete' : (key === this.job.stage ? 'is-active' : 'is-pending');
        }
        if (this.job.status === 'completed') return 'is-complete';
        const current = this.stageIndex(this.job.stage === 'starting' || this.job.stage === 'queued' ? 'analyzing' : this.job.stage);
        const index = this.stageIndex(key);

        return index < current ? 'is-complete' : (index === current ? 'is-active' : 'is-pending');
    },
    stageStatus(key) {
        const state = this.stageState(key);
        return state === 'is-complete' ? 'Completed' : (state === 'is-active' ? 'In progress' : 'Pending');
    },
    get statusLabel() {
        if (this.job?.status === 'completed') return 'Ready to download';
        if (this.job?.status === 'failed') return 'Processing failed';
        if (this.job?.status === 'cancelled') return 'Processing cancelled';
        return 'Downloading...';
    },
});

window.advancedMediaBatch = (config = {}) => ({
    rawUrls: '',
    importFile: null,
    items: [],
    selectedIds: [],
    commonFormat: 'mp4',
    batchUuid: '',
    batchStatus: '',
    progress: 0,
    busy: false,
    error: '',
    clipboardState: '',
    async pasteUrls() {
        try {
            if (!navigator.clipboard?.readText) throw new Error('Clipboard unavailable');
            this.rawUrls = String(await navigator.clipboard.readText()).split(/\r?\n/).map((url) => normalizeMediaUrl(url)).filter(Boolean).join('\n');
            this.clipboardState = 'pasted';
            window.setTimeout(() => { this.clipboardState = ''; }, 1600);
        } catch {
            this.error = 'Clipboard access was blocked. Paste the URLs manually.';
        }
    },
    pollTimer: null,
    async analyze() {
        if (this.busy || (!this.rawUrls.trim() && !this.importFile) || !config.canUse) return;
        this.busy = true;
        this.error = '';
        const body = new FormData();
        body.append('urls', this.rawUrls);
        if (this.importFile) body.append('import', this.importFile);
        try {
            const response = await this.request(config.analyzeUrl, { method: 'POST', body });
            this.batchUuid = response.batch.uuid;
            this.batchStatus = response.batch.status;
            this.items = response.items.map((item) => ({ ...item, format: 'mp4', format_id: item.video_options?.[0]?.value || '' }));
            this.selectedIds = this.items.filter((item) => item.status === 'ready').map((item) => item.id);
            this.pollStatus();
        } catch (exception) {
            this.error = exception.message || 'The URLs could not be analyzed.';
        } finally {
            this.busy = false;
        }
    },
    qualityOptions(item) {
        return item.format === 'mp3' ? (item.audio_options || []) : (item.video_options || []);
    },
    selectFormat(item) {
        item.format_id = this.qualityOptions(item)[0]?.value || '';
    },
    applyCommonFormat() {
        this.items.filter((item) => ['ready', 'failed'].includes(item.status)).forEach((item) => { item.format = this.commonFormat; this.selectFormat(item); });
    },
    async startSelected() {
        if (this.busy || !this.batchUuid || this.selectedIds.length === 0) return;
        this.busy = true;
        this.error = '';
        try {
            await this.request(config.startUrl, { method: 'POST', body: JSON.stringify({ batch_uuid: this.batchUuid, item_ids: this.selectedIds, settings: { format: this.commonFormat, items: Object.fromEntries(this.items.map((item) => [item.id, { format: item.format, format_id: item.format_id }])) } }), json: true });
            this.pollStatus();
        } catch (exception) {
            this.error = exception.message || 'The selected items could not be queued.';
        } finally {
            this.busy = false;
        }
    },
    async cancel(item) { await this.action(config.cancelTemplate, item, 'POST'); },
    async retry(item) { await this.action(config.retryTemplate, item, 'POST'); },
    async remove(item) { await this.action(config.removeTemplate, item, 'DELETE'); },
    async action(template, item, method) {
        try { await this.request(this.itemUrl(template, item), { method }); this.pollStatus(); } catch (exception) { this.error = exception.message || 'The item could not be updated.'; }
    },
    fileUrl(item) { return this.itemUrl(config.fileTemplate, item); },
    itemUrl(template, item) { return template.replace('__BATCH__', this.batchUuid).replace('__ITEM__', item.id); },
    get zipUrl() { return config.zipTemplate.replace('__BATCH__', this.batchUuid); },
    get completedCount() { return this.items.filter((item) => item.status === 'completed').length; },
    async pollStatus() {
        window.clearTimeout(this.pollTimer);
        if (!this.batchUuid) return;
        this.pollTimer = window.setTimeout(async () => {
            try {
                const payload = await this.request(config.statusTemplate.replace('__BATCH__', this.batchUuid), { method: 'GET' });
                this.batchStatus = payload.batch.status;
                this.progress = Number(payload.batch.progress || 0);
                this.items = payload.items.map((item) => { const old = this.items.find((candidate) => candidate.id === item.id); return { ...old, ...item, format: old?.format || 'mp4', format_id: old?.format_id || item.video_options?.[0]?.value || '' }; });
                if (['queued', 'processing'].includes(this.batchStatus) || this.items.some((item) => ['queued', 'processing'].includes(item.status))) this.pollStatus();
            } catch (exception) { this.error = exception.message || 'Batch status could not be loaded.'; }
        }, 1000);
    },
    async request(url, options = {}) {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' };
        if (options.json) { headers['Content-Type'] = 'application/json'; }
        const response = await fetch(url, { ...options, headers: { ...headers, ...(options.headers || {}) } });
        const payload = await response.json();
        if (!response.ok) throw new Error(payload.message || Object.values(payload.errors || {})?.[0]?.[0] || 'The request could not be completed.');
        return payload;
    },
});

window.contactForm = (initialToken = null, initialExpiry = 0) => ({
    submitting: false,
    verifying: false,
    showOtp: Boolean(initialToken),
    token: initialToken,
    expiresAt: Number(initialExpiry || 0),
    code: '',
    error: '',
    cooldown: 0,
    timer: null,

    init() {
        this.syncCooldown();
        this.timer = window.setInterval(() => this.syncCooldown(), 1000);
    },

    syncCooldown() {
        this.cooldown = Math.max(0, Math.ceil((this.expiresAt * 1000 - Date.now()) / 1000));
    },

    async submit() {
        if (this.submitting) return;
        this.submitting = true;
        this.error = '';
        try {
            const captcha = this.$refs.form.querySelector('[name="captcha_token"]');
            const captchaResponse = document.querySelector('[name="cf-turnstile-response"], [name="g-recaptcha-response"]');
            if (captcha && captchaResponse) captcha.value = captchaResponse.value;
            const response = await fetch(this.$refs.form.action, { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: new FormData(this.$refs.form) });
            const payload = await response.json();
            if (! response.ok) throw new Error(payload.message || Object.values(payload.errors || {})?.[0]?.[0] || 'Please check your details and try again.');
            this.token = payload.token;
            this.expiresAt = Number(payload.expires_at);
            this.showOtp = true;
        } catch (error) {
            this.error = error.message;
        } finally {
            this.submitting = false;
        }
    },

    async verify() {
        if (this.verifying) return;
        this.verifying = true;
        this.error = '';
        try {
            const response = await fetch('/contact/verify', { method: 'POST', headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: JSON.stringify({ token: this.token, code: this.code }) });
            const payload = await response.json();
            if (! response.ok) throw new Error(payload.message || Object.values(payload.errors || {})?.[0]?.[0] || 'That code could not be verified.');
            window.location.href = `${window.location.pathname}?contact=success&reference=${encodeURIComponent(payload.reference)}`;
        } catch (error) {
            this.error = error.message;
        } finally {
            this.verifying = false;
        }
    },

    async resend() {
        if (this.cooldown > 0 || this.submitting) return;
        this.submitting = true;
        this.error = '';
        try {
            const captcha = this.$refs.form.querySelector('[name="captcha_token"]');
            const captchaResponse = document.querySelector('[name="cf-turnstile-response"], [name="g-recaptcha-response"]');
            if (captcha && captchaResponse) captcha.value = captchaResponse.value;
            const response = await fetch('/contact/resend', { method: 'POST', headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' }, body: new FormData(this.$refs.form) });
            const payload = await response.json();
            if (! response.ok) throw new Error(payload.message || Object.values(payload.errors || {})?.[0]?.[0] || 'Please wait before requesting another code.');
            this.token = payload.token;
            this.expiresAt = Number(payload.expires_at);
        } catch (error) {
            this.error = error.message;
        } finally {
            this.submitting = false;
        }
    },

    destroy() { if (this.timer) window.clearInterval(this.timer); },
});

window.resendVerification = (availableAt = 0) => ({
    sending: false,
    cooldown: 0,
    timer: null,

    init() {
        this.sync();
        this.timer = window.setInterval(() => this.sync(), 1000);
    },

    sync() {
        this.cooldown = Math.max(0, Math.ceil((Number(availableAt) * 1000 - Date.now()) / 1000));
    },

    submit(event) {
        if (this.sending || this.cooldown > 0) {
            event.preventDefault();
            return;
        }

        this.sending = true;
    },

    destroy() {
        if (this.timer) window.clearInterval(this.timer);
    },
});

window.maintenanceCountdown = (targetTimestamp = null) => ({
    parts: { days: '00', hours: '00', minutes: '00', seconds: '00' },
    timer: null,
    init() {
        const target = Number(targetTimestamp) * 1000;
        const update = () => {
            const total = Math.floor(Math.max(0, target - Date.now()) / 1000);
            this.parts = {
                days: String(Math.floor(total / 86400)).padStart(2, '0'),
                hours: String(Math.floor((total % 86400) / 3600)).padStart(2, '0'),
                minutes: String(Math.floor((total % 3600) / 60)).padStart(2, '0'),
                seconds: String(total % 60).padStart(2, '0'),
            };
        };
        if (target) { update(); this.timer = window.setInterval(update, 1000); }
    },
    destroy() { if (this.timer) window.clearInterval(this.timer); },
});

window.statCounter = (target, numericValue, key, animate = true, duration = 900) => ({
    display: target,

    init(element) {
        if (!element || !(element instanceof Element)) return;

        if (! animate || numericValue === null || numericValue === undefined || window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            this.display = target;
            return;
        }

        const render = (value) => {
            if (key === 'success_rate') this.display = value.toFixed(1).replace(/\.0$/, '') + '%';
            else if (key === 'user_rating') this.display = value.toFixed(1) + '/5';
            else if (value >= 1000000) this.display = (value / 1000000).toFixed(1).replace(/\.0$/, '') + 'M+';
            else if (value >= 1000) this.display = (value / 1000).toFixed(1).replace(/\.0$/, '') + 'K+';
            else this.display = Math.round(value).toLocaleString();
        };

        let started = false;
        const start = () => {
            if (started) return;
            started = true;
            const beginning = performance.now();
            const tick = (now) => {
                const progress = Math.min(1, (now - beginning) / duration);
                const eased = 1 - Math.pow(1 - progress, 3);
                render(Number(numericValue) * eased);
                if (progress < 1) requestAnimationFrame(tick);
                else this.display = target;
            };
            requestAnimationFrame(tick);
        };

        if (!('IntersectionObserver' in window)) start();
        else {
            const observer = new IntersectionObserver((entries) => {
                if (entries.some((entry) => entry.isIntersecting)) {
                    start();
                    observer.disconnect();
                }
            }, { threshold: 0.25 });
            observer.observe(element);
        }
    },
});

window.ratingPopup = (settings = {}) => ({
    settings: {
        enabled: true,
        feedback_enabled: true,
        feedback_required: false,
        popup_heading: 'How was your experience?',
        popup_description: "We'd love to hear your feedback!",
        submit_label: 'Submit Rating',
        not_now_label: 'Not now',
        thank_you_heading: 'Thank you for your feedback!',
        thank_you_description: 'Your feedback helps us improve.',
        ...settings,
    },
    open: false,
    selected: 0,
    comment: '',
    submitting: false,
    success: false,
    error: '',
    labels: { 1: 'Very Poor', 2: 'Poor', 3: 'Average', 4: 'Good', 5: 'Excellent' },
    successTimer: null,

    init() {
        this.downloadCompleted = () => {
            if (! this.settings.auto_popup_enabled || localStorage.getItem('saveclipp-rating-dismissed') === new Date().toISOString().slice(0, 10)) return;
            window.setTimeout(() => this.openPopup(), Number(this.settings.popup_delay_ms || 0));
        };
        window.addEventListener('download-completed', this.downloadCompleted);
    },

    openPopup() {
        if (! this.settings.enabled) return;
        this.open = true;
        this.success = false;
        this.error = '';
        this.$nextTick(() => hydrateIcons());
    },

    closePopup() {
        this.open = false;
        this.selected = 0;
        this.comment = '';
        this.error = '';
        if (this.settings.auto_popup_enabled) localStorage.setItem('saveclipp-rating-dismissed', new Date().toISOString().slice(0, 10));
    },

    select(score) {
        this.selected = score;
        this.error = '';
    },

    async submit() {
        if (! this.selected || this.submitting) return;
        this.submitting = true;
        this.error = '';
        try {
            const response = await fetch(this.settings.endpoint, {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '' },
                body: JSON.stringify({ rating: this.selected, comment: this.comment }),
            });
            const payload = await response.json();
            if (! response.ok) throw new Error(payload.message || Object.values(payload.errors || {})?.[0]?.[0] || 'We could not save your rating.');
            this.success = true;
            const value = document.querySelector('[data-user-rating-value="true"]');
            if (value) value.textContent = payload.average === null ? 'No ratings yet' : `${Number(payload.average).toFixed(1)}/5`;
            window.setTimeout(() => this.closePopup(), 4000);
        } catch (error) {
            this.error = error.message;
        } finally {
            this.submitting = false;
        }
    },

    destroy() {
        if (this.successTimer) window.clearTimeout(this.successTimer);
        if (this.downloadCompleted) window.removeEventListener('download-completed', this.downloadCompleted);
    },
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-target]');
    if (!button) return;
    const target = document.getElementById(button.dataset.copyTarget);
    if (!target || !navigator.clipboard) return;
    try {
        await navigator.clipboard.writeText(target.textContent.trim());
        const original = button.innerHTML;
        button.innerHTML = 'Copied';
        setTimeout(() => { button.innerHTML = original; hydrateIcons(); }, 1400);
    } catch {
        button.innerHTML = 'Copy unavailable';
    }
});

document.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-copy-payment-reference]');
    if (!button || button.dataset.copyBusy === 'true') return;
    const value = button.dataset.copyValue || '';
    if (!value) return;
    button.dataset.copyBusy = 'true';
    const copyIcon = button.querySelector('[data-copy-icon]');
    const tooltip = button.querySelector('[data-copy-tooltip]');
    const originalIcon = copyIcon?.innerHTML || '';
    try {
        if (navigator.clipboard?.writeText) {
            await navigator.clipboard.writeText(value);
        } else {
            const helper = document.createElement('textarea');
            helper.value = value;
            helper.setAttribute('readonly', '');
            helper.style.position = 'fixed';
            helper.style.opacity = '0';
            document.body.appendChild(helper);
            helper.select();
            if (! document.execCommand('copy')) throw new Error('Clipboard unavailable');
            helper.remove();
        }
        button.classList.add('is-copied');
        button.setAttribute('aria-label', 'Transaction reference copied');
        if (copyIcon) copyIcon.innerHTML = '<i data-lucide="check"></i>';
        if (tooltip) tooltip.textContent = 'Copied!';
        hydrateIcons();
        window.dispatchEvent(new CustomEvent('admin-toast', { detail: { type: 'success', message: 'Transaction reference copied' } }));
        window.setTimeout(() => {
            button.classList.remove('is-copied');
            button.setAttribute('aria-label', 'Copy transaction reference');
            if (copyIcon) copyIcon.innerHTML = originalIcon;
            if (tooltip) tooltip.textContent = 'Copy';
            hydrateIcons();
            button.dataset.copyBusy = 'false';
        }, 2000);
    } catch {
        button.dataset.copyBusy = 'false';
        if (tooltip) {
            tooltip.textContent = 'Copy failed';
            button.classList.add('is-copied');
            window.setTimeout(() => { button.classList.remove('is-copied'); tooltip.textContent = 'Copy'; }, 1800);
        }
        window.dispatchEvent(new CustomEvent('admin-toast', { detail: { type: 'error', message: 'Unable to copy the transaction reference.' } }));
    }
});

document.addEventListener('click', (event) => {
    const play = event.target.closest?.('[data-source-preview-play]');
    if (play) {
        const preview = play.closest('[data-source-preview]');
        const poster = preview?.querySelector('[data-source-preview-poster]');
        const template = preview?.querySelector('[data-source-preview-template]');
        if (! preview || ! poster || ! template || preview.querySelector('.download-source-frame')) return;
        poster.hidden = true;
        preview.append(template.content.cloneNode(true));
        return;
    }

    const close = event.target.closest?.('[data-source-preview-close]');
    if (close) {
        const preview = close.closest('[data-source-preview]');
        preview?.querySelector('.download-source-frame')?.remove();
        const poster = preview?.querySelector('[data-source-preview-poster]');
        if (poster) poster.hidden = false;
    }
});

window.adminShell = () => ({
    sidebarOpen: false,
    ...createThemeState('viddownloader-admin-theme'),

    init() { this.initTheme(); },

    toggleSidebar() {
        this.sidebarOpen = ! this.sidebarOpen;
        this.$nextTick(() => hydrateIcons());
    },

    closeSidebar() {
        this.sidebarOpen = false;
    },
});

window.toastStack = () => ({
    boot() {
        document.querySelectorAll('.app-toast').forEach((toast) => {
            window.setTimeout(() => {
                toast.dispatchEvent(new CustomEvent('toast-dismiss'));
                toast.style.opacity = '0';
                toast.style.transform = 'translate3d(24px, -8px, 0)';
                window.setTimeout(() => toast.remove(), 350);
            }, 3000);
        });
        this.$nextTick(() => hydrateIcons());
    },
});

const modernSelectInstances = new Set();
const modernDateInstances = new Set();

const closeModernControls = (except = null) => {
    modernSelectInstances.forEach((instance) => {
        if (instance !== except) instance.close();
    });
    modernDateInstances.forEach((instance) => {
        if (instance !== except) instance.close();
    });
};

const createModernDatePicker = (input) => {
    if (!input || input.dataset.modernDateReady === 'true') return null;
    input.dataset.modernDateReady = 'true';
    input.type = 'text';
    input.inputMode = 'numeric';
    input.placeholder = input.placeholder || 'YYYY-MM-DD';
    input.autocomplete = 'off';

    const wrapper = document.createElement('span');
    wrapper.className = 'modern-date';
    input.parentNode.insertBefore(wrapper, input);
    wrapper.append(input);

    const toggle = document.createElement('button');
    toggle.type = 'button';
    toggle.className = 'modern-date-toggle';
    toggle.setAttribute('aria-label', 'Choose date');
    toggle.innerHTML = '<i data-lucide="calendar-days" aria-hidden="true"></i>';
    wrapper.append(toggle);

    const menu = document.createElement('div');
    menu.className = 'modern-date-menu';
    menu.hidden = true;
    menu.setAttribute('role', 'dialog');
    menu.setAttribute('aria-label', 'Date picker');
    wrapper.append(menu);

    const parseDate = (value) => {
        const match = String(value || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!match) return null;
        const date = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
        return date.getUTCFullYear() === Number(match[1]) && date.getUTCMonth() === Number(match[2]) - 1 && date.getUTCDate() === Number(match[3]) ? date : null;
    };
    const now = new Date();
    let calendarDate = parseDate(input.value) || new Date(Date.UTC(now.getFullYear(), now.getMonth(), 1));

    const instance = {
        close() {
            menu.hidden = true;
            wrapper.classList.remove('is-open');
            toggle.setAttribute('aria-expanded', 'false');
        },
        open() {
            closeModernControls(instance);
            menu.hidden = false;
            wrapper.classList.add('is-open');
            toggle.setAttribute('aria-expanded', 'true');
            render();
            positionMenu();
        },
        reposition() {
            if (!menu.hidden) positionMenu();
        },
    };

    const choose = (value) => {
        input.value = value;
        input.dispatchEvent(new Event('input', { bubbles: true }));
        input.dispatchEvent(new Event('change', { bubbles: true }));
        instance.close();
    };

    const render = () => {
        const year = calendarDate.getUTCFullYear();
        const month = calendarDate.getUTCMonth();
        const selected = parseDate(input.value)?.toISOString().slice(0, 10);
        const monthLabel = calendarDate.toLocaleDateString(undefined, { month: 'long', year: 'numeric', timeZone: 'UTC' });
        const firstDay = new Date(Date.UTC(year, month, 1)).getUTCDay();
        const daysInMonth = new Date(Date.UTC(year, month + 1, 0)).getUTCDate();
        const weekdays = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
        const days = [];

        for (let index = 0; index < firstDay; index += 1) days.push('<span class="modern-date-empty" aria-hidden="true"></span>');
        for (let day = 1; day <= daysInMonth; day += 1) {
            const value = `${year}-${String(month + 1).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
            days.push(`<button type="button" class="modern-date-day${value === selected ? ' is-selected' : ''}" data-date-value="${value}" aria-label="${value}"${value === selected ? ' aria-current="date"' : ''}>${day}</button>`);
        }

        menu.innerHTML = `<div class="modern-date-header"><button type="button" class="modern-date-nav" data-date-nav="previous" aria-label="Previous month"><i data-lucide="chevron-left"></i></button><strong>${monthLabel}</strong><button type="button" class="modern-date-nav" data-date-nav="next" aria-label="Next month"><i data-lucide="chevron-right"></i></button></div><div class="modern-date-weekdays">${weekdays.map((day) => `<span>${day}</span>`).join('')}</div><div class="modern-date-grid">${days.join('')}</div><button type="button" class="modern-date-today" data-date-today>Today</button>`;
        menu.querySelector('[data-date-nav="previous"]').addEventListener('click', () => { calendarDate = new Date(Date.UTC(year, month - 1, 1)); render(); });
        menu.querySelector('[data-date-nav="next"]').addEventListener('click', () => { calendarDate = new Date(Date.UTC(year, month + 1, 1)); render(); });
        menu.querySelector('[data-date-today]').addEventListener('click', () => { const today = new Date(); calendarDate = new Date(Date.UTC(today.getFullYear(), today.getMonth(), 1)); choose(`${today.getFullYear()}-${String(today.getMonth() + 1).padStart(2, '0')}-${String(today.getDate()).padStart(2, '0')}`); });
        menu.querySelectorAll('[data-date-value]').forEach((day) => day.addEventListener('click', () => choose(day.dataset.dateValue)));
        hydrateIcons();
    };

    const positionMenu = () => {
        const bounds = wrapper.getBoundingClientRect();
        const availableBelow = window.innerHeight - bounds.bottom - 12;
        const availableAbove = bounds.top - 12;
        const maxHeight = Math.min(320, Math.max(180, Math.max(availableBelow, availableAbove)));
        const menuHeight = Math.min(menu.scrollHeight || maxHeight, maxHeight);
        const opensUpward = availableBelow < menuHeight && availableAbove > availableBelow;
        const preferredTop = opensUpward ? bounds.top - menuHeight - 8 : bounds.bottom + 8;
        const top = Math.max(8, Math.min(preferredTop, window.innerHeight - menuHeight - 8));
        const width = Math.min(286, Math.max(220, Math.min(bounds.width, window.innerWidth - 16)));
        const left = Math.max(8, Math.min(bounds.left, window.innerWidth - width - 8));

        Object.assign(menu.style, {
            position: 'fixed',
            zIndex: '10000',
            left: `${left}px`,
            top: `${top}px`,
            width: `${width}px`,
            maxHeight: `${maxHeight}px`,
        });
    };

    toggle.setAttribute('aria-expanded', 'false');
    toggle.addEventListener('click', () => (menu.hidden ? instance.open() : instance.close()));
    input.addEventListener('click', () => { if (menu.hidden) instance.open(); });
    input.addEventListener('keydown', (event) => { if (event.key === 'Enter' || event.key === 'ArrowDown') { event.preventDefault(); instance.open(); } });
    input.addEventListener('focus', () => { const parsed = parseDate(input.value); if (parsed) calendarDate = new Date(Date.UTC(parsed.getUTCFullYear(), parsed.getUTCMonth(), 1)); });
    window.addEventListener('resize', instance.reposition);
    window.addEventListener('scroll', instance.reposition, true);
    modernDateInstances.add(instance);
    return instance;
};

const enhanceDateTimeInputs = () => {
    document.querySelectorAll('input[type="date"]:not([data-modernized])').forEach((input) => {
        input.dataset.modernized = 'true';
        createModernDatePicker(input);
    });

    document.querySelectorAll('input[type="datetime-local"]:not([data-modernized])').forEach((input) => {
        input.dataset.modernized = 'true';
        const wrapper = document.createElement('div');
        wrapper.className = 'modern-datetime';
        const date = document.createElement('input');
        date.type = 'text'; date.inputMode = 'numeric'; date.placeholder = 'YYYY-MM-DD'; date.setAttribute('aria-label', 'Date');
        const time = document.createElement('select'); time.setAttribute('aria-label', 'Time');
        for (let minutes = 0; minutes < 1440; minutes += 30) {
            const option = document.createElement('option');
            const hours = String(Math.floor(minutes / 60)).padStart(2, '0');
            const minute = String(minutes % 60).padStart(2, '0');
            option.value = `${hours}:${minute}`; option.textContent = `${hours}:${minute}`; time.append(option);
        }
        const initial = input.value || '';
        date.value = initial.slice(0, 10);
        time.value = initial.slice(11, 16) || '12:00';
        const sync = () => { input.value = date.value && time.value ? `${date.value}T${time.value}` : ''; input.dispatchEvent(new Event('change', { bubbles: true })); };
        date.addEventListener('input', sync); time.addEventListener('change', sync);
        wrapper.append(date, time); input.classList.add('sr-only'); input.tabIndex = -1; input.parentNode.insertBefore(wrapper, input); input.setAttribute('aria-hidden', 'true');
        createModernDatePicker(date);
    });
};

const enhanceSelectInputs = () => {
    document.querySelectorAll('select:not([data-modern-select])').forEach((select) => {
        if (select.multiple || select.dataset.nativeSelect === 'true') return;
        select.dataset.modernSelect = 'true';
        const existingHost = select.parentElement?.matches('.admin-select-wrap, .reference-select-shell') ? select.parentElement : null;
        const host = existingHost || document.createElement('span');
        host.classList.add('modern-select-host');
        if (! existingHost) {
            select.parentNode.insertBefore(host, select);
            host.append(select);
        }
        host.querySelectorAll(':scope > svg').forEach((icon) => icon.remove());
        select.classList.add('modern-select-native');
        select.setAttribute('aria-hidden', 'true');
        select.tabIndex = -1;

        const button = document.createElement('button');
        button.type = 'button';
        button.className = 'modern-select-button';
        button.setAttribute('aria-haspopup', 'listbox');
        button.setAttribute('aria-required', select.required ? 'true' : 'false');
        const label = document.createElement('span');
        label.className = 'modern-select-label';
        const arrow = document.createElement('i');
        arrow.dataset.lucide = 'chevron-down';
        arrow.setAttribute('aria-hidden', 'true');
        button.append(label, arrow);

        const menu = document.createElement('div');
        menu.className = 'modern-select-menu';
        if (select.dataset.menuWidth) menu.dataset.menuWidth = select.dataset.menuWidth;
        menu.hidden = true;
        menu.setAttribute('role', 'listbox');
        host.append(button, menu);

        const instance = {
            reposition() {
                if (!menu.hidden) positionMenu();
            },
            close() {
                menu.hidden = true;
                host.classList.remove('is-open');
                button.setAttribute('aria-expanded', 'false');
            },
            open() {
                closeModernControls(instance);
                menu.hidden = false;
                host.classList.add('is-open');
                button.setAttribute('aria-expanded', 'true');
                positionMenu();
                menu.querySelector('.is-current, .modern-select-option:not([disabled])')?.focus();
            },
        };

        const positionMenu = () => {
            positionViewportMenu(button, menu, 280, 8);
        };

        const refresh = () => {
            const options = [...select.options];
            const selected = options.find((option) => option.selected) || options[0];
            label.textContent = selected?.textContent?.trim() || 'Select an option';
            button.disabled = select.disabled;
            button.setAttribute('aria-label', select.getAttribute('aria-label') || select.name || label.textContent);
            button.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            const previousQuery = menu.querySelector('.modern-select-search')?.value || '';
            menu.innerHTML = '';
            const search = select.dataset.searchable === 'true' ? document.createElement('input') : null;
            if (search) {
                search.type = 'search';
                search.className = 'modern-select-search';
                search.placeholder = select.dataset.searchPlaceholder || 'Search...';
                search.value = previousQuery;
                search.setAttribute('aria-label', search.placeholder);
                search.addEventListener('input', refresh);
                menu.append(search);
            }
            const query = search?.value.trim().toLocaleLowerCase() || '';
            options.filter((option) => !query || option.textContent.trim().toLocaleLowerCase().includes(query)).forEach((option) => {
                const item = document.createElement('button');
                item.type = 'button';
                item.className = `modern-select-option${option.selected ? ' is-current' : ''}`;
                item.disabled = option.disabled;
                item.setAttribute('role', 'option');
                item.setAttribute('aria-selected', option.selected ? 'true' : 'false');
                item.dataset.value = option.value;
                item.innerHTML = `<span>${option.textContent.trim()}</span>${option.selected ? '<i data-lucide="check" aria-hidden="true"></i>' : ''}`;
                item.addEventListener('click', () => {
                    if (item.disabled) return;
                    select.value = option.value;
                    select.dispatchEvent(new Event('input', { bubbles: true }));
                    select.dispatchEvent(new Event('change', { bubbles: true }));
                    refresh();
                    instance.close();
                });
                item.addEventListener('keydown', (event) => {
                    if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    const enabled = [...menu.querySelectorAll('.modern-select-option:not([disabled])')];
                    const currentIndex = enabled.indexOf(item);
                    const nextIndex = event.key === 'Home' ? 0 : event.key === 'End' ? enabled.length - 1 : (currentIndex + (event.key === 'ArrowDown' ? 1 : -1) + enabled.length) % enabled.length;
                    enabled[nextIndex]?.focus();
                });
                menu.append(item);
            });
            hydrateIcons();
        };

        button.setAttribute('aria-expanded', 'false');
        button.addEventListener('click', () => (menu.hidden ? instance.open() : instance.close()));
        button.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') instance.close();
            if (['ArrowDown', 'ArrowUp', 'Enter', ' '].includes(event.key)) { event.preventDefault(); instance.open(); }
        });
        select.addEventListener('change', refresh);
        window.addEventListener('resize', instance.reposition);
        window.addEventListener('scroll', instance.reposition, true);
        const observer = new MutationObserver(refresh);
        observer.observe(select, { attributes: true, childList: true, subtree: true });
        modernSelectInstances.add(instance);
        refresh();
    });
};

const initAdminModalBehavior = () => {
    if (! document.querySelector('.admin-modal, .admin-modal-backdrop[x-show], .admin-drawer[x-show]')) return;

    let activeModal = null;
    let restoreFocus = null;
    let lockedScrollbarWidth = 0;

    const getModal = () => [...document.querySelectorAll('.admin-modal, .admin-modal-backdrop[x-show], .admin-drawer[x-show]')]
        .filter((modal) => ! modal.closest('.admin-modal') || modal.classList.contains('admin-modal'))
        .find((modal) => ! modal.hidden && getComputedStyle(modal).display !== 'none') ?? null;

    const getDialog = (modal) => modal?.querySelector('[role="dialog"], .admin-modal-card, .admin-modal-panel, .admin-drawer-panel');
    const getFocusable = (dialog) => dialog ? [...dialog.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])')].filter((element) => getComputedStyle(element).display !== 'none' && getComputedStyle(element).visibility !== 'hidden') : [];

    const lockScroll = () => {
        if (document.body.dataset.adminModalLocked === 'true') return;
        lockedScrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
        document.body.dataset.adminModalLocked = 'true';
        document.body.style.overflow = 'hidden';
        if (lockedScrollbarWidth > 0) document.body.style.paddingRight = `${lockedScrollbarWidth}px`;
    };

    const unlockScroll = () => {
        if (document.body.dataset.adminModalLocked !== 'true') return;
        delete document.body.dataset.adminModalLocked;
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
        lockedScrollbarWidth = 0;
    };

    const sync = () => {
        const nextModal = getModal();
        if (nextModal === activeModal) return;

        if (nextModal) {
            restoreFocus = document.activeElement instanceof HTMLElement ? document.activeElement : null;
            activeModal = nextModal;
            lockScroll();
            const dialog = getDialog(nextModal);
            if (dialog) {
                dialog.setAttribute('aria-modal', 'true');
                window.setTimeout(() => getFocusable(dialog)[0]?.focus(), 0);
            }
        } else {
            activeModal = null;
            unlockScroll();
            const focusTarget = restoreFocus;
            if (focusTarget && document.contains(focusTarget)) window.setTimeout(() => focusTarget.focus(), 0);
            restoreFocus = null;
        }
    };

    document.addEventListener('keydown', (event) => {
        if (! activeModal) return;
        const dialog = getDialog(activeModal);
        if (event.key === 'Escape') {
            event.preventDefault();
            activeModal.querySelector('[data-admin-modal-close], [data-close-ban], .admin-drawer-backdrop')?.click();
            return;
        }
        if (event.key !== 'Tab' || ! dialog) return;
        const focusable = getFocusable(dialog);
        if (! focusable.length) return;
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (! event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    });

    const observer = new MutationObserver(sync);
    observer.observe(document.body, { attributes: true, attributeFilter: ['hidden', 'style', 'class'], subtree: true });
    sync();
};

window.adTargetPicker = (initial = []) => ({
    selectedPages: initial || [],
    query: '',
    labels: {
        home: 'Homepage', pricing: 'Pricing', 'supported-sites': 'Supported Sites', blog: 'Blog listing', 'blog.detail': 'Blog articles', downloads: 'Download results', all: 'All eligible pages',
    },

    isSelected(page) {
        return this.selectedPages.includes(page);
    },

    toggle(page) {
        this.selectedPages = this.isSelected(page) ? this.selectedPages.filter((item) => item !== page) : [...this.selectedPages, page];
    },

    remove(page) {
        this.selectedPages = this.selectedPages.filter((item) => item !== page);
    },

    selectAll() {
        this.selectedPages = Object.keys(this.labels);
    },

    clearAll() {
        this.selectedPages = [];
    },
});

window.bulkSelect = (ids = []) => ({
    selected: [],
    ids,

    toggle(id) {
        const value = String(id);
        this.selected = this.selected.includes(value) ? this.selected.filter((item) => item !== value) : [...this.selected, value];
    },

    toggleAll(event) {
        this.selected = event.target.checked ? this.ids.map(String) : [];
    },

    isSelected(id) {
        return this.selected.includes(String(id));
    },

    isAllSelected() {
        return this.ids.length > 0 && this.selected.length === this.ids.length;
    },

    isIndeterminate() {
        return this.selected.length > 0 && ! this.isAllSelected();
    },

    submit(action, form) {
        if (! this.selected.length) return;
        const verb = action === 'delete' ? 'delete' : action;
        if (! window.confirm(`${verb[0].toUpperCase()}${verb.slice(1)} ${this.selected.length} selected record${this.selected.length === 1 ? '' : 's'}?`)) return;
        form.querySelectorAll('input[name="ids[]"]').forEach((input) => input.remove());
        this.selected.forEach((id) => {
            const input = document.createElement('input');
            input.type = 'hidden'; input.name = 'ids[]'; input.value = id;
            form.appendChild(input);
        });
        form.querySelector('[name="action"]').value = action;
        form.submit();
    },
});

window.pricingToggle = (plans = []) => ({
    billing: 'monthly',
    plans,

    priceFor(name) {
        const plan = this.plans.find((item) => item.name === name);
        return this.billing === 'yearly' ? (plan?.annual_price ?? plan?.price ?? '0') : (plan?.monthly_price ?? plan?.price ?? '0');
    },

    periodFor(name) {
        const plan = this.plans.find((item) => item.name === name);
        return plan?.is_free ? 'forever' : (this.billing === 'yearly' ? 'year' : 'month');
    },
});

window.downloaderForm = (initialUrl = '', initialEntitlements = {}, initialCardSettings = window.viddownloaderCardSettings ?? {}, initialFormats = null) => ({
    url: initialUrl,
    openDropdown: null,
    dropdownDirection: 'down',
    mode: 'video',
    format: 'mp4',
    videoQuality: '',
    audioQuality: '',
    subtitleQuality: '',
    conversionVideoCodec: 'Automatic',
    conversionAudioQuality: 'Automatic',
    audioSettingsOpen: false,
    audioSampleRate: 'source',
    audioChannels: 'source',
    audioNormalize: false,
    urlTouched: false,
    state: 'idle',
    downloadState: 'idle',
    clipboardState: '',
    clientError: '',
    errorDetails: null,
    errorContext: '',
    downloadMessage: '',
    shareState: '',
    cardSettings: initialCardSettings || {},
    analysis: { video_options: [], audio_options: [] },
    analysisReady: false,
    playlistItemIndex: 0,
    playlistSelectedIndices: [],
    playlistSearch: '',
    playlistPerVideoSettings: false,
    playlistAdvancedOpen: false,
    playlistDevicePreset: '',
    playlistDevicePresets: window.viddownloaderPlaylistDevicePresets ?? [],
    playlistItemSettings: {},
    playlistBatchConfig: window.viddownloaderPlaylistBatch ?? null,
    playlistBatchUuid: '',
    playlistBatchStatusUrl: '',
    playlistBatchZipUrl: '',
    playlistBatchStatus: '',
    playlistBatchProgress: 0,
    playlistBatchItems: [],
    playlistBatchBusy: false,
    playlistBatchError: '',
    playlistLoadingMore: false,
    playlistBatchPollTimer: null,
    subtitleSearch: '',
    subtitleSourceFilter: 'all',
    subtitleShowAll: false,
    subtitleSelectedOptionIds: [],
    subtitlePreview: null,
    subtitlePreviewLoading: false,
    subtitlePreviewError: '',
    subtitlePlaybackTime: 0,
    subtitleAdvancedOpen: false,
    subtitleTimestamps: true,
    subtitleLineBreaks: 'preserve',
    subtitleCopyState: '',
    entitlements: initialEntitlements || {},
    lockedFeature: null,
    upgradeOpen: false,
    previewUrl: '',
    previewEmbedUrl: '',
    previewOpen: false,
    downloadUrl: '',
    statusUrl: '',
    cancelUrl: '',
    downloadJobId: '',
    downloadGeneration: 0,
    activeDownloadKey: '',
    pendingCancellation: null,
    downloadProgress: 0,
    downloadFileName: '',
    downloadFileSize: null,
    downloadStarted: false,
    downloadStage: '',
    downloadStats: { downloadedBytes: null, totalBytes: null, speedBytes: null, averageSpeedBytes: null, etaSeconds: null, elapsedSeconds: 0 },
    downloadPollingStartedAt: null,
    downloadStartInFlight: false,
    downloadSaveInFlight: false,
    downloadPollInFlight: false,
    autoAnalyzeTimer: null,
    downloadPollTimer: null,
    abortController: null,
    requestSequence: 0,
    lastAnalyzedUrl: '',
    analysisInFlightUrl: '',
    autoDownloadStarted: false,
    formats: Array.isArray(initialFormats) ? initialFormats : [
        { value: 'mp4', label: 'MP4', detail: 'Video', icon: 'video' },
        { value: 'mp3', label: 'MP3', detail: 'Audio', icon: 'music-2' },
    ],

    get quality() {
        if (this.format === 'mp3') return this.audioQuality;
        if (this.isSubtitleFormat(this.format)) return this.subtitleQuality;
        return this.videoQuality;
    },

    set quality(value) {
        if (this.format === 'mp3') this.audioQuality = value;
        else if (this.isSubtitleFormat(this.format)) this.subtitleQuality = value;
        else this.videoQuality = value;
    },

    init() {
        this.url = this.normalizeUrl(this.url);
        if (!this.formats.some((option) => option.value === this.format)) this.format = this.formats[0]?.value ?? '';
        if (String(this.cardSettings.download_card_preview_label ?? '').trim().toLowerCase() === 'free') {
            this.cardSettings = { ...this.cardSettings, download_card_preview_label: 'Preview' };
        }
        this.$watch('format', () => {
            this.quality = this.format === 'mp3'
                ? (this.preferredAudioOption()?.value ?? '')
                : (this.activeOptions[0]?.value ?? '');
            this.openDropdown = null;
            this.$nextTick(() => {
                hydrateIcons();
                this.updateResultMetaLabel();
            });
        });
        this.$watch('openDropdown', () => this.$nextTick(() => hydrateIcons()));
        this.$nextTick(() => {
            hydrateIcons();
            this.updateResultMetaLabel();
            this.syncThumbnailQuality();
        });
    },

    pulseMotion(selector = '.results-card') {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const element = this.$root?.querySelector(selector);
        if (!element) return;

        element.classList.remove('result-state-motion');
        void element.offsetWidth;
        element.classList.add('result-state-motion');
        window.setTimeout(() => element.classList.remove('result-state-motion'), 760);
    },

    get isValidUrl() {
        try {
            const parsed = new URL(this.url.trim());
            return ['http:', 'https:'].includes(parsed.protocol) && Boolean(parsed.hostname);
        } catch {
            return false;
        }
    },

    get detectedPlatform() {
        if (!this.isValidUrl) return null;
        const host = new URL(this.url.trim()).hostname.toLowerCase().replace(/^www\./, '');
        const configuredPlatforms = Array.isArray(window.viddownloaderPlatforms)
            ? window.viddownloaderPlatforms
                .filter((platform) => platform && platform.is_enabled !== false)
                .map((platform) => ({
                    ...platform,
                    hosts: [platform.domain, ...(Array.isArray(platform.domain_aliases) ? platform.domain_aliases : [])]
                        .filter(Boolean)
                        .map((domain) => String(domain).toLowerCase().replace(/^https?:\/\//, '').replace(/^www\./, '').replace(/\/$/, '')),
                    class: platform.tone || String(platform.name || 'platform').toLowerCase().replace(/[^a-z0-9]+/g, '-'),
                }))
            : [];
        return configuredPlatforms.find((platform) => platform.hosts.some((domain) => host === domain || host.endsWith(`.${domain}`))) ?? null;
    },

    get isBusy() {
        return ['detecting', 'analyzing', 'retrieving'].includes(this.state);
    },

    get canAnalyze() {
        return this.isValidUrl && !this.isBusy && !['preparing', 'processing'].includes(this.downloadState);
    },

    get isAnalyzing() {
        return this.isBusy;
    },

    get isReady() {
        return this.state === 'ready' && this.analysisReady;
    },

    get hasAnalysisError() {
        return this.state === 'error';
    },

    get hasDownloadError() {
        return this.downloadState === 'error';
    },

    get hasErrorState() {
        return this.hasAnalysisError || this.hasDownloadError;
    },

    get canRetryError() {
        return this.errorDetails?.retryable === true;
    },

    get analyzeButtonLabel() {
        if (this.isPlaylistInput && !this.isBusy) return this.canRetryError ? 'Try Again' : 'Analyze Playlist';

        return {
            detecting: 'Analyzing...',
            analyzing: 'Analyzing...',
            retrieving: 'Analyzing...',
            ready: 'Analyze Video',
            error: this.canRetryError ? 'Try Again' : 'Analyze Video',
        }[this.state] ?? 'Analyze Video';
    },

    get analysisStatusLabel() {
        return {
            detecting: 'Analyzing your video',
            analyzing: 'Analyzing your video',
            retrieving: 'Analyzing your video',
        }[this.state] ?? 'Analyzing your video';
    },

    get analysisStatusDescription() {
        return 'Retrieving video details and available download options.';
    },

    get downloadButtonLabel() {
        return {
            preparing: 'Downloading...',
            processing: this.downloadProgress > 0 ? `Downloading... ${Math.round(this.downloadProgress)}%` : 'Downloading...',
            complete: 'Save File',
            error: 'Try Again',
        }[this.downloadState] ?? 'Download File';
    },

    get selectedFormat() {
        return this.formats.find((option) => option.value === this.format) ?? this.formats[0];
    },

    get downloadModes() {
        const videoFormat = this.formats.find((option) => option.value !== 'mp3')?.value ?? null;
        const playlistAvailable = Boolean(this.isPlaylistInput || (this.analysis?.is_playlist && (this.analysis?.playlist_items?.length ?? 0)));
        const subtitleAvailable = this.subtitleAvailable;

        return [
            { value: 'video', label: 'Video', icon: 'video', format: videoFormat, available: videoFormat ? this.formatAvailable(videoFormat) : false },
            { value: 'audio', label: 'Audio (MP3)', icon: 'music-2', format: 'mp3', available: this.formatAvailable('mp3') },
            { value: 'playlist', label: 'Playlist', icon: 'list-video', format: videoFormat, available: playlistAvailable && Boolean(videoFormat) },
            { value: 'subtitle', label: 'Subtitle', icon: 'closed-caption', format: this.subtitleModeFormat, available: subtitleAvailable },
        ];
    },

    get availableOptions() {
        if (!this.analysis) return [];
        if (this.format === 'mp3') return this.analysis.audio_options ?? [];
        if (this.isSubtitleFormat(this.format)) return (this.analysis.subtitle_options ?? []).filter((option) => option.extension === this.format);
        return this.analysis.video_options ?? [];
    },

    get activeOptions() {
        return this.availableOptions;
    },

    get selectedQuality() {
        return this.activeOptions.find((option) => option.value === this.quality) ?? null;
    },

    get selectedPlaylistItem() {
        return this.analysis?.playlist_items?.[this.playlistItemIndex] ?? null;
    },

    get isPlaylistMode() {
        return this.mode === 'playlist' && Boolean(this.analysis?.is_playlist);
    },

    get isPlaylistInput() {
        return this.isPlaylistUrl(this.url);
    },

    get dynamicMixSeedUrl() {
        try {
            const source = new URL(this.url);
            const host = source.hostname.toLowerCase();
            const playlistId = source.searchParams.get('list') || '';
            let videoId = source.searchParams.get('v') || '';
            if (!videoId && host === 'youtu.be') videoId = source.pathname.split('/').filter(Boolean)[0] || '';
            if (!/^RD[A-Za-z0-9_-]*$/i.test(playlistId) || !/^[A-Za-z0-9_-]{6,}$/.test(videoId)) return '';

            return `https://www.youtube.com/watch?v=${encodeURIComponent(videoId)}`;
        } catch {
            return '';
        }
    },

    get filteredPlaylistItems() {
        const query = this.playlistSearch.trim().toLowerCase();

        return (this.analysis?.playlist_items ?? [])
            .map((item, index) => ({ ...item, playlistIndex: index }))
            .filter((item) => !query || `${item.title ?? ''} ${item.platform ?? ''}`.toLowerCase().includes(query));
    },

    get playlistSelectedItems() {
        return this.playlistSelectedIndices
            .map((index) => this.analysis?.playlist_items?.[index])
            .filter(Boolean);
    },

    get playlistSelectedDuration() {
        const seconds = this.playlistSelectedItems.reduce((total, item) => total + Number(item.duration || 0), 0);

        return seconds > 0 ? this.formatPlaylistDuration(seconds) : 'Unavailable';
    },

    get playlistAvailableCount() {
        return (this.analysis?.playlist_items ?? []).filter((item) => item?.availability_status === 'available' && this.playlistOptionList(item).length > 0).length;
    },

    get playlistTemporaryFailureCount() {
        return (this.analysis?.playlist_items ?? []).filter((item) => this.isTemporaryPlaylistItem(item)).length;
    },

    get playlistEstimatedSize() {
        const bytes = this.playlistSelectedItems.reduce((total, item, index) => {
            const option = this.playlistOptionForItem(item, this.playlistSelectedIndices[index]);
            return total + Number(option?.estimated_filesize || option?.filesize || option?.filesize_approx || 0);
        }, 0);

        return bytes > 0 ? `${this.formatBytes(bytes)} estimated` : 'Unavailable';
    },

    get playlistBatchActive() {
        return ['analyzing', 'queued', 'processing'].includes(this.playlistBatchStatus);
    },

    playlistOptionList(item, index = null) {
        if (item?.availability_status && item.availability_status !== 'available') return [];
        const setting = index === null ? null : this.playlistItemSettings[index];
        const requestedFormat = setting?.format || this.format;
        const hasItemOptions = Array.isArray(item?.video_options) || Array.isArray(item?.audio_options);
        if (requestedFormat === 'mp3') return hasItemOptions ? (item.audio_options ?? []) : this.audioOptions;

        const options = hasItemOptions ? (item.video_options ?? []) : this.videoOptions;

        return options;
    },

    isTemporaryPlaylistItem(item) {
        return item?.availability_status === 'temporary_error'
            || ['source_network_error', 'source_rate_limited', 'analysis_timeout', 'temporary_server_error'].includes(item?.error_code);
    },

    playlistItemStatusLabel(item) {
        if (item?.availability_status === 'available') return 'Available';
        if (this.isTemporaryPlaylistItem(item)) return 'Temporary error';
        if (['private_video', 'restricted_content', 'age_restricted'].includes(item?.error_code)) return 'Restricted';

        return 'Unavailable';
    },

    playlistOptionForItem(item, index = null) {
        const options = this.playlistOptionList(item, index);
        const setting = index === null ? null : this.playlistItemSettings[index];

        return options.find((option) => option.value === setting?.format_id)
            || options.find((option) => option.label === setting?.quality)
            || options[0]
            || null;
    },

    playlistFormatForItem(index) {
        return this.playlistItemSettings[index]?.format || this.format || 'mp4';
    },

    playlistQualityForItem(index) {
        const item = this.analysis?.playlist_items?.[index];

        return this.playlistOptionForItem(item, index)?.value || '';
    },

    formatPlaylistDuration(seconds) {
        const value = Math.max(0, Math.round(Number(seconds) || 0));
        const hours = Math.floor(value / 3600);
        const minutes = Math.floor((value % 3600) / 60);
        const remaining = value % 60;

        return hours > 0 ? `${hours}h ${minutes}m` : `${minutes}m ${remaining}s`;
    },

    initializePlaylistSettings(items = []) {
        const existing = this.playlistItemSettings || {};
        this.playlistItemSettings = Object.fromEntries(items.map((item, index) => {
            if (existing[index]) return [index, existing[index]];
            const format = item?.video_options?.length ? this.format : (item?.audio_options?.length ? 'mp3' : this.format);
            const option = format === 'mp3' ? item.audio_options?.[0] : this.playlistOptionList(item, index)[0];

            return [index, { format: format || 'mp4', format_id: option?.value || '', quality: option?.label || '' }];
        }));
    },

    async loadMorePlaylistItems() {
        if (this.playlistLoadingMore || !this.analysis?.playlist_has_more || !this.url) return;
        const currentItems = this.analysis.playlist_items ?? [];
        const wasAllSelected = this.playlistAllSelected;
        this.playlistLoadingMore = true;
        this.playlistBatchError = '';
        try {
            const payload = await this.playlistBatchRequest('/downloads/playlist-items', {
                method: 'POST',
                body: JSON.stringify({ url: this.url, playlist_offset: currentItems.length, playlist_limit: 20 }),
                json:…8603 tokens truncated…e_approx || 0);
        if (this.format === 'mp3') {
            const duration = Number(this.analysis?.duration || 0);
            const bitrate = Number(this.selectedQuality?.bitrate || 0);
            if (duration > 0 && bitrate > 0) bytes = Math.round(duration * bitrate * 1000 / 8);
        }

        return bytes > 0 ? `${this.formatBytes(bytes)} estimated` : 'Unavailable';
    },

    get estimatedProcessingTime() {
        if (this.downloadState === 'complete' && this.downloadStats.elapsedSeconds > 0) {
            return this.formatDuration(this.downloadStats.elapsedSeconds);
        }
        if (this.downloadStats.etaSeconds > 0) return this.formatDuration(this.downloadStats.etaSeconds);
        const seconds = Number(this.selectedQuality?.estimated_total_seconds || this.selectedQuality?.estimated_processing_seconds || this.analysis?.estimates?.processing_seconds || 0);
        if (seconds > 0) return `${this.formatDuration(seconds)} estimated`;

        return this.downloadState === 'processing' || this.downloadState === 'preparing'
            ? 'Waiting for ETA'
            : (this.selectedQuality ? 'Unavailable' : 'Select a quality');
    },

    get processingTimeLabel() {
        return this.downloadState === 'complete' ? 'Processing Time' : 'Estimated Processing Time';
    },

    get downloadSpeedLabel() {
        const active = ['preparing', 'processing'].includes(this.downloadState);
        const speed = active
            ? (this.downloadStats.speedBytes || this.downloadStats.averageSpeedBytes)
            : (this.downloadStats.averageSpeedBytes || this.selectedQuality?.estimated_speed_bytes || this.analysis?.estimates?.speed_bytes);

        return speed ? `${this.formatBytes(speed)}/s${active ? ' live' : ' historical'}` : 'Unavailable';
    },

    get processingStage() {
        return this.downloadState === 'preparing' || this.downloadState === 'processing' ? 'Downloading...' : this.downloadStage;
    },

    get completedFileSizeLabel() {
        if (this.downloadFileSize) return this.formatBytes(this.downloadFileSize);

        return this.selectedQuality?.size || 'Not available';
    },

    formatBytes(bytes) {
        const value = Number(bytes);
        if (!Number.isFinite(value) || value <= 0) return 'Not available';
        const units = ['B', 'KB', 'MB', 'GB'];
        let size = value;
        let index = 0;
        while (size >= 1024 && index < units.length - 1) {
            size /= 1024;
            index += 1;
        }

        return `${size.toFixed(index === 0 ? 0 : 1)} ${units[index]}`;
    },

    formatDuration(seconds) {
        const value = Math.max(0, Math.round(Number(seconds) || 0));
        if (value < 60) return `Approximately ${value} seconds`;
        const minutes = Math.floor(value / 60);
        const remaining = value % 60;
        return remaining ? `Approximately ${minutes}m ${remaining}s` : `Approximately ${minutes} minute${minutes === 1 ? '' : 's'}`;
    },

    compactDuration(seconds) {
        const value = Math.max(0, Math.round(Number(seconds) || 0));
        if (value < 60) return `${value} sec`;
        const minutes = Math.floor(value / 60);
        const remaining = value % 60;

        return remaining ? `${minutes}m ${remaining}s` : `${minutes} min`;
    },

    get conversionVideoCodecs() {
        return ['Automatic', ...new Set((this.analysis?.conversion_options?.video_codecs ?? []).filter(Boolean))];
    },

    get conversionAudioQualities() {
        return ['Automatic', ...(this.analysis?.conversion_options?.audio_qualities ?? []).filter(Boolean)];
    },

    get hasConversionOptions() {
        return this.format === 'mp4' && Boolean(this.analysis?.conversion_options?.enabled) && (this.conversionVideoCodecs.length > 1 || this.conversionAudioQualities.length > 1);
    },

    get actionLabel() {
        if (this.cardSettings.download_card_button_label) return this.cardSettings.download_card_button_label;
        const parts = [];
        if (this.selectedQuality?.label) parts.push(this.selectedQuality.label);
        if (this.selectedQuality?.size) parts.push(this.selectedQuality.size);
        return parts.length ? `Download Now (${parts.join(' – ')})` : 'Download Now';
    },

    normalizeUrl(value) {
        return normalizeMediaUrl(value);
    },

    isLikelyMediaUrl(value) {
        try {
            const parsed = new URL(this.normalizeUrl(value));
            if (this.isPlaylistUrl(parsed.toString())) return true;
            const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
            const segments = parsed.pathname.split('/').filter(Boolean).map((segment) => segment.toLowerCase());
            const first = segments[0] || '';
            const youtubeId = parsed.searchParams.get('v') || (host === 'youtu.be' ? segments[0] : (['shorts', 'embed', 'live'].includes(first) ? segments[1] : ''));

            if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtu.be') {
                return Boolean(parsed.searchParams.get('list')) || /^[a-zA-Z0-9_-]{6,}$/.test(youtubeId || '');
            }
            if (!segments.length || ['search', 'results', 'explore', 'discover', 'home', 'feed', 'category', 'categories', 'tag', 'tags', 'topics', 'channel', 'channels', 'profile', 'profiles', 'user', 'users', 'settings', 'about'].includes(first)) return false;
            if (host.includes('instagram.com')) return ['p', 'reel', 'reels', 'tv'].includes(first) && Boolean(segments[1]);
            if (host.includes('tiktok.com')) return (segments[1] === 'video' && Boolean(segments[2])) || (first === 'video' && Boolean(segments[1]));
            if (host.includes('facebook.com') || host === 'fb.watch') return Boolean(parsed.searchParams.get('v')) || (['watch', 'reel', 'reels', 'videos', 'video', 'story', 'share'].includes(first) && Boolean(segments[1]));
            if (host.includes('x.com') || host.includes('twitter.com')) return segments[1] === 'status' && Boolean(segments[2]);
            if (host.includes('pinterest.com')) return first === 'pin' && Boolean(segments[1]);
            if (host.includes('reddit.com')) return ['r', 'user'].includes(first) && segments.includes('comments');

            return !['playlist', 'playlists', 'album', 'albums'].includes(first) || Boolean(parsed.searchParams.get('list'));
        } catch {
            return false;
        }
    },

    isPlaylistUrl(value) {
        try {
            const parsed = new URL(this.normalizeUrl(value));
            const host = parsed.hostname.toLowerCase().replace(/^www\./, '');
            const path = parsed.pathname.split('/').filter(Boolean).map((segment) => segment.toLowerCase());

            if (host === 'youtube.com' || host.endsWith('.youtube.com') || host === 'youtu.be') {
                return Boolean(parsed.searchParams.get('list'));
            }

            return ['playlist', 'playlists', 'album', 'albums'].includes(path[0] || '');
        } catch {
            return false;
        }
    },

    resetResult() {
        this.downloadGeneration += 1;
        this.analysis = { video_options: [], audio_options: [] };
        this.analysisReady = false;
        this.playlistItemIndex = 0;
        this.playlistSelectedIndices = [];
        this.playlistSearch = '';
        this.playlistPerVideoSettings = false;
        this.playlistAdvancedOpen = false;
        this.playlistDevicePreset = '';
        this.playlistItemSettings = {};
        this.playlistBatchUuid = '';
        this.playlistBatchStatusUrl = '';
        this.playlistBatchZipUrl = '';
        this.playlistBatchStatus = '';
        this.playlistBatchProgress = 0;
        this.playlistBatchItems = [];
        this.playlistBatchBusy = false;
        this.playlistBatchError = '';
        this.playlistLoadingMore = false;
        if (this.playlistBatchPollTimer) window.clearTimeout(this.playlistBatchPollTimer);
        this.playlistBatchPollTimer = null;
        this.subtitleSearch = '';
        this.subtitleSourceFilter = 'all';
        this.subtitleShowAll = false;
        this.subtitleSelectedOptionIds = [];
        this.subtitlePreview = null;
        this.subtitlePreviewLoading = false;
        this.subtitlePreviewError = '';
        this.subtitlePlaybackTime = 0;
        this.subtitleAdvancedOpen = false;
        this.subtitleTimestamps = true;
        this.subtitleLineBreaks = 'preserve';
        this.subtitleCopyState = '';
        this.lastAnalyzedUrl = '';
        this.analysisInFlightUrl = '';
        this.videoQuality = '';
        this.audioQuality = '';
        this.subtitleQuality = '';
        this.downloadUrl = '';
        this.previewUrl = '';
        this.previewEmbedUrl = '';
        this.previewOpen = false;
        this.upgradeOpen = false;
        this.lockedFeature = null;
        this.autoDownloadStarted = false;
        this.statusUrl = '';
        this.cancelUrl = '';
        this.downloadJobId = '';
        this.activeDownloadKey = '';
        this.downloadProgress = 0;
        this.downloadFileName = '';
        this.downloadFileSize = null;
        this.downloadStarted = false;
        this.downloadSaveInFlight = false;
        this.downloadStage = '';
        this.downloadStats = { downloadedBytes: null, totalBytes: null, speedBytes: null, averageSpeedBytes: null, etaSeconds: null, elapsedSeconds: 0 };
        this.downloadPollingStartedAt = null;
        this.downloadState = 'idle';
        this.downloadStartInFlight = false;
        this.downloadPollInFlight = false;
        this.downloadMessage = '';
        this.errorDetails = null;
        this.errorContext = '';
        this.conversionVideoCodec = 'Automatic';
        this.conversionAudioQuality = 'Automatic';
        this.audioSettingsOpen = false;
        this.audioSampleRate = 'source';
        this.audioChannels = 'source';
        this.audioNormalize = false;
        if (this.downloadPollTimer) window.clearTimeout(this.downloadPollTimer);
        this.downloadPollTimer = null;
    },

    selectionKey() {
        const option = this.selectedQuality;

        return JSON.stringify({
            url: this.normalizeUrl(this.selectedPlaylistItem?.url ?? this.analysis?.webpage_url ?? this.url),
            playlist_item_index: this.playlistItemIndex,
            format: this.format,
            format_id: option?.value ?? '',
            source_format_id: option?.source_format_id ?? option?.value ?? '',
            bitrate: option?.bitrate ?? null,
            width: option?.width ?? option?.source_width ?? null,
            height: option?.height ?? option?.source_height ?? null,
            audio_sample_rate: this.format === 'mp3' ? this.audioSampleRate : null,
            audio_channels: this.format === 'mp3' ? this.audioChannels : null,
            audio_normalize: this.format === 'mp3' ? this.audioNormalize : false,
            subtitle_timestamps: this.isSubtitleFormat(this.format) ? this.subtitleTimestamps : true,
            subtitle_line_breaks: this.isSubtitleFormat(this.format) ? this.subtitleLineBreaks : 'preserve',
        });
    },

    invalidateDownloadForSelection(restart = false) {
        const wasActive = ['preparing', 'processing'].includes(this.downloadState);
        const cancelUrl = this.cancelUrl;
        const generation = ++this.downloadGeneration;
        if (this.downloadPollTimer) window.clearTimeout(this.downloadPollTimer);
        this.downloadPollTimer = null;
        this.statusUrl = '';
        this.cancelUrl = '';
        this.downloadJobId = '';
        this.downloadUrl = '';
        this.downloadFileName = '';
        this.downloadFileSize = null;
        this.downloadStarted = false;
        this.autoDownloadStarted = false;
        this.downloadProgress = 0;
        this.downloadStage = '';
        this.downloadStats = { downloadedBytes: null, totalBytes: null, speedBytes: null, averageSpeedBytes: null, etaSeconds: null, elapsedSeconds: 0 };
        this.downloadState = 'idle';
        this.downloadMessage = '';

        const cancelPromise = cancelUrl
            ? fetch(cancelUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': this.$refs.csrf.value },
            }).catch(() => null)
            : Promise.resolve(null);
        this.pendingCancellation = cancelPromise;
        if (restart && wasActive) {
            cancelPromise.finally(() => {
                if (generation === this.downloadGeneration && this.isReady && this.selectedQuality) this.downloadNow();
            });
        }
    },

    handleUrlInput() {
        const normalized = this.normalizeUrl(this.url);
        if (normalized !== this.url) this.url = normalized;
        this.urlTouched = true;
        this.clientError = '';
        this.errorDetails = null;
        this.errorContext = '';
        this.downloadMessage = '';
        this.requestSequence += 1;
        this.abortController?.abort();
        this.invalidateDownloadForSelection();
        this.resetResult();
        this.mode = this.isPlaylistUrl(normalized) ? 'playlist' : 'video';
        window.clearTimeout(this.autoAnalyzeTimer);

        if (!normalized || !this.isValidUrl) {
            this.state = 'idle';
            return;
        }

        this.state = 'detecting';
        this.scheduleAutoAnalyze(350);
    },

    handleUrlPaste() {
        window.setTimeout(() => {
            this.url = this.normalizeUrl(this.url);
            this.urlTouched = true;
            this.requestSequence += 1;
            this.abortController?.abort();
            this.invalidateDownloadForSelection();
            this.resetResult();
            this.mode = this.isPlaylistUrl(this.url) ? 'playlist' : 'video';
            this.clientError = '';
            this.scheduleAutoAnalyze(0);
        }, 0);
    },

    scheduleAutoAnalyze(delay = 350) {
        window.clearTimeout(this.autoAnalyzeTimer);
        if (!this.isValidUrl || ['analyzing', 'retrieving'].includes(this.state)) return;
        const requestedUrl = this.normalizeUrl(this.url);
        this.state = 'detecting';
        this.autoAnalyzeTimer = window.setTimeout(() => {
            if (this.normalizeUrl(this.url) === requestedUrl && this.isValidUrl && !['analyzing', 'retrieving'].includes(this.state)) this.analyze();
        }, delay);
    },

    async paste() {
        this.clientError = '';
        try {
            if (!navigator.clipboard?.readText) throw new Error('Clipboard unavailable');
            this.url = this.normalizeUrl(await navigator.clipboard.readText());
            this.clipboardState = 'pasted';
            window.setTimeout(() => { this.clipboardState = ''; }, 1600);
            this.urlTouched = true;
            this.requestSequence += 1;
            this.abortController?.abort();
            this.invalidateDownloadForSelection();
            this.resetResult();
            this.mode = this.isPlaylistUrl(this.url) ? 'playlist' : 'video';
            this.scheduleAutoAnalyze(0);
        } catch {
            this.clipboardState = 'error';
            this.clientError = 'Clipboard access was blocked. Paste the URL manually.';
            window.setTimeout(() => { this.clipboardState = ''; }, 2200);
        }
    },

    clearUrl() {
        window.clearTimeout(this.autoAnalyzeTimer);
        this.requestSequence += 1;
        this.abortController?.abort();
        this.invalidateDownloadForSelection();
        this.url = '';
        this.urlTouched = false;
        this.state = 'idle';
        this.clientError = '';
        this.clipboardState = '';
        this.resetResult();
        this.mode = 'video';
        this.$refs.url?.focus();
    },

    toggleDropdown(name) {
        if (name !== 'quality' && !this.formatAvailable(name)) return;
        if (name === 'quality' && this.activeOptions.length === 0) return;
        this.openDropdown = this.openDropdown === name ? null : name;
        this.dropdownDirection = 'down';
        this.$nextTick(() => this.updateDropdownPlacement());
    },

    updateDropdownPlacement() {
        if (!this.openDropdown) return;
        const button = [...(this.$root?.querySelectorAll('[data-dropdown-button]') ?? [])].find((element) => element.dataset.dropdownButton === this.openDropdown);
        const menu = [...(this.$root?.querySelectorAll('[data-dropdown-menu]') ?? [])].find((element) => element.dataset.dropdownMenu === this.openDropdown);
        if (!button || !menu) return;
        const rect = button.getBoundingClientRect();
        const menuHeight = Math.min(menu.scrollHeight || 240, Math.max(180, window.innerHeight - 32));
        this.dropdownDirection = rect.bottom + menuHeight + 12 > window.innerHeight && rect.top > menuHeight + 12 ? 'up' : 'down';
    },

    selectFormat(value) {
        if (!this.formatAvailable(value)) return;
        const access = this.formatAccess(value);
        if (!access.allowed) {
            this.openUpgrade(access);
            return;
        }
        const changed = this.format !== value;
        this.format = value;
        this.mode = value === 'mp3' ? 'audio' : (this.isSubtitleFormat(value) ? 'subtitle' : 'video');
        this.quality = value === 'mp3'
            ? (this.preferredAudioOption()?.value ?? '')
            : (this.activeOptions[0]?.value ?? '');
        if (this.isSubtitleFormat(value)) {
            this.syncSubtitleSelections();
            this.$nextTick(() => this.loadSubtitlePreview());
        }
        this.openDropdown = null;
        if (changed) this.invalidateDownloadForSelection(['preparing', 'processing'].includes(this.downloadState));
        this.$nextTick(() => this.pulseMotion());
    },

    selectMode(mode) {
        const selected = this.downloadModes.find((item) => item.value === mode);
        if (!selected || !selected.available) return;

        this.mode = mode;
        if (mode === 'playlist') {
            this.format = selected.format || this.format;
            this.videoQuality = this.videoOptions[0]?.value ?? this.videoQuality;
            this.applyPlaylistSettings();
            this.$nextTick(() => this.pulseMotion());
            return;
        }
        if (selected.format) this.selectFormat(selected.format);
    },

    selectQualityForFormat(format, value) {
        if (!this.formatAvailable(format)) return;
        const changed = this.format !== format || this.quality !== value;
        const wasActive = ['preparing', 'processing'].includes(this.downloadState);
        this.format = format;
        this.mode = format === 'mp3' ? 'audio' : (this.isSubtitleFormat(format) ? 'subtitle' : 'video');
        const option = this.activeOptions.find((item) => item.value === value);
        if (!option) return;
        const access = this.optionAccess(option);
        if (!access.allowed) {
            this.openUpgrade(access);
            return;
        }
        this.quality = value;
        this.openDropdown = null;
        if (changed) this.invalidateDownloadForSelection(wasActive);
        this.$nextTick(() => this.pulseMotion());
    },

    selectQuality(value) {
        const option = this.activeOptions.find((item) => item.value === value);
        if (!option) return;
        const access = this.optionAccess(option);
        if (!access.allowed) {
            this.openUpgrade(access);
            return;
        }
        const changed = this.quality !== value;
        const wasActive = ['preparing', 'processing'].includes(this.downloadState);
        this.quality = value;
        this.openDropdown = null;
        if (changed) this.invalidateDownloadForSelection(wasActive);
        this.$nextTick(() => this.pulseMotion());
    },

    moveOption(name, direction) {
        const options = name === 'quality' ? this.activeOptions : this.formats.filter((option) => this.formatAvailable(option.value));
        if (!options.length) return;
        const currentValue = name === 'quality' ? this.quality : this.format;
        const current = options.findIndex((option) => option.value === currentValue);
        const next = options[(current + direction + options.length) % options.length];
        if (name === 'quality') this.selectQuality(next.value); else this.selectFormat(next.value);
    },

    async analyze(event) {
        event?.preventDefault();
        this.clientError = '';
        this.errorDetails = null;
        this.errorContext = '';
        this.shareState = '';
        this.downloadMessage = '';

        const requestedUrl = this.normalizeUrl(this.url);
        if (!this.isValidUrl || ['analyzing', 'retrieving'].includes(this.state) || ['preparing', 'processing'].includes(this.downloadState)) {
            this.clientError = this.url ? 'Enter a valid http or https video URL.' : 'Paste a video URL to continue.';
            this.state = 'error';
            this.setErrorDetails(null, this.clientError, 'analysis', 'invalid_url');
            return;
        }

        if (!this.isLikelyMediaUrl(requestedUrl)) {
            this.resetResult();
            this.clientError = 'This link points to a website rather than an individual video or audio file. Please copy a direct media link and try again.';
            this.state = 'error';
            this.setErrorDetails(null, this.clientError, 'analysis', 'invalid_media_url');
            return;
        }

        if (this.analysisReady && requestedUrl === this.lastAnalyzedUrl) return;
        if (this.analysisInFlightUrl === requestedUrl) return;

        window.clearTimeout(this.autoAnalyzeTimer);
        const preferredFormat = this.format;
        const preferredMode = this.mode;
        const preferredVideoQuality = this.videoQuality;
        const preferredAudioQuality = this.audioQuality;
        const sequence = ++this.requestSequence;
        this.analysisInFlightUrl = requestedUrl;
        this.state = 'analyzing';
        this.analysis = { video_options: [], audio_options: [] };
        this.analysisReady = false;
        this.videoQuality = '';
        this.audioQuality = '';
        this.openDropdown = null;
        this.abortController?.abort();
        const controller = new AbortController();
        this.abortController = controller;
        const timeout = window.setTimeout(() => controller.abort(), 30000);

        try {
            const response = await fetch(event?.currentTarget?.action ?? '/downloads/analyze', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.$refs.csrf.value,
                },
                body: JSON.stringify({ url: requestedUrl }),
                signal: controller.signal,
            });
            const payload = await response.json();
            if (sequence !== this.requestSequence) return;
            this.state = 'retrieving';
            if (!response.ok || payload.status !== 'success') {
                const failure = new Error(payload.message ?? 'We could not analyze that video.');
                failure.payload = payload;
                throw failure;
            }

            this.analysis = payload.data;
            this.playlistItemIndex = 0;
            this.playlistSelectedIndices = payload.data.is_playlist
                ? (payload.data.playlist_items ?? []).map((item, index) => item?.availability_status !== 'unavailable' && (item?.video_options?.length || item?.audio_options?.length) ? index : null).filter((index) => index !== null)
                : [];
            if (Array.isArray(payload.data.configured_formats)) this.formats = payload.data.configured_formats;
            if (payload.data.format_access) this.entitlements = { ...this.entitlements, ...payload.data.format_access };
            this.analysisReady = true;
            this.previewEmbedUrl = this.previewEnabled ? (payload.data.preview_embed_url ?? '') : '';
            this.previewUrl = this.previewEnabled ? (payload.data.preview_url ?? '') : '';
            this.format = payload.data.is_playlist
                ? (this.formats.find((option) => option.value !== 'mp3' && this.formatAvailable(option.value))?.value ?? preferredFormat)
                : (preferredMode === 'subtitle' && this.subtitleFormats[0]
                ? this.subtitleFormats[0]
                : (this.formatAvailable(preferredFormat)
                ? preferredFormat
                : (this.formats.find((option) => this.formatAvailable(option.value))?.value ?? '')));
            this.mode = payload.data.is_playlist ? 'playlist' : (preferredMode === 'subtitle' && this.subtitleFormats.length ? 'subtitle' : (this.format === 'mp3' ? 'audio' : (this.isSubtitleFormat(this.format) ? 'subtitle' : 'video')));
            this.videoQuality = this.videoOptions.some((option) => option.value === preferredVideoQuality)
                ? preferredVideoQuality
                : (this.videoOptions[0]?.value ?? '');
            const preferredAudioOption = this.audioOptions.find((option) => option.value === preferredAudioQuality && this.optionAccess(option).allowed !== false)
                || this.preferredAudioOption();
            this.audioQuality = preferredAudioOption?.value ?? '';
            this.initializePlaylistSettings(payload.data.playlist_items ?? []);
            this.subtitleQuality = this.subtitleOptionsForFormat?.[0]?.value ?? '';
            this.syncSubtitleSelections();
            if (this.mode === 'subtitle') this.$nextTick(() => this.loadSubtitlePreview());
            this.lastAnalyzedUrl = requestedUrl;
            this.state = 'ready';
            this.$nextTick(() => {
                this.pulseMotion();
                this.syncThumbnailQuality();
            });
        } catch (error) {
            if (error?.name === 'AbortError' && sequence !== this.requestSequence) return;
            this.state = 'error';
            this.clientError = error?.name === 'AbortError'
                ? (sequence === this.requestSequence ? 'The analysis request timed out. Please try again.' : '')
                : this.friendlyError(error?.message);
            if (this.clientError) this.setErrorDetails(error?.payload, this.clientError, 'analysis');
        } finally {
            window.clearTimeout(timeout);
            if (this.abortController === controller) this.abortController = null;
            if (this.analysisInFlightUrl === requestedUrl) this.analysisInFlightUrl = '';
            this.$nextTick(() => hydrateIcons());
        }
    },

    async downloadNow() {
        if (this.isPlaylistMode) {
            await this.downloadSelectedPlaylist();
            return;
        }
        if (this.downloadState === 'complete') {
            this.saveFile();
            return;
        }
        if (!this.isReady || !this.selectedQuality || ['preparing', 'processing'].includes(this.downloadState) || this.downloadStartInFlight) return;
        const formatAccess = this.formatAccess();
        const qualityAccess = this.optionAccess(this.selectedQuality);
        if (!formatAccess.allowed) {
            this.openUpgrade(formatAccess);
            return;
        }
        if (!qualityAccess.allowed) {
            this.openUpgrade(qualityAccess);
            return;
        }
        this.clientError = '';
        this.errorDetails = null;
        this.errorContext = '';
        this.downloadMessage = '';
        const generation = this.downloadGeneration;
        const selectionKey = this.selectionKey();
        this.activeDownloadKey = selectionKey;
        this.downloadJobId = '';
        this.downloadState = 'preparing';
        this.downloadStage = 'Preparing download';
        this.downloadPollingStartedAt = Date.now();
        this.downloadStartInFlight = true;
        this.pulseMotion();

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 300000);
        try {
            const response = await fetch('/downloads/start', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': this.$refs.csrf.value,
                },
                signal: controller.signal,
                body: JSON.stringify({
                    url: this.selectedPlaylistItem?.url ?? this.analysis.webpage_url ?? this.url,
                    format: this.format,
                    format_id: this.selectedQuality.value,
                    audio_sample_rate: this.format === 'mp3' && this.audioSampleRate !== 'source' ? Number(this.audioSampleRate) : null,
                    audio_channels: this.format === 'mp3' && this.audioChannels !== 'source' ? Number(this.audioChannels) : null,
                    audio_normalize: this.format === 'mp3' && this.audioNormalize,
                    subtitle_timestamps: this.isSubtitleFormat(this.format) ? this.subtitleTimestamps : true,
                    subtitle_line_breaks: this.isSubtitleFormat(this.format) ? this.subtitleLineBreaks : 'preserve',
                }),
            });
            const payload = await response.json();
            if (generation !== this.downloadGeneration || selectionKey !== this.selectionKey()) {
                if (payload?.cancel_url) {
                    await fetch(payload.cancel_url, {
                        method: 'POST',
                        headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': this.$refs.csrf.value },
                    }).catch(() => null);
                }
                return;
            }
            if (payload.code === 'feature_locked') {
                this.openUpgrade(payload.feature ?? qualityAccess);
                this.downloadState = 'idle';
                return;
            }
            if (!response.ok || payload.status !== 'success') {
                const failure = new Error(payload.message ?? 'Download processing could not be started.');
                failure.payload = payload;
                throw failure;
            }
            this.downloadJobId = String(payload.job_id ?? payload.engine_job_id ?? '');
            this.downloadUrl = payload.download_url ?? '';
            this.statusUrl = payload.status_url ?? '';
            this.cancelUrl = payload.cancel_url ?? '';
            this.downloadProgress = Math.max(this.downloadProgress, Number(payload.progress ?? 0));
            this.downloadStats = { downloadedBytes: null, totalBytes: null, speedBytes: null, averageSpeedBytes: null, etaSeconds: null, elapsedSeconds: 0 };
            if (this.statusUrl && payload.state !== 'completed') {
                this.downloadState = 'processing';
                this.pulseMotion();
                this.pollDownload(0, generation, this.statusUrl);
            } else {
                this.completeDownload(this.downloadUrl, { filename: payload.filename, filesize: payload.filesize, averageSpeedBytes: payload.average_speed_bytes, processingDurationMs: payload.processing_duration_ms });
            }
        } catch (error) {
            if (generation !== this.downloadGeneration) return;
            this.downloadState = 'error';
            this.clientError = error?.name === 'AbortError'
                ? 'The download could not start within 2 minutes. Please try again.'
                : this.friendlyError(error?.message, 'download');
            this.setErrorDetails(error?.payload, this.clientError, 'download');
            window.dispatchEvent(new CustomEvent('download-failed'));
            this.pulseMotion();
        } finally {
            window.clearTimeout(timeout);
            this.downloadStartInFlight = false;
            this.$nextTick(() => hydrateIcons());
        }
    },

    async pollDownload(attempt = 0, generation = this.downloadGeneration, statusUrl = this.statusUrl) {
        if (generation !== this.downloadGeneration || statusUrl !== this.statusUrl) return;
        if (this.downloadPollInFlight) return;
        this.downloadPollInFlight = true;
        this.downloadPollTimer = null;
        if (!this.statusUrl || (this.downloadPollingStartedAt && Date.now() - this.downloadPollingStartedAt > 12 * 60 * 60 * 1000)) {
            this.downloadState = 'error';
            this.clientError = 'The download is taking longer than expected. Please try again from your history.';
            this.setErrorDetails(null, this.clientError, 'download', 'processing_failure');
            return;
        }

        try {
            const response = await fetch(this.statusUrl, { headers: { Accept: 'application/json' } });
            const payload = await response.json();
            if (generation !== this.downloadGeneration || statusUrl !== this.statusUrl || (this.downloadJobId && String(payload?.data?.job_id ?? '') !== this.downloadJobId)) return;
            const state = payload?.data?.status;
            const reportedProgress = Number(payload?.data?.progress ?? this.downloadProgress);
            this.downloadProgress = state === 'completed' ? 100 : Math.max(this.downloadProgress, Math.min(99, reportedProgress));
            this.downloadStage = payload?.data?.stage || this.downloadStage || state;
            this.downloadStats = {
                downloadedBytes: payload?.data?.downloaded_bytes ?? this.downloadStats.downloadedBytes,
                totalBytes: payload?.data?.total_bytes ?? this.downloadStats.totalBytes,
                speedBytes: payload?.data?.speed_bytes ?? this.downloadStats.speedBytes,
                averageSpeedBytes: payload?.data?.average_speed_bytes ?? this.downloadStats.averageSpeedBytes,
                etaSeconds: payload?.data?.eta_seconds ?? this.downloadStats.etaSeconds,
                elapsedSeconds: payload?.data?.elapsed_seconds ?? (this.downloadPollingStartedAt ? Math.max(0, Math.round((Date.now() - this.downloadPollingStartedAt) / 1000)) : this.downloadStats.elapsedSeconds),
            };
            this.previewUrl = this.previewEnabled ? (payload?.data?.preview_url ?? this.previewUrl) : '';
            if (!response.ok || payload.status !== 'success') {
                const failure = new Error(payload.message ?? 'Download status is unavailable.');
                failure.payload = payload;
                throw failure;
            }
            if (state === 'completed') {
                this.completeDownload(payload?.data?.download_url ?? this.downloadUrl, { filename: payload?.data?.filename, filesize: payload?.data?.filesize, averageSpeedBytes: payload?.data?.average_speed_bytes, processingDurationMs: payload?.data?.processing_duration_ms }, generation);
                return;
            }
            if (state === 'failed' || state === 'cancelled') {
                const failure = new Error(payload.data.error ?? 'The download could not be completed.');
                failure.payload = { error: payload.data.error_details };
                throw failure;
            }
            const delay = this.downloadProgress > 0 ? 800 : (['queued', 'analyzing'].includes(state) ? 1000 : 1300);
            this.downloadPollTimer = window.setTimeout(() => this.pollDownload(attempt + 1, generation, statusUrl), delay);
        } catch (error) {
            if (generation !== this.downloadGeneration) return;
            this.downloadState = 'error';
            this.clientError = this.friendlyError(error?.message, 'download');
            this.setErrorDetails(error?.payload, this.clientError, 'download');
            window.dispatchEvent(new CustomEvent('download-failed'));
            this.pulseMotion();
        } finally {
            this.downloadPollInFlight = false;
            this.$nextTick(() => hydrateIcons());
        }
    },

    completeDownload(url, details = {}, generation = this.downloadGeneration) {
        if (generation !== this.downloadGeneration || this.activeDownloadKey !== this.selectionKey() || this.downloadState === 'complete') return;
        if (this.downloadPollTimer) window.clearTimeout(this.downloadPollTimer);
        this.downloadPollTimer = null;
        this.statusUrl = '';
        this.cancelUrl = '';
        this.downloadUrl = url ?? this.downloadUrl;
        this.downloadState = 'complete';
        this.downloadProgress = 100;
        this.downloadFileName = details.filename || this.downloadFileName || `${this.analysis?.title || 'download'}.${this.format}`;
        this.downloadFileSize = details.filesize || this.selectedQuality?.filesize || null;
        this.downloadStats = {
            ...this.downloadStats,
            averageSpeedBytes: details.averageSpeedBytes ?? this.downloadStats.averageSpeedBytes,
            elapsedSeconds: details.processingDurationMs ? Math.round(details.processingDurationMs / 1000) : this.downloadStats.elapsedSeconds,
        };
        this.downloadStarted = false;
        this.downloadStage = 'Completed';
        this.errorDetails = null;
        this.errorContext = '';
        this.downloadMessage = '';
        this.pulseMotion();
        if (!this.autoDownloadStarted) {
            this.autoDownloadStarted = true;
            this.saveFile();
        }
        window.dispatchEvent(new CustomEvent('download-completed'));
    },

    saveFile() {
        if (!this.downloadUrl || this.downloadSaveInFlight) return;
        this.downloadSaveInFlight = true;
        const frame = document.createElement('iframe');
        frame.src = this.downloadUrl;
        frame.title = 'Download file';
        frame.setAttribute('aria-hidden', 'true');
        frame.style.position = 'fixed';
        frame.style.width = '1px';
        frame.style.height = '1px';
        frame.style.opacity = '0';
        frame.style.pointerEvents = 'none';
        document.body.appendChild(frame);
        window.setTimeout(() => frame.remove(), 60 * 1000);
        window.setTimeout(() => { this.downloadSaveInFlight = false; }, 1000);
        this.downloadStarted = true;
        this.downloadMessage = '';
    },

    retryDownload() {
        if (!this.isReady || !this.selectedQuality) return;
        this.clientError = '';
        this.errorDetails = null;
        this.errorContext = '';
        this.downloadState = 'idle';
        this.downloadNow();
    },

    async cancelDownload() {
        if (!this.cancelUrl || !['preparing', 'processing'].includes(this.downloadState)) return;
        const cancelUrl = this.cancelUrl;
        this.downloadGeneration += 1;
        if (this.downloadPollTimer) window.clearTimeout(this.downloadPollTimer);
        this.downloadPollTimer = null;
        this.downloadState = 'idle';
        this.cancelUrl = '';
        this.statusUrl = '';
        this.downloadJobId = '';
        this.activeDownloadKey = '';
        this.downloadUrl = '';
        this.downloadFileName = '';
        this.downloadFileSize = null;
        this.downloadProgress = 0;
        this.downloadStats = { downloadedBytes: null, totalBytes: null, speedBytes: null, averageSpeedBytes: null, etaSeconds: null, elapsedSeconds: 0 };
        this.downloadMessage = 'Download cancelled.';
        this.pulseMotion();
        try {
            await fetch(cancelUrl, {
                method: 'POST',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': this.$refs.csrf.value },
            });
        } catch {
            this.downloadMessage = 'The download request could not be cancelled. Check your download history for its final status.';
        }
    },

    openUpgrade(feature) {
        this.lockedFeature = feature;
        this.upgradeOpen = true;
        this.openDropdown = null;
        this.downloadState = 'idle';
    },

    closeUpgrade() {
        this.upgradeOpen = false;
        this.lockedFeature = null;
    },

    openPreview() {
        if (!this.canPreview) return;
        const access = this.featureAccess(this.format === 'mp3' ? 'preview.audio' : 'preview.video');
        if (!access.allowed) {
            this.openUpgrade(access);
            return;
        }
        this.previewOpen = true;
        this.pulseMotion();
        this.$nextTick(() => this.$refs.previewMedia?.play?.().catch(() => {}));
    },

    closePreview() {
        this.$refs.previewMedia?.pause?.();
        this.previewOpen = false;
    },

    setErrorDetails(payload = null, message = '', context = 'analysis', fallbackCode = null) {
        const code = payload?.error?.code || payload?.code || fallbackCode || this.clientErrorCode(message, context);
        this.errorDetails = {
            ...this.clientErrorDefaults(code, context),
            ...(payload?.error || {}),
            code,
        };
        this.errorContext = context;
        this.$nextTick(() => hydrateIcons());
    },

    clientErrorCode(message = '', context = 'analysis') {
        const value = String(message).toLowerCase();
        if (value.includes('valid')) return 'invalid_url';
        if (value.includes('youtube mix') || value.includes('dynamic mix')) return 'dynamic_mix_unsupported';
        if (value.includes('not supported')) return 'unsupported_platform';
        if (value.includes('private')) return 'private_video';
        if (value.includes('age')) return 'age_restricted';
        if (value.includes('drm')) return 'drm_protected';
        if (value.includes('restricted') || value.includes('prohibited')) return 'restricted_video';
        if (value.includes('processing service') || value.includes('engine is unavailable') || value.includes('temporarily unavailable')) return 'engine_unavailable';
        if (value.includes('quality') || value.includes('requested format')) return 'quality_unavailable';
        if (value.includes('file size') || value.includes('larger than') || value.includes('output size')) return 'file_size_limit';
        if (value.includes('ffmpeg') || value.includes('merge') || value.includes('conversion')) return 'ffmpeg_failure';
        if (value.includes('timed out') || value.includes('timeout')) return 'processing_timeout';
        if (value.includes('unavailable') || value.includes('removed')) return 'deleted_video';
        if (value.includes('limit') || value.includes('capacity')) return 'rate_limited';
        if (value.includes('network') || value.includes('timeout')) return 'network_error';
        return context === 'download' ? 'processing_failure' : 'temporary_server_error';
    },

    clientErrorDefaults(code, context = 'analysis') {
        const defaults = {
            invalid_media_url: ['Invalid Media Link', 'This link points to a website rather than an individual video or audio file. Please copy a direct media link and try again.', 'link-2-off', 'Invalid media link', false, false],
            invalid_url: ['That link could not be used', 'Enter a valid public video URL and try again.', 'link-2-off', 'Invalid URL', false, false],
            unsupported_platform: ['This platform is not supported', 'This source is not enabled for downloads yet.', 'video-off', 'Not supported', false, false],
            private_video: ['This video is private', 'Private videos cannot be accessed or downloaded without authorized public access.', 'lock-keyhole', 'Private', true, false],
            restricted_video: ['This video is not available for download', 'The video is restricted by its owner or by the active content rules.', 'shield-ban', 'Restricted', true, false],
            dynamic_mix_unsupported: ['YouTube Mix could not be loaded', 'The current Mix could not be retrieved as a playlist snapshot. Please try again; if it remains unavailable, use a standard playlist link.', 'list-x', 'Mix unavailable', false, true],
            deleted_video: ['This video is unavailable', 'The source reported that this video was deleted, removed or is no longer available.', 'file-x-2', 'Unavailable', false, false],
            age_restricted: ['This video is age-restricted', 'Age-restricted content cannot be processed by this downloader.', 'shield-alert', 'Age restricted', true, false],
            banned_url: ['This link is blocked', 'This website or URL has been blocked by the active safety policy.', 'ban', 'Blocked', true, false],
            drm_protected: ['This video is DRM-protected', 'DRM-protected media cannot be downloaded or decrypted by this service.', 'shield-lock', 'DRM protected', true, false],
            format_unavailable: ['No compatible download format was found', 'The authorized source did not return a supported format.', 'file-warning', 'Format unavailable', true, false],
            engine_unavailable: ['Video processing is temporarily unavailable', 'The video processing service is offline or restarting. No download was started.', 'server-off', 'Processing service unavailable', false, true],
            engine_authentication_failed: ['Video processing is temporarily unavailable', 'The processing service could not authenticate this request.', 'shield-alert', 'Configuration error', true, true],
            dependency_missing: ['Video processing is temporarily unavailable', 'A required media-processing dependency is not available.', 'wrench', 'Dependency unavailable', true, true],
            source_network_error: ['The source could not be reached', 'The authorized source did not respond while the video was being analyzed.', 'cloud-off', 'Source unavailable', false, true],
            source_rate_limited: ['The source is temporarily rate-limited', 'The authorized source asked us to slow down requests.', 'timer-reset', 'Source rate limit', false, true],
            network_error: ['The video service could not be reached', 'The source or processing service did not respond in time.', 'wifi-off', 'Network error', false, true],
            rate_limited: ['Please try again shortly', 'The source or downloader is temporarily rate-limited.', 'timer-reset', 'Temporarily limited', false, true],
            processing_failure: ['The download could not be completed', 'The authorized media could not be prepared at the requested quality.', 'triangle-alert', 'Processing failed', true, true],
            quality_unavailable: ['That quality is no longer available', 'The source did not provide the selected quality when processing started. Choose another available quality and try again.', 'sliders-horizontal', 'Quality unavailable', false, false],
            file_size_limit: ['File size limit exceeded', 'This media is larger than the configured limit for your account or the downloader.', 'file-warning', 'File too large', false, false],
            processing_timeout: ['Processing timed out', 'The authorized media took longer than the configured processing limit.', 'timer-off', 'Processing timeout', false, true],
            ffmpeg_failure: ['Media conversion failed', 'The selected streams could not be merged or converted by FFmpeg.', 'wrench', 'Conversion failed', true, false],
            temporary_server_error: ['The service is temporarily unavailable', 'The downloader encountered a temporary server problem.', 'server-crash', 'Temporary error', false, true],
        };
        const item = defaults[code] || defaults[context === 'download' ? 'processing_failure' : 'temporary_server_error'];
        return { title: item[0], description: item[1], icon: item[2], badge: item[3], contact_support: item[4], retryable: item[5], help_message: 'Check the link and try again.' };
    },

    tryAnotherLink() {
        this.clearUrl();
    },

    retryError() {
        if (!this.errorDetails?.retryable) return;
        if (this.errorContext === 'download') {
            this.downloadNow();
            return;
        }
        this.analyze();
    },

    friendlyError(message = '', context = 'analysis') {
        const value = String(message).toLowerCase();
        if (value.includes('valid public') || value.includes('invalid video') || value.includes('valid http')) return 'Enter a valid public video URL.';
        if (value.includes('youtube mix') || value.includes('dynamic mix')) return 'This YouTube Mix could not be loaded as a playlist snapshot. Please try again.';
        if (value.includes('processing service') || value.includes('engine is unavailable') || value.includes('temporarily unavailable')) return 'The video service is temporarily unavailable. Please try again shortly.';
        if (value.includes('unavailable') || value.includes('private') || value.includes('removed')) return 'This video is unavailable or restricted.';
        if (value.includes('daily download limit') || value.includes('limit has been reached')) return 'Your daily download limit has been reached.';
        if (value.includes('restricted') || value.includes('prohibited') || value.includes('not permitted')) return 'This video is unavailable or restricted.';
        if (value.includes('source is not enabled') || value.includes('not supported')) return 'This platform is not currently supported.';
        if (value.includes('no compatible') || value.includes('format')) return 'No compatible download formats were found for this video.';
        if (value.includes('quality') || value.includes('requested format')) return 'That quality is no longer available. Choose another available quality and try again.';
        if (value.includes('file size') || value.includes('larger than') || value.includes('output size')) return 'This file is larger than the configured limit. Choose a smaller available quality.';
        if (value.includes('ffmpeg') || value.includes('merge') || value.includes('conversion')) return 'The selected media streams could not be merged or converted.';
        if (value.includes('timed out') || value.includes('timeout')) return 'Processing took longer than the configured limit. Try another quality or retry shortly.';
        if (value.includes('timeout') || value.includes('busy') || value.includes('service')) return 'The video service is temporarily unavailable. Please try again shortly.';
        if (value.includes('failed to fetch') || value.includes('network')) return 'The video service could not be reached. Please try again shortly.';
        if (context === 'download') return 'Unable to prepare your download. Please try again.';
        return 'Unable to retrieve video information. Please try again.';
    },

    async share() {
        if (!this.analysis?.webpage_url) return;
        const access = this.featureAccess('download.sharing');
        if (!access.allowed) {
            this.openUpgrade(access);
            return;
        }
        const shareData = { title: this.analysis.title, url: this.analysis.webpage_url };
        try {
            if (navigator.share) await navigator.share(shareData);
            else {
                await navigator.clipboard.writeText(this.analysis.webpage_url);
                this.shareState = 'Link copied';
                this.pulseMotion();
                window.setTimeout(() => { this.shareState = ''; }, 1800);
            }
        } catch (error) {
            if (error?.name !== 'AbortError') {
                this.clientError = 'Sharing is unavailable in this browser.';
                this.pulseMotion();
            }
        }
    },
});

document.addEventListener('DOMContentLoaded', () => {
    enhanceDateTimeInputs();
    enhanceSelectInputs();
    const modernControlObserver = new MutationObserver(() => {
        enhanceDateTimeInputs();
        enhanceSelectInputs();
    });
    modernControlObserver.observe(document.body, { childList: true, subtree: true });
    document.addEventListener('click', (event) => {
        if (!event.target.closest('.modern-select-host, .modern-date')) closeModernControls();
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') closeModernControls();
    });
    initAdminModalBehavior();
    document.querySelectorAll('[data-color-source]').forEach((picker) => {
        const key = picker.dataset.colorSource;
        const value = document.querySelector(`[data-color-value="${key}"]`);
        const reset = document.querySelector(`[data-color-reset="${key}"]`);
        if (!value) return;
        const sync = (next) => {
            const normalized = String(next).toUpperCase();
            picker.value = normalized;
            value.value = normalized;
        };
        picker.addEventListener('input', () => sync(picker.value));
        value.addEventListener('input', () => {
            if (/^#[0-9a-f]{6}$/i.test(value.value)) picker.value = value.value;
        });
        reset?.addEventListener('click', () => sync(key === 'footer_background_color' ? '#101638' : '#FFFFFF'));
    });

    document.querySelectorAll('[data-reorder-list]:not([data-reorder-readonly])').forEach((list) => {
        let dragged = null;

        list.addEventListener('dragstart', (event) => {
            dragged = event.target.closest('[data-reorder-id]');
            dragged?.classList.add('is-dragging');
        });
        list.addEventListener('dragend', () => {
            dragged?.classList.remove('is-dragging');
            dragged = null;
        });
        list.addEventListener('dragover', (event) => {
            event.preventDefault();
            const target = event.target.closest('[data-reorder-id]');
            if (!dragged || !target || target === dragged) return;
            const rect = target.getBoundingClientRect();
            list.insertBefore(dragged, event.clientY < rect.top + rect.height / 2 ? target : target.nextSibling);
        });
        list.addEventListener('drop', async (event) => {
            event.preventDefault();
            const ids = [...list.querySelectorAll('[data-reorder-id]')].map((item) => item.dataset.reorderId);
            const token = document.querySelector('meta[name="csrf-token"]')?.content;
            if (!list.dataset.reorderUrl || !token || !ids.length) return;
            try {
                await fetch(list.dataset.reorderUrl, { method: 'PATCH', headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token, 'X-Requested-With': 'XMLHttpRequest' }, body: JSON.stringify({ ids }) });
            } catch {
                list.classList.add('reorder-save-error');
                window.setTimeout(() => list.classList.remove('reorder-save-error'), 1800);
            }
        });
    });

    const motionItems = [...document.querySelectorAll('.admin-card, .results-card, .feature-card, .pricing-card')]
        .filter((item) => getComputedStyle(item).display !== 'none');
    motionItems.forEach((item) => item.classList.add('motion-reveal'));
    if ('IntersectionObserver' in window && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        const observer = new IntersectionObserver((entries, currentObserver) => {
            entries.filter((entry) => entry.isIntersecting).forEach((entry) => {
                entry.target.classList.add('is-visible');
                currentObserver.unobserve(entry.target);
            });
        }, { threshold: 0.08 });
        motionItems.forEach((item) => observer.observe(item));
    } else {
        motionItems.forEach((item) => item.classList.add('is-visible'));
    }
});

Alpine.start();
hydrateIcons();
