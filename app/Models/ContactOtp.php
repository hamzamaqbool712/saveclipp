<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactOtp extends Model
{
    protected $fillable = ['email', 'session_id', 'code_hash', 'payload', 'ip_address', 'expires_at', 'last_sent_at', 'verified_at', 'attempts'];

    protected $hidden = ['code_hash', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'encrypted:array', 'expires_at' => 'datetime', 'last_sent_at' => 'datetime', 'verified_at' => 'datetime'];
    }
}
