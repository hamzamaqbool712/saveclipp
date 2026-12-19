<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class BlogArticle extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['slug', 'title', 'category', 'excerpt', 'body', 'tags', 'featured_image', 'meta_title', 'meta_description', 'canonical_url', 'focus_keyword', 'secondary_keywords', 'structured_data', 'robots_index', 'robots_follow', 'og_title', 'og_description', 'og_image', 'twitter_card', 'seo_score', 'views_count', 'last_viewed_at', 'status', 'is_featured', 'published_at', 'scheduled_at', 'author_id'];

    protected function casts(): array
    {
        return ['tags' => 'array', 'structured_data' => 'array', 'is_featured' => 'boolean', 'robots_index' => 'boolean', 'robots_follow' => 'boolean', 'published_at' => 'datetime', 'scheduled_at' => 'datetime', 'last_viewed_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(BlogRevision::class);
    }

    public function views(): HasMany
    {
        return $this->hasMany(BlogArticleView::class);
    }
}
