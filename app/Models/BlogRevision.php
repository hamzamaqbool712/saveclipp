<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogRevision extends Model
{
    use HasFactory;

    protected $fillable = ['blog_article_id', 'user_id', 'title', 'slug', 'excerpt', 'body', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
