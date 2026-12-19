@props(['link' => null, 'order' => 1])
<label class="admin-field"><span>Label</span><input name="label" value="{{ $link?->label }}" required></label>
<label class="admin-field"><span>Destination</span><input name="url" value="{{ $link?->url }}" placeholder="/pricing or https://..." required></label>
<label class="admin-field"><span>Link type</span><select name="link_type" class="admin-select"><option value="internal" @selected(($link?->link_type ?? 'internal') === 'internal')>Internal</option><option value="external" @selected(($link?->link_type ?? '') === 'external')>External</option></select></label>
<label class="admin-field"><span>Display order</span><input name="sort_order" type="number" min="0" value="{{ $order }}" required></label>
<label class="admin-toggle"><input type="checkbox" name="open_in_new_tab" value="1" @checked($link?->open_in_new_tab ?? false)><span></span><b>Open in new tab</b></label>
<label class="admin-toggle"><input type="checkbox" name="is_enabled" value="1" @checked($link?->is_enabled ?? true)><span></span><b>Enabled</b></label>
