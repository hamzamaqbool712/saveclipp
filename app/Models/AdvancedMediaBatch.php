<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdvancedMediaBatch extends Model
{
    protected $fillable = ['uuid', 'user_id', 'status', 'total_items', 'completed_items', 'failed_items', 'progress', 'common_settings', 'error_message', 'started_at', 'completed_at'];

    protected function casts(): array
    {
        return ['common_settings' => 'array', 'progress' => 'decimal:2', 'started_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(AdvancedMediaBatchItem::class);
    }
}
