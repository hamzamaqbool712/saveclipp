<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['user_id', 'rating', 'comment', 'submission_key', 'ip_hash', 'is_published', 'moderation_status', 'moderated_at', 'moderated_by'])]
class UserRating extends Model
{
    protected function casts(): array
    {
        return ['rating' => 'integer', 'is_published' => 'boolean', 'moderated_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
