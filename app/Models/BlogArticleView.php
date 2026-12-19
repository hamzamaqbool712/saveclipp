<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogArticleView extends Model
{
    use HasFactory;

    public $timestamps = false;

    protected $fillable = ['blog_article_id', 'visitor_hash', 'referrer', 'user_agent', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
