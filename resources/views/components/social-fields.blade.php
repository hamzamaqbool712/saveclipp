@props(['social' => null, 'order' => 1])
<label class="admin-field"><span>Platform name</span><input name="name" value="{{ $social?->name }}" placeholder="YouTube" required></label>
<label class="admin-field"><span>Brand icon</span><select name="icon" class="admin-select"><option value="youtube" @selected(($social?->icon ?? '') === 'youtube')>YouTube</option><option value="instagram" @selected(($social?->icon ?? '') === 'instagram')>Instagram</option><option value="facebook" @selected(($social?->icon ?? '') === 'facebook')>Facebook</option><option value="badge-x" @selected(($social?->icon ?? '') === 'badge-x')>X</option><option value="music-2" @selected(($social?->icon ?? '') === 'music-2')>TikTok</option></select></label>
<label class="admin-field"><span>Profile URL</span><input name="url" type="url" value="{{ $social?->url }}" placeholder="https://..." required></label>
<label class="admin-field"><span>Display order</span><input name="sort_order" type="number" min="0" value="{{ $order }}" required></label>
<label class="admin-toggle"><input type="checkbox" name="open_in_new_tab" value="1" @checked($social?->open_in_new_tab ?? true)><span></span><b>Open in new tab</b></label>
<label class="admin-toggle"><input type="checkbox" name="is_enabled" value="1" @checked($social?->is_enabled ?? true)><span></span><b>Enabled</b></label>
