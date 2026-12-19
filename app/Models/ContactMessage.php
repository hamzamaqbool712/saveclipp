<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactMessage extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'email', 'subject', 'message', 'status', 'read_at', 'resolved_at', 'reference',
        'email_verified_at', 'fingerprint', 'ip_address', 'user_agent', 'security_flags', 'spam_score',
        'priority', 'is_starred', 'assigned_to', 'archived_at', 'trashed_at', 'spam_at', 'thread_message_id',
        'thread_references',
    ];

    protected function casts(): array
    {
        return [
            'read_at' => 'datetime', 'resolved_at' => 'datetime', 'email_verified_at' => 'datetime',
            'archived_at' => 'datetime', 'trashed_at' => 'datetime', 'spam_at' => 'datetime',
            'security_flags' => 'array', 'is_starred' => 'boolean',
        ];
    }

    public function replies(): HasMany
    {
        return $this->hasMany(ContactReply::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }
}
