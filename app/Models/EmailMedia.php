<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailMedia extends Model
{
    protected $fillable = ['filename', 'path', 'url', 'alt_text', 'mime_type', 'size', 'uploaded_by'];
}
