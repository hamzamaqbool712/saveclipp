<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AdvancedMediaPreset extends Model
{
    protected $fillable = ['type', 'slug', 'name', 'value', 'icon', 'description', 'settings', 'access_mode', 'is_enabled', 'sort_order'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_enabled' => 'boolean'];
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'advanced_media_generic_preset_plan');
    }
}
