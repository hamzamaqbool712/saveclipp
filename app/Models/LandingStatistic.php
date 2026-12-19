<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['stat_key', 'title', 'description', 'real_time_metric', 'icon', 'icon_color', 'card_background', 'card_text_color', 'manual_value', 'prefix', 'suffix', 'decimal_precision', 'source_override', 'is_enabled', 'animate', 'sort_order', 'updated_by'])]
class LandingStatistic extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'animate' => 'boolean', 'decimal_precision' => 'integer'];
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
