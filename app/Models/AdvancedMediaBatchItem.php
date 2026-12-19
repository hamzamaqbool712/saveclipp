<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AdvancedMediaBatchItem extends Model
{
    protected $fillable = ['advanced_media_batch_id', 'source_url', 'normalized_url', 'fingerprint', 'platform', 'title', 'thumbnail_url', 'duration', 'metadata', 'selected_format', 'selected_format_id', 'selected_quality', 'download_job_id', 'status', 'progress', 'error_message'];

    protected function casts(): array
    {
        return ['metadata' => 'array', 'progress' => 'decimal:2'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(AdvancedMediaBatch::class, 'advanced_media_batch_id');
    }

    public function downloadJob(): BelongsTo
    {
        return $this->belongsTo(DownloadJob::class);
    }
}
