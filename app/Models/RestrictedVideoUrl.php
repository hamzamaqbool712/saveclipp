<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['url', 'normalized_url', 'scope', 'source_platform', 'video_identifier', 'creator_identifier', 'reason', 'is_enabled', 'restriction_expires_at', 'created_by'])]
class RestrictedVideoUrl extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'restriction_expires_at' => 'datetime'];
    }
}
