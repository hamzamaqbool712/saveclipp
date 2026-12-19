<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class AdvancedMediaDevicePreset extends Model
{
    protected $fillable = ['slug', 'name', 'icon', 'description', 'settings', 'is_enabled', 'sort_order'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'is_enabled' => 'boolean'];
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'advanced_media_preset_plan');
    }
}
