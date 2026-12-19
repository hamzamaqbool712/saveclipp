<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdvancedMediaJob extends Model
{
    protected $fillable = ['uuid', 'user_id', 'advanced_media_tool_id', 'status', 'progress', 'progress_metadata', 'stage', 'original_filename', 'input_path', 'output_path', 'input_format', 'output_format', 'file_size', 'duration_seconds', 'settings', 'input_metadata', 'output_metadata', 'error_message', 'error_code', 'started_at', 'completed_at', 'cancelled_at', 'expires_at'];

    protected function casts(): array
    {
        return ['progress' => 'decimal:2', 'progress_metadata' => 'array', 'settings' => 'array', 'input_metadata' => 'array', 'output_metadata' => 'array', 'started_at' => 'datetime', 'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'expires_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function tool(): BelongsTo
    {
        return $this->belongsTo(AdvancedMediaTool::class, 'advanced_media_tool_id');
    }

    public function logs(): HasMany
    {
        return $this->hasMany(AdvancedMediaJobLog::class);
    }
}
