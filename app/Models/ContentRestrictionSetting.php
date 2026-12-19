<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContentRestrictionSetting extends Model
{
    protected $fillable = ['enabled', 'block_adult', 'block_explicit', 'block_age_restricted', 'block_private', 'block_prohibited_websites', 'block_prohibited_urls', 'block_unsupported', 'block_keywords', 'block_drm', 'block_live_streams', 'block_playlists', 'activity_period_days', 'unclassifiable_policy', 'moderation_provider'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'block_adult' => 'boolean', 'block_explicit' => 'boolean', 'block_age_restricted' => 'boolean', 'block_private' => 'boolean', 'block_prohibited_websites' => 'boolean', 'block_prohibited_urls' => 'boolean', 'block_unsupported' => 'boolean', 'block_keywords' => 'boolean', 'block_drm' => 'boolean', 'block_live_streams' => 'boolean', 'block_playlists' => 'boolean'];
    }
}
