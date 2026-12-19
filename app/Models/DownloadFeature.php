<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class DownloadFeature extends Model
{
    use HasFactory;

    protected $table = 'download_experience_features';

    protected $fillable = ['key', 'name', 'description', 'kind', 'target_value', 'resolution_identifier', 'pixel_width', 'pixel_height', 'processing_mode', 'is_enabled', 'is_discovered', 'access_mode', 'display_label', 'quality_badge', 'badge_color', 'display_order', 'upgrade_message', 'show_lock_icon', 'show_premium_icon'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'is_discovered' => 'boolean', 'display_order' => 'integer', 'pixel_width' => 'integer', 'pixel_height' => 'integer', 'show_lock_icon' => 'boolean', 'show_premium_icon' => 'boolean'];
    }

    public function plans(): BelongsToMany
    {
        return $this->belongsToMany(Plan::class, 'download_experience_feature_plan', 'download_experience_feature_id', 'plan_id')->withPivot('is_enabled');
    }
}
