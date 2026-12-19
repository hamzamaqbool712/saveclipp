<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WebsiteAnalytic extends Model
{
    public $timestamps = false;

    protected $fillable = ['occurred_at', 'visitor_hash', 'country_code', 'path', 'user_agent'];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime'];
    }
}
