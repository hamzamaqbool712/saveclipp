<header class="admin-page-heading legal-cms-heading legal-editor-heading">
    <div class="legal-cms-heading-copy">
        <nav class="legal-cms-breadcrumb" aria-label="Breadcrumb">
            <a href="{{ route('admin.content.index') }}">CMS</a>
            <i data-lucide="chevron-right" aria-hidden="true"></i>
            <a href="{{ route('admin.content.legal-pages') }}">Legal Pages</a>
            <i data-lucide="chevron-right" aria-hidden="true"></i>
            <span>Edit policy</span>
        </nav>
        <p class="admin-eyebrow">{{ $brandName }} compliance</p>
        <h1>Edit {{ $page->title }}</h1>
        <p>Keep this document accurate, accessible and ready for publication.</p>
    </div>
</header>

<form id="legal-page-editor" class="legal-editor-form" method="POST" action="{{ route('admin.content.legal-pages.update', $page) }}" data-legal-editor>
    @csrf
    @method('PUT')
    <div class="legal-editor-topbar">
        <a class="admin-secondary-button" href="{{ route('admin.content.legal-pages') }}"><i data-lucide="arrow-left" aria-hidden="true"></i> Back to legal pages</a>
        <div class="legal-editor-top-actions">
            <a class="admin-secondary-button" href="{{ route('admin.content.legal-pages.preview', $page) }}" target="_blank" rel="noopener noreferrer"><i data-lucide="scan-eye" aria-hidden="true"></i> Preview</a>
            <button class="admin-secondary-button" type="submit" data-submit-status="draft"><i data-lucide="save" aria-hidden="true"></i> Save draft</button>
            <button class="admin-primary-button" type="submit" data-submit-status="published"><i data-lucide="send" aria-hidden="true"></i> Publish changes</button>
        </div>
    </div>

    <div class="legal-editor-layout">
        <div class="legal-editor-main">
            <section class="admin-card legal-editor-card">
                <div class="admin-card-heading legal-section-heading"><div><h2><i data-lucide="file-pen-line" aria-hidden="true"></i> Page information</h2><p>Set the public identity and summary for this policy.</p></div></div>
                <div class="legal-field-grid">
                    <label class="legal-field"><span>Page title <em>*</em></span><input name="title" value="{{ old('title', $page->title) }}" required maxlength="160"><small class="legal-field-error">@error('title'){{ $message }}@enderror</small></label>
                    <label class="legal-field"><span>URL slug</span><div class="legal-slug-field"><span>/</span><input value="{{ $page->slug }}" readonly aria-describedby="slug-help"></div><small id="slug-help">The existing public route is preserved.</small></label>
                    <label class="legal-field"><span>Header subtitle</span><input name="header_subtitle" value="{{ old('header_subtitle', $page->header_subtitle) }}" maxlength="160"></label>
                    <label class="legal-field legal-field-full"><span>Short description</span><textarea name="description" rows="3" maxlength="500">{{ old('description', $page->description) }}</textarea></label>
                </div>
            </section>

            <section class="admin-card legal-editor-card">
                <div class="admin-card-heading legal-section-heading"><div><h2><i data-lucide="notebook-pen" aria-hidden="true"></i> Policy content</h2><p>Use structured formatting so visitors can scan the policy comfortably.</p></div><span class="admin-card-chip" data-editor-save-state>Saved</span></div>
                <div class="legal-rich-editor" data-editor-root>
                    <div class="legal-editor-toolbar" role="toolbar" aria-label="Policy content formatting">
                        <label class="sr-only" for="legal-block-format">Text style</label>
                        <select id="legal-block-format" data-editor-block aria-label="Text style"><option value="p">Paragraph</option><option value="h2">Heading 2</option><option value="h3">Heading 3</option><option value="h4">Heading 4</option><option value="h5">Heading 5</option><option value="h6">Heading 6</option></select>
                        <span class="legal-toolbar-divider" aria-hidden="true"></span>
                        @foreach(['bold' => 'Bold', 'italic' => 'Italic', 'underline' => 'Underline', 'strikeThrough' => 'Strikethrough'] as $command => $label)
                            <button type="button" data-editor-command="{{ $command }}" aria-label="{{ $label }}"><i data-lucide="{{ $command === 'bold' ? 'bold' : ($command === 'italic' ? 'italic' : ($command === 'underline' ? 'underline' : 'strikethrough')) }}" aria-hidden="true"></i></button>
                        @endforeach
                        <button type="button" data-editor-command="justifyLeft" aria-label="Align left"><i data-lucide="align-left" aria-hidden="true"></i></button><button type="button" data-editor-command="justifyCenter" aria-label="Align center"><i data-lucide="align-center" aria-hidden="true"></i></button><button type="button" data-editor-command="justifyRight" aria-label="Align right"><i data-lucide="align-right" aria-hidden="true"></i></button>
                        <button type="button" data-editor-command="insertUnorderedList" aria-label="Bullet list"><i data-lucide="list" aria-hidden="true"></i></button><button type="button" data-editor-command="insertOrderedList" aria-label="Numbered list"><i data-lucide="list-ordered" aria-hidden="true"></i></button><button type="button" data-editor-command="formatBlock" data-editor-value="blockquote" aria-label="Blockquote"><i data-lucide="quote" aria-hidden="true"></i></button>
                        <button type="button" data-editor-link aria-label="Insert hyperlink"><i data-lucide="link-2" aria-hidden="true"></i></button><button type="button" data-editor-table aria-label="Insert table"><i data-lucide="table-2" aria-hidden="true"></i></button><button type="button" data-editor-command="insertHorizontalRule" aria-label="Horizontal divider"><i data-lucide="minus" aria-hidden="true"></i></button>
                        <span class="legal-toolbar-divider" aria-hidden="true"></span><button type="button" data-editor-command="undo" aria-label="Undo"><i data-lucide="undo-2" aria-hidden="true"></i></button><button type="button" data-editor-command="redo" aria-label="Redo"><i data-lucide="redo-2" aria-hidden="true"></i></button><button type="button" data-editor-source-toggle aria-pressed="false"><i data-lucide="code-2" aria-hidden="true"></i> HTML</button><button type="button" data-editor-fullscreen aria-pressed="false"><i data-lucide="maximize-2" aria-hidden="true"></i> Fullscreen</button>
                    </div>
                    <textarea class="legal-editor-source" data-editor-source hidden aria-label="HTML source">{{ old('content', $page->content ?: '<p>Write your policy content here.</p>') }}</textarea>
                    <div class="legal-editor-canvas" data-editor-canvas contenteditable="true" role="textbox" aria-multiline="true" aria-label="Policy content"></div>
                    <textarea name="content" data-editor-input hidden required>{{ old('content', $page->content) }}</textarea>
                    <div class="legal-editor-footer"><span><strong data-editor-word-count>0</strong> words · <strong data-editor-reading-time>1 min read</strong></span><span data-editor-status>All changes saved</span></div>
                </div>
            </section>

            <section class="admin-card legal-editor-card">
                <div class="admin-card-heading legal-section-heading"><div><h2><i data-lucide="calendar-days" aria-hidden="true"></i> Policy dates</h2><p>Keep the document timeline clear for visitors.</p></div></div>
                <div class="legal-field-grid">
                    <label class="legal-field"><span>Effective date</span><input type="date" name="effective_date" value="{{ old('effective_date', $page->effective_date?->format('Y-m-d')) }}"></label>
                    <label class="legal-field"><span>Last updated</span><input value="{{ ($page->last_updated_at ?: $page->updated_at)?->format('M j, Y, g:i A') ?: 'Not updated yet' }}" readonly></label>
                </div>
            </section>
        </div>

        <aside class="legal-editor-sidebar">
            <section class="admin-card legal-editor-card">
                <div class="admin-card-heading legal-section-heading"><div><h2><i data-lucide="send" aria-hidden="true"></i> Publishing</h2><p>Drafts remain private until published and enabled.</p></div></div>
                <div class="legal-field-stack">
                    <label class="legal-field"><span>Publication status</span><select name="status" class="admin-select" data-status-select><option value="draft" @selected(old('status', $page->status) === 'draft')>Draft</option><option value="published" @selected(old('status', $page->status) === 'published')>Published</option></select></label>
                    <label class="legal-toggle-field"><input type="checkbox" name="is_enabled" value="1" @checked(old('is_enabled', $page->is_enabled))><span class="legal-toggle-control" aria-hidden="true"></span><span><strong>Visible on public site</strong><small>Only active published pages are publicly accessible.</small></span></label>
                    <div class="legal-readonly-row"><span>Footer visibility</span><strong>Managed in Footer CMS</strong></div>
                    <div class="legal-readonly-row"><span>Published date</span><strong>{{ $page->published_at?->format('M j, Y, g:i A') ?: 'Not published' }}</strong></div>
                </div>
            </section>

            <section class="admin-card legal-editor-card">
                <div class="admin-card-heading legal-section-heading"><div><h2><i data-lucide="search-check" aria-hidden="true"></i> SEO settings</h2><p>Control how search engines understand this policy.</p></div></div>
                <div class="legal-field-stack">
                    <label class="legal-field"><span>Meta title</span><input name="meta_title" value="{{ old('meta_title', $page->meta_title) }}" maxlength="160" data-seo-title><small><strong data-seo-title-count>0</strong>/160 characters</small></label>
                    <label class="legal-field"><span>Meta description</span><textarea name="meta_description" rows="4" maxlength="320" data-seo-description>{{ old('meta_description', $page->meta_description) }}</textarea><small><strong data-seo-description-count>0</strong>/320 characters</small></label>
                    <label class="legal-field"><span>Canonical URL</span><input type="url" name="canonical_url" value="{{ old('canonical_url', $page->canonical_url) }}" placeholder="Defaults to the public policy URL"></label>
                    <label class="legal-toggle-field"><input type="hidden" name="robots_index" value="0"><input type="checkbox" name="robots_index" value="1" @checked(old('robots_index', $page->robots_index ?? true))><span class="legal-toggle-control" aria-hidden="true"></span><span><strong>Allow search indexing</strong><small>Use noindex for policies that should stay out of search results.</small></span></label>
                    <div class="legal-search-preview"><span>Search result preview</span><strong data-seo-preview-title>{{ old('meta_title', $page->meta_title) ?: $page->title }}</strong><code>{{ route($page->slug) }}</code><p data-seo-preview-description>{{ old('meta_description', $page->meta_description) ?: ($page->description ?: 'Policy information from '.$brandName.'.') }}</p></div>
                </div>
            </section>
        </aside>
    </div>

    <div class="legal-editor-bottom-actions">
        <a class="admin-secondary-button" href="{{ route('admin.content.legal-pages') }}">Cancel</a>
        <div class="legal-editor-top-actions"><a class="admin-secondary-button" href="{{ route('admin.content.legal-pages.preview', $page) }}" target="_blank" rel="noopener noreferrer"><i data-lucide="scan-eye" aria-hidden="true"></i> Preview</a><button class="admin-secondary-button" type="submit" data-submit-status="draft"><i data-lucide="save" aria-hidden="true"></i> Save draft</button><button class="admin-primary-button" type="submit" data-submit-status="published"><i data-lucide="send" aria-hidden="true"></i> Publish changes</button></div>
    </div>
</form>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const form = document.querySelector('[data-legal-editor]');
    if (!form) return;
    const root = form.querySelector('[data-editor-root]');
    const canvas = form.querySelector('[data-editor-canvas]');
    const source = form.querySelector('[data-editor-source]');
    const input = form.querySelector('[data-editor-input]');
    const saveState = form.querySelector('[data-editor-save-state]');
    const editorStatus = form.querySelector('[data-editor-status]');
    let dirty = false;
    let sourceMode = false;

    const sanitize = (html) => {
        const wrapper = document.createElement('div');
        wrapper.innerHTML = html || '<p></p>';
        wrapper.querySelectorAll('script,style,iframe,object,embed,form').forEach((node) => node.remove());
        wrapper.querySelectorAll('*').forEach((node) => [...node.attributes].forEach((attribute) => {
            if (attribute.name.toLowerCase().startsWith('on') || /javascript\s*:/i.test(attribute.value)) node.removeAttribute(attribute.name);
        }));
        return wrapper.innerHTML;
    };
    const setDirty = () => {
        dirty = true;
        if (saveState) saveState.textContent = 'Unsaved changes';
        if (editorStatus) editorStatus.textContent = 'Unsaved changes';
    };
    const sync = (markAsDirty = true) => {
        const html = sanitize(sourceMode ? source.value : canvas.innerHTML);
        input.value = html;
        if (!sourceMode) source.value = html;
        const words = (canvas.innerText || source.value.replace(/<[^>]+>/g, ' ')).trim().split(/\s+/).filter(Boolean).length;
        form.querySelector('[data-editor-word-count]').textContent = words;
        form.querySelector('[data-editor-reading-time]').textContent = `${Math.max(1, Math.ceil(words / 200))} min read`;
        if (markAsDirty) setDirty();
    };
    canvas.innerHTML = sanitize(source.value);
    input.value = sanitize(input.value);
    source.value = input.value;
    sync(false);
    dirty = false;
    saveState.textContent = 'All changes saved';
    editorStatus.textContent = 'All changes saved';

    root.querySelectorAll('[data-editor-command]').forEach((button) => button.addEventListener('click', () => {
        canvas.focus();
        document.execCommand(button.dataset.editorCommand, false, button.dataset.editorValue || null);
        sync();
    }));
    root.querySelector('[data-editor-block]')?.addEventListener('change', (event) => { canvas.focus(); document.execCommand('formatBlock', false, event.target.value); sync(); });
    root.querySelector('[data-editor-link]')?.addEventListener('click', () => { const url = window.prompt('Enter a secure URL'); if (!url || !/^https?:\/\//i.test(url)) return; canvas.focus(); document.execCommand('createLink', false, url); sync(); });
    root.querySelector('[data-editor-table]')?.addEventListener('click', () => { canvas.focus(); document.execCommand('insertHTML', false, '<table><thead><tr><th>Heading</th><th>Heading</th></tr></thead><tbody><tr><td>Content</td><td>Content</td></tr></tbody></table><p><br></p>'); sync(); });
    root.querySelector('[data-editor-source-toggle]')?.addEventListener('click', (event) => { sourceMode = !sourceMode; if (sourceMode) { source.value = sanitize(canvas.innerHTML); canvas.hidden = true; source.hidden = false; } else { canvas.innerHTML = sanitize(source.value); source.hidden = true; canvas.hidden = false; } event.currentTarget.setAttribute('aria-pressed', String(sourceMode)); sync(false); });
    root.querySelector('[data-editor-fullscreen]')?.addEventListener('click', (event) => { form.classList.toggle('is-fullscreen'); event.currentTarget.setAttribute('aria-pressed', String(form.classList.contains('is-fullscreen'))); document.body.classList.toggle('legal-editor-body-lock', form.classList.contains('is-fullscreen')); });
    canvas.addEventListener('input', sync);
    source.addEventListener('input', sync);
    form.querySelectorAll('[data-seo-title], [data-seo-description]').forEach((field) => field.addEventListener('input', () => {
        const title = form.querySelector('[data-seo-title]')?.value || @json($page->title);
        const description = form.querySelector('[data-seo-description]')?.value || @json($page->description ?: 'Policy information from '.$brandName.'.');
        form.querySelector('[data-seo-title-count]').textContent = title.length;
        form.querySelector('[data-seo-description-count]').textContent = description.length;
        form.querySelector('[data-seo-preview-title]').textContent = title;
        form.querySelector('[data-seo-preview-description]').textContent = description;
        setDirty();
    }));
    form.querySelectorAll('[data-submit-status]').forEach((button) => button.addEventListener('click', () => { form.querySelector('[name="status"]').value = button.dataset.submitStatus; input.value = sanitize(sourceMode ? source.value : canvas.innerHTML); dirty = false; editorStatus.textContent = 'Saving…'; form.querySelectorAll('[data-submit-status]').forEach((submitButton) => { submitButton.disabled = true; submitButton.classList.add('is-loading'); }); }));
    form.addEventListener('submit', () => { input.value = sanitize(sourceMode ? source.value : canvas.innerHTML); dirty = false; });
    window.addEventListener('beforeunload', (event) => { if (dirty) { event.preventDefault(); event.returnValue = ''; } });
    form.querySelectorAll('[data-seo-title], [data-seo-description]').forEach((field) => field.dispatchEvent(new Event('input')));
    dirty = false;
    saveState.textContent = 'All changes saved';
    editorStatus.textContent = 'All changes saved';
});
</script>
@endpush
