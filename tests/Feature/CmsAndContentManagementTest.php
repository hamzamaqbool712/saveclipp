<?php

namespace Tests\Feature;

use App\Models\Advertisement;
use App\Models\BlogArticle;
use App\Models\LandingStatistic;
use App\Models\Page;
use App\Models\SiteSetting;
use App\Models\User;
use App\Services\AdvertisementService;
use App\Services\TrustedStatisticsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class CmsAndContentManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_publish_a_sanitized_legal_page(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $page = Page::query()->where('slug', 'privacy')->firstOrFail();

        $this->actingAs($admin, 'admin')->put(route('admin.content.legal-pages.update', $page), [
            'title' => 'Privacy Policy',
            'header_subtitle' => 'Your privacy matters',
            'description' => 'How VidDownloader handles personal information.',
            'content' => '<h2>Privacy</h2><script>alert(1)</script><p>We protect your information.</p>',
            'meta_title' => 'Privacy Policy',
            'meta_description' => 'Privacy details.',
            'canonical_url' => route('privacy'),
            'robots_index' => 1,
            'effective_date' => '2026-12-17',
            'status' => 'published',
            'is_enabled' => 1,
        ])->assertRedirect();

        $this->get(route('privacy'))->assertOk()->assertSee('We protect your information.')->assertDontSee('alert(1)');
        $this->assertDatabaseHas('pages', ['id' => $page->id, 'status' => 'published', 'robots_index' => 1, 'canonical_url' => route('privacy')]);
        $this->get(route('privacy'))->assertSee('<link rel="canonical" href="'.route('privacy').'">', false)->assertSee('name="robots" content="index,follow"', false);
    }

    public function test_legal_pages_have_a_compact_index_and_separate_editor_preview(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $page = Page::query()->where('slug', 'privacy')->firstOrFail();

        $this->actingAs($admin, 'admin')->get(route('admin.content.legal-pages'))
            ->assertOk()
            ->assertSee('CMS')
            ->assertSee('Legal Pages')
            ->assertSee("Manage, update and publish your website's legal policies and compliance documents.", false)
            ->assertSee('Edit policy')
            ->assertSee('Private until published')
            ->assertDontSee('data-legal-editor');

        $this->actingAs($admin, 'admin')->get(route('admin.content.legal-pages.edit', $page))
            ->assertOk()
            ->assertSee('Page information')
            ->assertSee('data-legal-editor', false)
            ->assertSee('HTML')
            ->assertSee('Fullscreen');

        $this->actingAs($admin, 'admin')->get(route('admin.content.legal-pages.preview', $page))
            ->assertOk()
            ->assertSee('Preview policy')
            ->assertSee($page->title);
    }

    public function test_draft_legal_pages_remain_private_while_admin_preview_is_available(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $page = Page::query()->where('slug', 'terms')->firstOrFail();

        $this->actingAs($admin, 'admin')->put(route('admin.content.legal-pages.update', $page), [
            'title' => $page->title,
            'header_subtitle' => $page->header_subtitle,
            'description' => $page->description,
            'content' => '<h2>Private draft</h2><p>Review only.</p>',
            'meta_title' => 'Private terms',
            'meta_description' => 'Private draft terms.',
            'effective_date' => null,
            'status' => 'draft',
            'is_enabled' => 1,
            'robots_index' => 0,
        ])->assertRedirect();

        $this->get(route('terms'))->assertNotFound();
        $this->actingAs($admin, 'admin')->get(route('admin.content.legal-pages.preview', $page->fresh()))->assertOk()->assertSee('Private draft');
    }

    public function test_admin_can_import_blog_articles_from_csv_as_drafts(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);
        $file = UploadedFile::fake()->createWithContent('articles.csv', "title,slug,body,category,tags\nImported guide,imported-guide,<p>Useful guide</p>,Guides,quality|formats\n");

        $this->actingAs($admin, 'admin')->post(route('admin.content.articles.import'), [
            'article_file' => $file,
            'duplicate_mode' => 'skip',
            'import_status' => 'draft',
        ])->assertRedirect();

        $article = BlogArticle::query()->where('slug', 'imported-guide')->firstOrFail();
        $this->assertSame('draft', $article->status);
        $this->assertSame(['quality', 'formats'], $article->tags);
    }

    public function test_live_ads_take_priority_over_dummy_ads_for_a_placement(): void
    {
        SiteSetting::updateOrCreate(['key' => 'ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'dummy_ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);
        SiteSetting::updateOrCreate(['key' => 'live_ads_enabled'], ['value' => '1', 'type' => 'boolean', 'is_public' => false]);

        $attributes = ['name' => 'Test ad', 'placement' => 'top_banner', 'target_pages' => ['home'], 'position' => 'top', 'size' => 'responsive', 'is_enabled' => true];
        Advertisement::create($attributes + ['provider' => 'dummy']);
        $live = Advertisement::create($attributes + ['provider' => 'custom']);

        $placements = app(AdvertisementService::class)->forPlacement('top_banner', 'home');

        $this->assertCount(1, $placements);
        $this->assertSame($live->id, $placements->first()->id);
    }

    public function test_trusted_statistics_manual_mode_is_global_and_does_not_replace_real_metrics(): void
    {
        $statistic = LandingStatistic::query()->where('stat_key', 'videos_downloaded')->firstOrFail();
        SiteSetting::updateOrCreate(['key' => 'trusted_stats_mode'], ['value' => 'manual', 'type' => 'string', 'is_public' => true]);
        $statistic->update(['manual_value' => '5M+', 'description' => 'Illustrative total']);

        $service = app(TrustedStatisticsService::class);
        $service->forgetCache();
        $manual = $service->publicData();

        $this->assertSame('manual', $manual['mode']);
        $this->assertSame('5M+', $manual['cards'][0]['value']);
        $this->assertTrue($manual['cards'][0]['illustrative']);

        SiteSetting::updateOrCreate(['key' => 'trusted_stats_mode'], ['value' => 'realtime', 'type' => 'string', 'is_public' => true]);
        $service->forgetCache();
        $realtime = $service->publicData();

        $this->assertSame('realtime', $realtime['mode']);
        $this->assertNotSame('5M+', $realtime['cards'][0]['value']);
    }

    public function test_admin_blog_workspace_and_public_scheduled_visibility_work(): void
    {
        $admin = User::factory()->create(['is_admin' => true, 'admin_role' => 'super_admin']);

        $this->actingAs($admin, 'admin')->get(route('admin.content.articles.create'))->assertOk()->assertSee('Create article');

        $this->actingAs($admin, 'admin')->post(route('admin.content.articles.store'), [
            'title' => 'A safe publishing workflow',
            'slug' => 'safe-publishing-workflow',
            'body' => '<h2>Workflow</h2><p>'.str_repeat('Useful editorial guidance. ', 30).'</p>',
            'excerpt' => 'A useful guide for editors.',
            'status' => 'published',
            'meta_title' => 'Safe publishing workflow',
            'meta_description' => str_repeat('A useful editorial description. ', 6),
            'robots_index' => 1,
            'robots_follow' => 1,
        ])->assertRedirect();

        $this->actingAs($admin, 'admin')->get(route('admin.content.articles'))->assertOk()->assertSee('A safe publishing workflow');
        $this->get(route('blog.detail', 'safe-publishing-workflow'))->assertOk()->assertSee('A safe publishing workflow')->assertSee('application/ld+json');

        BlogArticle::query()->create(['title' => 'Future article', 'slug' => 'future-article', 'body' => '<p>Not public yet.</p>', 'status' => 'scheduled', 'published_at' => now()->addDay(), 'scheduled_at' => now()->addDay(), 'robots_index' => true, 'robots_follow' => true]);
        $this->get(route('blog.detail', 'future-article'))->assertNotFound();
        $this->get(route('sitemap'))->assertOk()->assertSee('safe-publishing-workflow')->assertDontSee('future-article');
    }
}
