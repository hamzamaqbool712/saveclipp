<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdvancedMediaTool extends Model
{
    protected $fillable = ['slug', 'name', 'category', 'icon', 'description', 'operation', 'access_mode', 'settings_schema', 'allowed_formats', 'config', 'help_text', 'is_enabled', 'show_on_landing', 'show_in_download_card', 'sort_order', 'max_file_size', 'max_duration_seconds'];

    protected function casts(): array
    {
        return ['settings_schema' => 'array', 'allowed_formats' => 'array', 'config' => 'array', 'is_enabled' => 'boolean', 'show_on_landing' => 'boolean', 'show_in_download_card' => 'boolean'];
    }

    public function getIconAttribute(?string $value): string
    {
        if ($value === 'frames') {
            return 'film';
        }

        $registry = ['scissors', 'file-down', 'smartphone', 'layers-3', 'repeat-2', 'audio-lines', 'music-2', 'maximize-2', 'crop', 'rotate-cw', 'gauge', 'volume-2', 'sliders-horizontal', 'film', 'sparkles', 'image', 'captions', 'volume-x', 'info', 'wand-sparkles'];

        return in_array($value, $registry, true) ? (string) $value : 'wand-sparkles';
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'advanced_media_tool_plan');
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(AdvancedMediaJob::class);
    }

    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
