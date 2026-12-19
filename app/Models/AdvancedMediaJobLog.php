<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvancedMediaJobLog extends Model
{
    protected $fillable = ['advanced_media_job_id', 'level', 'stage', 'message', 'context'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public function job(): BelongsTo
    {
        return $this->belongsTo(AdvancedMediaJob::class, 'advanced_media_job_id');
    }
}
