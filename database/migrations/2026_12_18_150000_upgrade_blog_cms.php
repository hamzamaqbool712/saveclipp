<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('blog_articles', function (Blueprint $table): void {
            $table->timestamp('scheduled_at')->nullable()->after('published_at');
            $table->text('canonical_url')->nullable()->after('meta_description');
            $table->string('focus_keyword')->nullable()->after('canonical_url');
            $table->text('secondary_keywords')->nullable()->after('focus_keyword');
            $table->json('structured_data')->nullable()->after('secondary_keywords');
            $table->boolean('robots_index')->default(true)->after('canonical_url');
            $table->boolean('robots_follow')->default(true)->after('robots_index');
            $table->string('og_title')->nullable()->after('robots_follow');
            $table->text('og_description')->nullable()->after('og_title');
            $table->text('og_image')->nullable()->after('og_description');
            $table->string('twitter_card')->default('summary_large_image')->after('og_image');
            $table->unsignedTinyInteger('seo_score')->nullable()->after('twitter_card');
            $table->unsignedBigInteger('views_count')->default(0)->after('seo_score');
            $table->timestamp('last_viewed_at')->nullable()->after('views_count');
            $table->softDeletes();
        });

        Schema::create('blog_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('image')->nullable();
            $table->string('seo_title')->nullable();
            $table->text('meta_description')->nullable();
            $table->boolean('is_enabled')->default(true);
            $table->unsignedInteger('display_order')->default(0);
            $table->timestamps();
        });

        Schema::create('blog_tags', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('blog_article_tag', function (Blueprint $table): void {
            $table->foreignId('blog_article_id')->constrained('blog_articles')->cascadeOnDelete();
            $table->foreignId('blog_tag_id')->constrained('blog_tags')->cascadeOnDelete();
            $table->primary(['blog_article_id', 'blog_tag_id']);
        });

        Schema::create('blog_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_article_id')->constrained('blog_articles')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->string('slug');
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();
            $table->index(['blog_article_id', 'created_at']);
        });

        Schema::create('blog_article_views', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('blog_article_id')->constrained('blog_articles')->cascadeOnDelete();
            $table->string('visitor_hash', 64)->nullable()->index();
            $table->string('referrer', 500)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['blog_article_id', 'created_at']);
        });

        Schema::create('blog_media', function (Blueprint $table): void {
            $table->id();
            $table->string('disk')->default('public');
            $table->string('path');
            $table->string('original_name');
            $table->string('mime_type', 120);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('alt_text')->nullable();
            $table->string('title')->nullable();
            $table->text('caption')->nullable();
            $table->string('attribution')->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['mime_type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('blog_media');
        Schema::dropIfExists('blog_article_views');
        Schema::dropIfExists('blog_revisions');
        Schema::dropIfExists('blog_article_tag');
        Schema::dropIfExists('blog_tags');
        Schema::dropIfExists('blog_categories');
        Schema::table('blog_articles', function (Blueprint $table): void {
            $table->dropSoftDeletes();
            $table->dropColumn(['scheduled_at', 'canonical_url', 'focus_keyword', 'secondary_keywords', 'structured_data', 'robots_index', 'robots_follow', 'og_title', 'og_description', 'og_image', 'twitter_card', 'seo_score', 'views_count', 'last_viewed_at']);
        });
    }
};
