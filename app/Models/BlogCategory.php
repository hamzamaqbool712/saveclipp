<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogCategory extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'slug', 'description', 'image', 'seo_title', 'meta_description', 'is_enabled', 'display_order'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
