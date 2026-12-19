<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailLog extends Model
{
    protected $fillable = ['recipient', 'subject', 'template_key', 'trigger_event', 'queued_at', 'sent_at', 'status', 'failure_reason', 'retry_count', 'provider_message_id', 'payload', 'metadata'];

    protected function casts(): array
    {
        return ['queued_at' => 'datetime', 'sent_at' => 'datetime', 'payload' => 'encrypted:array', 'metadata' => 'array'];
    }
}
