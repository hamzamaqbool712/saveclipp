<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DownloadPerformanceEvent extends Model
{
    protected $fillable = ['download_job_id', 'user_id', 'event_type', 'response_time_ms', 'bytes', 'metadata'];

    protected function casts(): array
    {
        return ['download_job_id' => 'integer', 'user_id' => 'integer', 'response_time_ms' => 'integer', 'bytes' => 'integer', 'metadata' => 'array'];
    }
}
