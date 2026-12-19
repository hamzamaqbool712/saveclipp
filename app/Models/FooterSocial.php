<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FooterSocial extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'icon', 'url', 'open_in_new_tab', 'is_enabled', 'sort_order'];

    protected function casts(): array
    {
        return ['open_in_new_tab' => 'boolean', 'is_enabled' => 'boolean'];
    }
}
