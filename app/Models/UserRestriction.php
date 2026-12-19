<?php

namespace App\Models;

use Database\Factories\UserRestrictionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserRestriction extends Model
{
    /** @use HasFactory<UserRestrictionFactory> */
    use HasFactory;

    protected $fillable = ['user_id', 'admin_user_id', 'type', 'reason', 'is_permanent', 'expires_at', 'notify_user', 'notes', 'lifted_at'];

    protected function casts(): array
    {
        return ['is_permanent' => 'boolean', 'notify_user' => 'boolean', 'expires_at' => 'datetime', 'lifted_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function administrator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_user_id');
    }
}
