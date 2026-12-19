<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogArticle;
use App\Models\BlogArticleView;
use App\Models\BlogCategory;
use App\Models\BlogMedia;
use App\Models\BlogRevision;
use App\Models\BlogTag;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\BlogSeoAnalyzer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlogController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->string('status')->toString();
        $search = $request->string('q')->trim()->toString();
        $query = BlogArticle::query()->with('author:id,name')->latest('updated_at');
        if ($status === 'trash') {
            $query->onlyTrashed();
        } else {
            $query->whereNotIn('status', ['trash']);
        }
        $query->when($search !== '', fn ($builder) => $builder->where(fn ($nested) => $nested->where('title', 'like', "%{$search}%")->orWhere('slug', 'like', "%{$search}%")));
        $query->when($request->filled('category'), fn ($builder) => $builder->where('category', $request->string('category')->toString()));
        $query->when($request->filled('author'), fn ($builder) => $builder->where('author_id', $request->integer('author')));
        $query->when($status !== '' && $status !== 'trash', fn ($builder) => $builder->where('status', $status));
        $query->when($request->filled('seo'), fn ($builder) => $builder->where('seo_score', $request->string('seo')->toString() === 'good' ? '>=' : '<', 80));

        $articles = $query->paginate(15)->withQueryString();
        $base = BlogArticle::query();

        return view('admin.content.articles', [
            'articles' => $articles,
            'search' => $search,
            'status' => $status,
            'categories' => BlogCategory::query()->orderBy('display_order')->orderBy('name')->get(),
            'authors' => User::query()->where('is_admin', true)->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'total' => (clone $base)->count(),
                'published' => (clone $base)->where('status', 'published')->count(),
                'drafts' => (clone $base)->where('status', 'draft')->count(),
                'scheduled' => (clone $base)->where('status', 'scheduled')->count(),
                'views' => (int) (clone $base)->sum('views_count'),
            ],
        ]);
    }

    public function create(): View
    {
        return view('admin.content.article-form', $this->editorData(new BlogArticle(['status' => 'draft', 'robots_index' => true, 'robots_follow' => true]), 'Create article'));
    }

    public function edit(BlogArticle $article): View
    {
        return view('admin.content.article-form', $this->editorData($article, 'Edit article'));
    }

    public function store(Request $request, BlogSeoAnalyzer $analyzer): RedirectResponse
    {
        $article = new BlogArticle;
        $this->persist($request, $article, $analyzer);

        return redirect()->route('admin.content.articles.edit', $article)->with('notice', 'Article saved as a draft.');
    }

    public function update(Request $request, BlogArticle $article, BlogSeoAnalyzer $analyzer): RedirectResponse
    {
        $this->createRevision($article, $request);
        $this->persist($request, $article, $analyzer);

        return redirect()->route('admin.content.articles.edit', $article)->with('notice', 'Article updated.');
    }

    public function autosave(Request $request, BlogArticle $article, BlogSeoAnalyzer $analyzer): JsonResponse
    {
        $this->persist($request, $article, $analyzer, true);

        return response()->json(['saved' => true, 'updated_at' => $article->fresh()->updated_at?->toIso8601String(), 'seo' => ['score' => $article->seo_score]]);
    }

    public function preview(BlogArticle $article): View
    {
        return view('admin.content.article-preview', ['article' => $article->load('author')]);
    }

    public function analyze(Request $request, BlogSeoAnalyzer $analyzer): JsonResponse
    {
        return response()->json($analyzer->analyze($request->all()));
    }

    public function duplicate(BlogArticle $article): RedirectResponse
    {
        $copy = $article->replicate(['views_count', 'published_at', 'scheduled_at']);
        $copy->title = $article->title.' (Copy)';
        $copy->slug = $this->uniqueSlug($article->slug.'-copy');
        $copy->status = 'draft';
        $copy->published_at = null;
        $copy->scheduled_at = null;
        $copy->author_id = request()->user('admin')->id;
        $copy->save();

        return redirect()->route('admin.content.articles.edit', $copy)->with('notice', 'Draft copy created.');
    }

    public function setStatus(Request $request, BlogArticle $article): RedirectResponse
    {
        $status = $request->validate(['status' => ['required', Rule::in(['draft', 'published', 'scheduled'])]])['status'];
        if ($status === 'scheduled') {
            $scheduledAt = $request->date('scheduled_at');
            abort_unless($scheduledAt !== null && $scheduledAt->isFuture(), 422, 'Choose a future publication date.');
            $article->update(['status' => 'scheduled', 'scheduled_at' => $scheduledAt, 'published_at' => $scheduledAt]);
        } elseif ($status === 'published') {
            $article->update(['status' => 'published', 'scheduled_at' => null, 'published_at' => $article->published_at ?: now()]);
        } else {
            $article->update(['status' => 'draft', 'scheduled_at' => null, 'published_at' => null]);
        }

        return back()->with('notice', 'Publication status updated.');
    }

    public function destroy(BlogArticle $article): RedirectResponse
    {
        $article->delete();

        return back()->with('notice', 'Article moved to trash.');
    }

    public function restore(int $article): RedirectResponse
    {
        BlogArticle::withTrashed()->findOrFail($article)->restore();

        return back()->with('notice', 'Article restored.');
    }

    public function forceDelete(int $article): RedirectResponse
    {
        BlogArticle::withTrashed()->findOrFail($article)->forceDelete();

        return back()->with('notice', 'Article permanently deleted.');
    }

    public function bulk(Request $request, BlogSeoAnalyzer $analyzer): RedirectResponse
    {
        $data = $request->validate(['action' => ['required', Rule::in(['publish', 'draft', 'trash', 'restore', 'delete'])], 'articles' => ['required', 'array'], 'articles.*' => ['integer']]);
        $query = BlogArticle::withTrashed()->whereKey($data['articles']);
        $query->get()->each(function (BlogArticle $article) use ($data): void {
            match ($data['action']) {
                'publish' => $article->update(['status' => 'published', 'published_at' => $article->published_at ?: now(), 'scheduled_at' => null]),
                'draft' => $article->update(['status' => 'draft', 'published_at' => null, 'scheduled_at' => null]),
                'trash' => $article->delete(),
                'restore' => $article->restore(),
                'delete' => $article->forceDelete(),
            };
        });

        return back()->with('notice', 'Bulk action completed.');
    }

    public function export(): StreamedResponse
    {
        $articles = BlogArticle::query()->latest()->get();

        return response()->streamDownload(function () use ($articles): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['title', 'slug', 'body', 'excerpt', 'category', 'tags', 'status', 'published_at', 'meta_title', 'meta_description']);
            foreach ($articles as $article) {
                fputcsv($handle, [$article->title, $article->slug, $article->body, $article->excerpt, $article->category, implode('|', $article->tags ?? []), $article->status, $article->published_at?->toIso8601String(), $article->meta_title, $article->meta_description]);
            }
            fclose($handle);
        }, 'saveclipp-articles.csv', ['Content-Type' => 'text/csv']);
    }

    public function import(): View
    {
        return view('admin.content.article-import');
    }

    public function categories(): View
    {
        return view('admin.content.blog-taxonomy', ['taxonomy' => 'categories', 'items' => BlogCategory::query()->orderBy('display_order')->orderBy('name')->paginate(20)]);
    }

    public function tags(): View
    {
        return view('admin.content.blog-taxonomy', ['taxonomy' => 'tags', 'items' => BlogTag::query()->orderBy('name')->paginate(20)]);
    }

    public function storeCategory(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'slug' => ['nullable', 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000']]);
        BlogCategory::create([...$data, 'slug' => Str::slug($data['slug'] ?: $data['name'])]);

        return back()->with('notice', 'Category created.');
    }

    public function storeTag(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:100'], 'slug' => ['nullable', 'string', 'max:120']]);
        BlogTag::create([...$data, 'slug' => Str::slug($data['slug'] ?: $data['name'])]);

        return back()->with('notice', 'Tag created.');
    }

    public function media(): View
    {
        return view('admin.content.blog-media', ['media' => BlogMedia::query()->latest()->paginate(24)]);
    }

    public function storeMedia(Request $request): RedirectResponse
    {
        $data = $request->validate(['media' => ['required', 'image', 'mimes:jpg,jpeg,png,webp,gif', 'max:10240'], 'alt_text' => ['nullable', 'string', 'max:255'], 'title' => ['nullable', 'string', 'max:255'], 'caption' => ['nullable', 'string', 'max:1000']]);
        $file = $data['media'];
        $path = $file->store('blog', 'public');
        BlogMedia::create(['path' => $path, 'original_name' => $file->getClientOriginalName(), 'mime_type' => $file->getMimeType(), 'size' => $file->getSize(), 'alt_text' => $data['alt_text'] ?? null, 'title' => $data['title'] ?? null, 'caption' => $data['caption'] ?? null, 'uploaded_by' => $request->user('admin')->id]);

        return back()->with('notice', 'Media uploaded.');
    }

    public function analytics(Request $request): View
    {
        $from = $request->date('from')?->startOfDay() ?: now()->subDays(29)->startOfDay();
        $to = $request->date('to')?->endOfDay() ?: now()->endOfDay();
        $views = BlogArticleView::query()->whereBetween('created_at', [$from, $to]);

        return view('admin.content.blog-analytics', ['from' => $from, 'to' => $to, 'totalViews' => (clone $views)->count(), 'uniqueVisitors' => (clone $views)->whereNotNull('visitor_hash')->distinct('visitor_hash')->count('visitor_hash'), 'topArticles' => BlogArticle::query()->orderByDesc('views_count')->limit(8)->get(['title', 'slug', 'views_count'])]);
    }

    public function settings(): View
    {
        $keys = ['blog_name', 'blog_seo_title_template', 'blog_default_meta_description', 'blog_articles_per_page', 'blog_url_structure', 'blog_reading_time_visible', 'blog_author_visible', 'blog_date_visible', 'blog_sitemap_enabled'];

        return view('admin.content.blog-settings', ['settings' => SiteSetting::query()->whereIn('key', $keys)->pluck('value', 'key'), 'keys' => $keys]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate(['blog_name' => ['nullable', 'string', 'max:160'], 'blog_seo_title_template' => ['nullable', 'string', 'max:200'], 'blog_default_meta_description' => ['nullable', 'string', 'max:320'], 'blog_articles_per_page' => ['required', 'integer', 'min:1', 'max:50'], 'blog_url_structure' => ['required', Rule::in(['blog/{slug}', '{slug}'])], 'blog_reading_time_visible' => ['sometimes', 'boolean'], 'blog_author_visible' => ['sometimes', 'boolean'], 'blog_date_visible' => ['sometimes', 'boolean'], 'blog_sitemap_enabled' => ['sometimes', 'boolean']]);
        foreach (['blog_reading_time_visible', 'blog_author_visible', 'blog_date_visible', 'blog_sitemap_enabled'] as $key) {
            $data[$key] = $request->boolean($key) ? '1' : '0';
        }
        foreach ($data as $key => $value) {
            SiteSetting::updateOrCreate(['key' => $key], ['value' => (string) $value, 'type' => 'string', 'is_public' => true]);
        }

        return back()->with('notice', 'Blog settings saved.');
    }

    private function persist(Request $request, BlogArticle $article, BlogSeoAnalyzer $analyzer, bool $autosave = false): void
    {
        $data = $this->validatedArticle($request, $article->id, $autosave);
        if ($autosave && $article->exists) {
            $data = array_merge($article->only(['title', 'slug', 'category', 'excerpt', 'body', 'status', 'scheduled_at', 'featured_image', 'meta_title', 'meta_description', 'focus_keyword', 'canonical_url', 'robots_index', 'robots_follow', 'og_title', 'og_description', 'og_image', 'twitter_card']), $data);
        }
        $data['slug'] = Str::slug($data['slug']);
        $data['author_id'] = $article->author_id ?: $request->user('admin')->id;
        $data['is_featured'] = $request->boolean('is_featured');
        $data['robots_index'] = $request->boolean('robots_index', true);
        $data['robots_follow'] = $request->boolean('robots_follow', true);
        $data['tags'] = $this->normalizeTags($request->input('tags', []));
        if ($data['status'] === 'published') {
            $data['published_at'] = $article->published_at ?: now();
            $data['scheduled_at'] = null;
        } elseif ($data['status'] === 'scheduled') {
            $data['published_at'] = $data['scheduled_at'];
        } elseif (! $autosave) {
            $data['published_at'] = null;
            $data['scheduled_at'] = null;
        }
        $data['seo_score'] = $analyzer->analyze([...$data, 'title' => $data['title']])['score'];
        $article->fill($data);
        $article->save();
        foreach ($data['tags'] as $tag) {
            BlogTag::firstOrCreate(['slug' => Str::slug($tag)], ['name' => $tag]);
        }
    }

    /** @return array<string, mixed> */
    private function validatedArticle(Request $request, ?int $ignoreId, bool $autosave): array
    {
        $data = $request->validate(['title' => [$autosave ? 'nullable' : 'required', 'string', 'max:180'], 'slug' => [$autosave ? 'nullable' : 'required', 'string', 'max:180', 'alpha_dash', Rule::unique('blog_articles', 'slug')->ignore($ignoreId)], 'category' => ['nullable', 'string', 'max:100'], 'excerpt' => ['nullable', 'string', 'max:1000'], 'body' => [$autosave ? 'nullable' : 'required', 'string', 'max:200000'], 'tags' => ['nullable'], 'status' => ['required', Rule::in(['draft', 'published', 'scheduled'])], 'scheduled_at' => ['nullable', 'date'], 'is_featured' => ['sometimes', 'boolean'], 'featured_image' => ['nullable', 'string', 'max:500'], 'meta_title' => ['nullable', 'string', 'max:180'], 'meta_description' => ['nullable', 'string', 'max:320'], 'focus_keyword' => ['nullable', 'string', 'max:100'], 'canonical_url' => ['nullable', 'url', 'max:500'], 'robots_index' => ['sometimes', 'boolean'], 'robots_follow' => ['sometimes', 'boolean'], 'og_title' => ['nullable', 'string', 'max:180'], 'og_description' => ['nullable', 'string', 'max:320'], 'og_image' => ['nullable', 'string', 'max:500'], 'twitter_card' => ['nullable', Rule::in(['summary', 'summary_large_image'])]]) + ['body' => $this->sanitizeHtml((string) $request->input('body', ''))];
        if ($data['status'] === 'scheduled' && (! filled($data['scheduled_at'] ?? null) || ! now()->parse($data['scheduled_at'])->isFuture())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Scheduled articles must have a future publication date.']);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    private function editorData(BlogArticle $article, string $title): array
    {
        return ['article' => $article, 'pageTitle' => $title, 'categories' => BlogCategory::query()->where('is_enabled', true)->orderBy('display_order')->orderBy('name')->get(), 'tags' => BlogTag::query()->orderBy('name')->get(), 'seo' => app(BlogSeoAnalyzer::class)->analyze($article->toArray())];
    }

    private function createRevision(BlogArticle $article, Request $request): void
    {
        BlogRevision::create(['blog_article_id' => $article->id, 'user_id' => $request->user('admin')->id, 'title' => $article->title, 'slug' => $article->slug, 'excerpt' => $article->excerpt, 'body' => $article->body, 'payload' => $article->toArray()]);
    }

    /** @return list<string> */
    private function normalizeTags(mixed $tags): array
    {
        $values = is_array($tags) ? $tags : preg_split('/[,|]/', (string) $tags);

        return array_values(array_unique(array_filter(array_map(fn ($tag): string => trim((string) $tag), $values ?: []))));
    }

    private function uniqueSlug(string $slug): string
    {
        $base = Str::slug($slug);
        $candidate = $base;
        $counter = 2;
        while (BlogArticle::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $base.'-'.$counter++;
        }

        return $candidate;
    }

    private function sanitizeHtml(string $html): string
    {
        $html = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $html) ?? $html;
        $html = preg_replace('/\s(on\w+)\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)/i', '', $html) ?? $html;
        $html = preg_replace('/(?:javascript|vbscript|data)\s*:/i', '', $html) ?? $html;

        return strip_tags($html, '<h2><h3><h4><h5><h6><p><ul><ol><li><a><strong><em><u><s><blockquote><table><thead><tbody><tr><th><td><br><img><video><source><pre><code><hr>');
    }
}
