<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FooterLink;
use App\Models\FooterSection;
use App\Models\FooterSocial;
use App\Models\SiteSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class FooterController extends Controller
{
    public function index(): View
    {
        $settings = SiteSetting::query()->whereIn('key', $this->settingKeys())->pluck('value', 'key');
        $sections = FooterSection::with(['links' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])->orderBy('sort_order')->orderBy('id')->get();
        $socials = FooterSocial::orderBy('sort_order')->orderBy('id')->get();

        return view('admin.content.footer', compact('settings', 'sections', 'socials'));
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'footer_logo' => ['nullable', 'string', 'max:2048', 'regex:/^(?:https?:\\/\\/|\\/)/'],
            'footer_company_name' => ['required', 'string', 'max:100'],
            'footer_description' => ['nullable', 'string', 'max:1000'],
            'footer_copyright_text' => ['nullable', 'string', 'max:255'],
            'footer_copyright_year' => ['nullable', 'string', 'max:4', 'regex:/^\\d{4}$/'],
            'footer_logo_file' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ]);

        $data['footer_enabled'] = $request->boolean('footer_enabled');
        unset($data['footer_logo_file']);

        if ($request->hasFile('footer_logo_file')) {
            $oldLogo = SiteSetting::query()->where('key', 'footer_logo')->value('value');
            $path = $request->file('footer_logo_file')->store('branding/footer', 'public');
            $data['footer_logo'] = Storage::disk('public')->url($path);
            $this->deleteStoredLogo($oldLogo);
        }

        $this->persistSettings($data);

        return back()->with('notice', 'Footer settings saved.');
    }

    public function updateNewsletter(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'footer_newsletter_heading' => ['required', 'string', 'max:100'],
            'footer_newsletter_description' => ['nullable', 'string', 'max:255'],
            'footer_newsletter_placeholder' => ['required', 'string', 'max:100'],
            'footer_newsletter_button' => ['required', 'string', 'max:40'],
            'footer_newsletter_success' => ['required', 'string', 'max:255'],
            'footer_newsletter_error' => ['required', 'string', 'max:255'],
        ]);
        $data['footer_newsletter_enabled'] = $request->boolean('footer_newsletter_enabled');

        $this->persistSettings($data);

        return back()->with('notice', 'Newsletter settings saved.');
    }

    public function updateAppearance(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'footer_background_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'footer_text_color' => ['required', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);

        $this->persistSettings($data);

        return back()->with('notice', 'Footer appearance saved.');
    }

    public function removeLogo(): RedirectResponse
    {
        $logo = SiteSetting::query()->where('key', 'footer_logo')->value('value');
        $this->deleteStoredLogo($logo);
        SiteSetting::query()->where('key', 'footer_logo')->update(['value' => '']);

        return back()->with('notice', 'Footer logo removed.');
    }

    private function persistSettings(array $data): void
    {

        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(
                ['key' => $key],
                ['value' => is_bool($value) ? ($value ? '1' : '0') : (string) $value, 'type' => is_bool($value) ? 'boolean' : 'string', 'is_public' => true],
            );
        }
    }

    private function deleteStoredLogo(?string $logo): void
    {
        if ($logo === null || ! str_contains($logo, '/storage/branding/footer/')) {
            return;
        }

        Storage::disk('public')->delete(str($logo)->after('/storage/')->toString());
    }

    public function storeSection(Request $request): RedirectResponse
    {
        FooterSection::create($request->validate(['name' => ['required', 'string', 'max:80'], 'sort_order' => ['required', 'integer', 'min:0', 'max:10000']]));

        return back()->with('notice', 'Footer section added.');
    }

    public function updateSection(Request $request, FooterSection $section): RedirectResponse
    {
        $section->update($request->validate(['name' => ['required', 'string', 'max:80'], 'sort_order' => ['required', 'integer', 'min:0', 'max:10000']]));

        return back()->with('notice', 'Footer section updated.');
    }

    public function toggleSection(FooterSection $section): RedirectResponse
    {
        $section->update(['is_enabled' => ! $section->is_enabled]);

        return back()->with('notice', 'Footer section availability updated.');
    }

    public function destroySection(FooterSection $section): RedirectResponse
    {
        $section->delete();

        return back()->with('notice', 'Footer section removed.');
    }

    public function reorderSections(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $existing = FooterSection::whereIn('id', $ids)->pluck('id')->all();
        foreach (array_values(array_intersect($ids, $existing)) as $index => $id) {
            FooterSection::whereKey($id)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['status' => 'ok']);
    }

    public function storeLink(Request $request): RedirectResponse
    {
        FooterLink::create($this->validatedLink($request));

        return back()->with('notice', 'Footer link added.');
    }

    public function updateLink(Request $request, FooterLink $link): RedirectResponse
    {
        $link->update($this->validatedLink($request));

        return back()->with('notice', 'Footer link updated.');
    }

    public function toggleLink(FooterLink $link): RedirectResponse
    {
        $link->update(['is_enabled' => ! $link->is_enabled]);

        return back()->with('notice', 'Footer link availability updated.');
    }

    public function destroyLink(FooterLink $link): RedirectResponse
    {
        $link->delete();

        return back()->with('notice', 'Footer link removed.');
    }

    public function reorderLinks(Request $request, FooterSection $section): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $existing = FooterLink::where('footer_section_id', $section->id)->whereIn('id', $ids)->pluck('id')->all();
        foreach (array_values(array_intersect($ids, $existing)) as $index => $id) {
            FooterLink::whereKey($id)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['status' => 'ok']);
    }

    public function storeSocial(Request $request): RedirectResponse
    {
        FooterSocial::create($this->validatedSocial($request));

        return back()->with('notice', 'Social profile added.');
    }

    public function updateSocial(Request $request, FooterSocial $social): RedirectResponse
    {
        $social->update($this->validatedSocial($request));

        return back()->with('notice', 'Social profile updated.');
    }

    public function toggleSocial(FooterSocial $social): RedirectResponse
    {
        $social->update(['is_enabled' => ! $social->is_enabled]);

        return back()->with('notice', 'Social profile availability updated.');
    }

    public function destroySocial(FooterSocial $social): RedirectResponse
    {
        $social->delete();

        return back()->with('notice', 'Social profile removed.');
    }

    public function reorderSocials(Request $request): JsonResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']])['ids'];
        $existing = FooterSocial::whereIn('id', $ids)->pluck('id')->all();
        foreach (array_values(array_intersect($ids, $existing)) as $index => $id) {
            FooterSocial::whereKey($id)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['status' => 'ok']);
    }

    private function validatedLink(Request $request): array
    {
        return array_merge($request->validate([
            'footer_section_id' => ['required', 'integer', 'exists:footer_sections,id'],
            'label' => ['required', 'string', 'max:100'],
            'url' => ['required', 'string', 'max:2048', Rule::when($request->input('link_type') === 'external', ['url'], ['regex:/^\\/[^\\s]*$/'])],
            'link_type' => ['required', 'in:internal,external'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'open_in_new_tab' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
        ]), ['open_in_new_tab' => $request->boolean('open_in_new_tab'), 'is_enabled' => $request->boolean('is_enabled')]);
    }

    private function validatedSocial(Request $request): array
    {
        return array_merge($request->validate([
            'name' => ['required', 'string', 'max:60'],
            'icon' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/'],
            'url' => ['required', 'url', 'max:2048'],
            'sort_order' => ['required', 'integer', 'min:0', 'max:10000'],
            'open_in_new_tab' => ['sometimes', 'boolean'],
            'is_enabled' => ['sometimes', 'boolean'],
        ]), ['open_in_new_tab' => $request->boolean('open_in_new_tab'), 'is_enabled' => $request->boolean('is_enabled')]);
    }

    private function settingKeys(): array
    {
        return ['footer_enabled', 'footer_logo', 'footer_company_name', 'footer_description', 'footer_copyright_text', 'footer_copyright_year', 'footer_background_color', 'footer_text_color', 'footer_newsletter_enabled', 'footer_newsletter_heading', 'footer_newsletter_description', 'footer_newsletter_placeholder', 'footer_newsletter_button', 'footer_newsletter_success', 'footer_newsletter_error'];
    }
}
