<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    use HasFactory;

    protected $fillable = ['slug', 'title', 'header_subtitle', 'description', 'content', 'meta_title', 'meta_description', 'canonical_url', 'robots_index', 'effective_date', 'last_updated_at', 'published_at', 'status', 'is_enabled', 'updated_by'];

    protected function casts(): array
    {
        return ['effective_date' => 'date', 'last_updated_at' => 'datetime', 'published_at' => 'datetime', 'robots_index' => 'boolean', 'is_enabled' => 'boolean'];
    }
}
