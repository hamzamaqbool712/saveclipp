<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\ContactMessage;
use App\Models\Faq;
use App\Models\NewsletterSubscriber;
use App\Models\Page;
use App\Models\Plan;
use App\Models\SiteSetting;
use App\Services\HeroMediaService;
use App\Services\PlatformSpreadsheetService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ContentController extends Controller
{
    public function index(): View
    {
        return view('admin.content.index', ['counts' => ['pages' => Page::count(), 'articles' => BlogArticle::count(), 'faqs' => Faq::count(), 'messages' => ContactMessage::where('status', 'new')->count(), 'subscribers' => NewsletterSubscriber::where('status', 'active')->count()]]);
    }

    public function landingPage(): View
    {
        $settings = SiteSetting::query()->whereIn('key', [
            'hero_image_url',
            'hero_demo_video_url',
            'hero_animation_enabled',
            'hero_illustration_enabled',
            'hero_illustration_animation_enabled',
            'hero_illustration_animation_speed',
            'hero_illustration_orbits_enabled',
            'hero_illustration_platforms',
            'hero_illustration_primary_color',
            'hero_illustration_secondary_color',
        ])->pluck('value', 'key');

        $heroImageUrl = HeroMediaService::localUrl((string) ($settings['hero_image_url'] ?? ''))
            ?? HeroMediaService::DEFAULT_IMAGE_URL;

        return view('admin.content.landing-page', [
            'settings' => $settings,
            'heroImageUrl' => $heroImageUrl,
        ]);
    }

    public function updateHeroMedia(Request $request, HeroMediaService $heroMedia): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', 'in:save,remove,reset,reset_illustration'],
            'hero_image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240', 'dimensions:min_width=640,min_height=360,max_width=3840,max_height=2160'],
            'hero_demo_video' => ['nullable', 'file', 'mimes:mp4,webm,mov', 'max:102400'],
            'remove_demo_video' => ['sometimes', 'boolean'],
            'hero_animation_enabled' => ['sometimes', 'boolean'],
            'hero_illustration_enabled' => ['sometimes', 'boolean'],
            'hero_illustration_animation_enabled' => ['sometimes', 'boolean'],
            'hero_illustration_animation_speed' => ['sometimes', 'in:0.75,1,1.25'],
            'hero_illustration_orbits_enabled' => ['sometimes', 'boolean'],
            'hero_illustration_controls_present' => ['sometimes', 'boolean'],
            'hero_illustration_platforms_present' => ['sometimes', 'boolean'],
            'hero_illustration_platforms' => ['nullable', 'array'],
            'hero_illustration_platforms.*' => ['string', 'in:youtube,tiktok,instagram,facebook,x,vimeo,dailymotion'],
            'hero_illustration_primary_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'hero_illustration_secondary_color' => ['sometimes', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);

        $currentImageUrl = (string) SiteSetting::query()->where('key', 'hero_image_url')->value('value');
        $currentVideoUrl = (string) SiteSetting::query()->where('key', 'hero_demo_video_url')->value('value');

        if (in_array($data['action'], ['remove', 'reset'], true) || $request->hasFile('hero_image')) {
            $heroMedia->removeManagedAsset($currentImageUrl);
            $imageUrl = $request->hasFile('hero_image')
                ? $heroMedia->storeImage($request->file('hero_image'))
                : HeroMediaService::DEFAULT_IMAGE_URL;

            SiteSetting::updateOrCreate(
                ['key' => 'hero_image_url'],
                ['value' => $imageUrl, 'type' => 'string', 'is_public' => true],
            );
        } elseif (HeroMediaService::localUrl($currentImageUrl) === null) {
            SiteSetting::updateOrCreate(
                ['key' => 'hero_image_url'],
                ['value' => HeroMediaService::DEFAULT_IMAGE_URL, 'type' => 'string', 'is_public' => true],
            );
        }

        if ($request->hasFile('hero_demo_video')) {
            $heroMedia->removeManagedAsset($currentVideoUrl);
            SiteSetting::updateOrCreate(
                ['key' => 'hero_demo_video_url'],
                ['value' => $heroMedia->storeVideo($request->file('hero_demo_video')), 'type' => 'string', 'is_public' => true],
            );
        } elseif ($request->boolean('remove_demo_video')) {
            $heroMedia->removeManagedAsset($currentVideoUrl);
            SiteSetting::updateOrCreate(
                ['key' => 'hero_demo_video_url'],
                ['value' => '', 'type' => 'string', 'is_public' => true],
            );
        }

        if ($data['action'] === 'save') {
            SiteSetting::updateOrCreate(
                ['key' => 'hero_animation_enabled'],
                ['value' => $request->boolean('hero_animation_enabled') ? '1' : '0', 'type' => 'boolean', 'is_public' => true],
            );

            if ($request->has('hero_illustration_controls_present')) {
                $platformKeys = ['youtube', 'tiktok', 'instagram', 'facebook', 'x', 'vimeo', 'dailymotion'];
                $selectedPlatforms = $request->has('hero_illustration_platforms_present')
                    ? array_values(array_intersect($platformKeys, $request->input('hero_illustration_platforms', [])))
                    : $platformKeys;
                $illustrationSettings = [
                    'hero_illustration_enabled' => $request->boolean('hero_illustration_enabled') ? '1' : '0',
                    'hero_illustration_animation_enabled' => $request->boolean('hero_illustration_animation_enabled') ? '1' : '0',
                    'hero_illustration_animation_speed' => (string) $request->input('hero_illustration_animation_speed', '1'),
                    'hero_illustration_orbits_enabled' => $request->boolean('hero_illustration_orbits_enabled') ? '1' : '0',
                    'hero_illustration_platforms' => json_encode($selectedPlatforms, JSON_THROW_ON_ERROR),
                    'hero_illustration_primary_color' => $request->input('hero_illustration_primary_color', '#8b3dff'),
                    'hero_illustration_secondary_color' => $request->input('hero_illustration_secondary_color', '#5b2be8'),
                ];

                foreach ($illustrationSettings as $key => $value) {
                    SiteSetting::updateOrCreate(
                        ['key' => $key],
                        ['value' => $value, 'type' => $this->illustrationSettingType($key), 'is_public' => true],
                    );
                }
            }
        }

        if ($data['action'] === 'reset_illustration') {
            foreach ([
                'hero_illustration_enabled' => '1',
                'hero_illustration_animation_enabled' => '1',
                'hero_illustration_animation_speed' => '1',
                'hero_illustration_orbits_enabled' => '1',
                'hero_illustration_platforms' => json_encode(['youtube', 'tiktok', 'instagram', 'facebook', 'x', 'vimeo', 'dailymotion'], JSON_THROW_ON_ERROR),
                'hero_illustration_primary_color' => '#8b3dff',
                'hero_illustration_secondary_color' => '#5b2be8',
            ] as $key => $value) {
                SiteSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value, 'type' => $this->illustrationSettingType($key), 'is_public' => true],
                );
            }
        }

        Cache::forget('marketing.settings');

        return redirect()->route('admin.content.landing-page')->with('notice', match ($data['action']) {
            'remove' => 'Hero image removed. The default landscape is active.',
            'reset' => 'Hero image reset to the default landscape.',
            'reset_illustration' => 'Hero illustration reset to the default design.',
            default => 'Hero media settings saved.',
        });
    }

    public function articles(): View
    {
        $articles = BlogArticle::with('author:id,name')->latest()->paginate(15);

        return view('admin.content.articles', compact('articles'));
    }

    public function legalPages(): View
    {
        $pages = Page::query()->whereIn('slug', ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'])->orderBy('title')->get();

        return view('admin.content.legal-pages', ['pages' => $pages, 'editingPage' => null]);
    }

    public function editLegalPage(Page $page): View
    {
        abort_unless(in_array($page->slug, ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'], true), 404);

        $pages = Page::query()->whereIn('slug', ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'])->orderBy('title')->get();

        return view('admin.content.legal-pages', ['pages' => $pages, 'editingPage' => $page]);
    }

    public function previewLegalPage(Page $page): View
    {
        abort_unless(in_array($page->slug, ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'], true), 404);
        $page->setAttribute('content', $this->sanitizeCmsHtml((string) $page->content));

        return view('admin.content.legal-preview', ['page' => $page]);
    }

    public function updateLegalPage(Request $request, Page $page): RedirectResponse
    {
        abort_unless(in_array($page->slug, ['privacy', 'terms', 'dmca', 'disclaimer', 'cookie-policy', 'refund-policy'], true), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'header_subtitle' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:50000'],
            'meta_title' => ['nullable', 'string', 'max:160'],
            'meta_description' => ['nullable', 'string', 'max:320'],
            'canonical_url' => ['nullable', 'url', 'max:500'],
            'robots_index' => ['sometimes', 'boolean'],
            'effective_date' => ['nullable', 'date'],
            'status' => ['required', 'in:draft,published'],
        ]);
        $data['content'] = $this->sanitizeCmsHtml($data['content']);
        $data['is_enabled'] = $request->boolean('is_enabled');
        $data['robots_index'] = $request->boolean('robots_index', true);
        $data['updated_by'] = $request->user('admin')->id;
        $data['last_updated_at'] = now();
        $data['published_at'] = $data['status'] === 'published' ? ($page->published_at ?: now()) : null;
        $page->update($data);
        Cache::forget('marketing.settings');

        return back()->with('notice', "{$page->title} saved.");
    }

    public function storeArticle(Request $request): RedirectResponse
    {
        $data = $this->articleData($request);
        $data['slug'] = str($data['slug'])->slug()->toString();
        $data['author_id'] = $request->user('admin')->id;
        $data['published_at'] = $data['status'] === 'published' ? now() : null;
        BlogArticle::create($data);

        return back()->with('notice', 'Article saved.');
    }

    public function updateArticle(Request $request, BlogArticle $article): RedirectResponse
    {
        $data = $this->articleData($request, $article->id);
        $data['slug'] = str($data['slug'])->slug()->toString();
        $data['published_at'] = $data['status'] === 'published' ? ($article->published_at ?: now()) : null;
        $data['author_id'] = $article->author_id ?: $request->user('admin')->id;
        $article->update($data);

        return back()->with('notice', 'Article updated.');
    }

    public function destroyArticle(BlogArticle $article): RedirectResponse
    {
        $article->delete();

        return back()->with('notice', 'Article removed.');
    }

    public function importArticles(Request $request, PlatformSpreadsheetService $spreadsheet): RedirectResponse
    {
        $data = $request->validate([
            'article_file' => ['required', 'file', 'max:10240', 'mimes:csv,txt,xlsx,json'],
            'duplicate_mode' => ['required', 'in:skip,update'],
            'import_status' => ['required', 'in:draft,published'],
        ]);
        $extension = strtolower($data['article_file']->getClientOriginalExtension());
        $parsed = $extension === 'json'
            ? $this->readArticleJson($data['article_file']->getRealPath())
            : $spreadsheet->read($data['article_file']);
        $required = ['title', 'slug', 'body'];
        $missing = array_diff($required, $parsed['headers']);
        if ($missing !== []) {
            return back()->withErrors(['article_file' => 'Missing required columns: '.implode(', ', $missing)]);
        }
        $created = $updated = $skipped = $invalid = 0;
        foreach ($parsed['rows'] as $row) {
            $title = trim((string) ($row['title'] ?? ''));
            $slug = str((string) ($row['slug'] ?? $title))->slug()->toString();
            $body = trim((string) ($row['body'] ?? $row['content'] ?? ''));
            if ($title === '' || $slug === '' || $body === '') {
                $invalid++;

                continue;
            }
            $article = BlogArticle::query()->where('slug', $slug)->first();
            if ($article && $data['duplicate_mode'] === 'skip') {
                $skipped++;

                continue;
            }
            $attributes = [
                'title' => $title,
                'slug' => $slug,
                'category' => trim((string) ($row['category'] ?? '')) ?: null,
                'excerpt' => trim((string) ($row['excerpt'] ?? '')) ?: null,
                'body' => $this->sanitizeCmsHtml($body),
                'tags' => array_values(array_filter(array_map('trim', preg_split('/[,|]/', (string) ($row['tags'] ?? '')) ?: []))),
                'featured_image' => trim((string) ($row['featured_image_url'] ?? $row['featured_image'] ?? '')) ?: null,
                'meta_title' => trim((string) ($row['seo_title'] ?? $row['meta_title'] ?? '')) ?: null,
                'meta_description' => trim((string) ($row['meta_description'] ?? '')) ?: null,
                'status' => $data['import_status'],
                'is_featured' => filter_var($row['is_featured'] ?? false, FILTER_VALIDATE_BOOLEAN),
                'published_at' => $data['import_status'] === 'published' ? now() : null,
                'author_id' => $request->user('admin')->id,
            ];
            if ($article) {
                $article->update($attributes);
                $updated++;
            } else {
                BlogArticle::create($attributes);
                $created++;
            }
        }

        return back()->with('notice', "Blog import complete: {$created} added, {$updated} updated, {$skipped} skipped, {$invalid} invalid.");
    }

    private function articleData(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:180'],
            'slug' => ['required', 'string', 'max:180', 'alpha_dash', Rule::unique('blog_articles', 'slug')->ignore($ignoreId)],
            'category' => ['nullable', 'string', 'max:80'],
            'excerpt' => ['nullable', 'string', 'max:1000'],
            'body' => ['required', 'string', 'max:50000'],
            'status' => ['required', 'in:draft,published'],
            'is_featured' => ['sometimes', 'boolean'],
        ]) + ['body' => $this->sanitizeCmsHtml($request->string('body')->toString()), 'is_featured' => $request->boolean('is_featured')];
    }

    /** @return array{headers: list<string>, rows: list<array<string, mixed>>} */
    private function readArticleJson(string $path): array
    {
        $decoded = json_decode(file_get_contents($path) ?: '', true, 512, JSON_THROW_ON_ERROR);
        $rows = array_is_list($decoded) ? $decoded : ($decoded['articles'] ?? []);
        $rows = array_values(array_filter($rows, 'is_array'));

        return ['headers' => array_values(array_unique(array_merge(['title', 'slug', 'body'], array_keys($rows[0] ?? [])))), 'rows' => $rows];
    }

    public function pricing(): View
    {
        return view('admin.content.pricing', ['plans' => Plan::orderBy('sort_order')->get(), 'faqs' => Faq::orderBy('sort_order')->get()]);
    }

    public function storeFaq(Request $request): RedirectResponse
    {
        Faq::create($this->validatedFaq($request) + ['updated_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Pricing FAQ added.');
    }

    public function updateFaq(Request $request, Faq $faq): RedirectResponse
    {
        $faq->update($this->validatedFaq($request) + ['updated_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Pricing FAQ updated.');
    }

    public function destroyFaq(Faq $faq): RedirectResponse
    {
        $faq->delete();

        return back()->with('notice', 'Pricing FAQ removed.');
    }

    private function validatedFaq(Request $request): array
    {
        return $request->validate(['question' => ['required', 'string', 'max:255'], 'answer' => ['required', 'string', 'max:5000'], 'category' => ['nullable', 'string', 'max:80'], 'status' => ['required', 'in:draft,published'], 'sort_order' => ['required', 'integer', 'min:0', 'max:10000']]);
    }

    private function illustrationSettingType(string $key): string
    {
        return match (true) {
            $key === 'hero_illustration_platforms' => 'json',
            in_array($key, ['hero_illustration_animation_speed', 'hero_illustration_primary_color', 'hero_illustration_secondary_color'], true) => 'string',
            default => 'boolean',
        };
    }

    private function sanitizeCmsHtml(string $html): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/\s(on\w+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/javascript\s*:/i', '', $html) ?? $html;

        return strip_tags($html, '<h2><h3><h4><p><ul><ol><li><a><strong><em><blockquote><table><thead><tbody><tr><th><td><br>');
    }
}
