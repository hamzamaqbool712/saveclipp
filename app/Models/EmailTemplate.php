<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class EmailTemplate extends Model
{
    use SoftDeletes;

    protected $fillable = ['key', 'name', 'subject', 'trigger_event', 'body_html', 'default_body_html', 'required_variables', 'is_enabled', 'is_system', 'published_at', 'updated_by'];

    protected function casts(): array
    {
        return ['required_variables' => 'array', 'is_enabled' => 'boolean', 'is_system' => 'boolean', 'published_at' => 'datetime'];
    }
}
