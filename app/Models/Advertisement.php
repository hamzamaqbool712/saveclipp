<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Advertisement extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'placement', 'provider', 'target_pages', 'position', 'device_visibility', 'size', 'title', 'description', 'image_url', 'display_order', 'desktop_enabled', 'tablet_enabled', 'mobile_enabled', 'code', 'is_enabled', 'starts_at', 'ends_at', 'impressions', 'clicks'];

    protected function casts(): array
    {
        return ['target_pages' => 'array', 'is_enabled' => 'boolean', 'desktop_enabled' => 'boolean', 'tablet_enabled' => 'boolean', 'mobile_enabled' => 'boolean', 'display_order' => 'integer', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function isLiveProvider(): bool
    {
        return in_array($this->provider, ['custom', 'adsense'], true);
    }
}
