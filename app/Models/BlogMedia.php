<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BlogMedia extends Model
{
    use HasFactory;

    protected $fillable = ['disk', 'path', 'original_name', 'mime_type', 'size', 'alt_text', 'title', 'caption', 'attribution', 'uploaded_by'];
}
