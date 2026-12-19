<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FooterSection extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'is_enabled', 'sort_order'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(FooterLink::class);
    }
}
