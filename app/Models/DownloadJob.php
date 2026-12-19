<?php

namespace App\Models;

use App\Services\ContentRestrictionService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DownloadJob extends Model
{
    use HasFactory;

    protected $fillable = ['user_id', 'url', 'source_platform', 'title', 'thumbnail_url', 'format', 'quality', 'format_id', 'file_size', 'status', 'error_message', 'processing_started_at', 'completed_at', 'processing_duration_ms', 'file_path', 'metadata', 'request_fingerprint', 'reuse_fingerprint', 'retry_attempts', 'retry_limit', 'progress', 'analyzing_at', 'queued_at', 'downloading_at', 'processing_at', 'cancelled_at', 'expired_at', 'file_expires_at', 'last_heartbeat_at', 'engine_provider_id', 'moderation_status', 'moderation_reason', 'moderation_notes', 'moderation_scope', 'moderation_expires_at', 'moderated_by', 'moderated_at', 'moderation_restriction_type', 'moderation_restriction_id'];

    protected function casts(): array
    {
        return ['file_size' => 'integer', 'retry_attempts' => 'integer', 'retry_limit' => 'integer', 'progress' => 'decimal:2', 'processing_started_at' => 'datetime', 'completed_at' => 'datetime', 'analyzing_at' => 'datetime', 'queued_at' => 'datetime', 'downloading_at' => 'datetime', 'processing_at' => 'datetime', 'cancelled_at' => 'datetime', 'expired_at' => 'datetime', 'file_expires_at' => 'datetime', 'last_heartbeat_at' => 'datetime', 'moderation_expires_at' => 'datetime', 'moderated_at' => 'datetime', 'metadata' => 'array'];
    }

    protected static function booted(): void
    {
        static::creating(function (DownloadJob $job): void {
            if ($job->url) {
                app(ContentRestrictionService::class)->assertAllowed($job->url, $job->metadata ?? [], true);
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isModerationBlocked(): bool
    {
        if (! in_array($this->moderation_status, ['banned', 'restricted'], true)) {
            return false;
        }

        return ! $this->moderation_expires_at || $this->moderation_expires_at->isFuture();
    }
}
