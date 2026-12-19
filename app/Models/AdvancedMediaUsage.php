<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvancedMediaUsage extends Model
{
    protected $fillable = ['user_id', 'advanced_media_tool_id', 'usage_date', 'job_count', 'processed_bytes'];

    protected function casts(): array
    {
        return ['usage_date' => 'date'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(AdvancedMediaTool::class, 'advanced_media_tool_id');
    }
}
