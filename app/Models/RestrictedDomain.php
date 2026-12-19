<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'domain', 'reason', 'category', 'include_subdomains', 'permanent', 'expires_at', 'notes', 'is_enabled', 'created_by'])]
class RestrictedDomain extends Model
{
    protected function casts(): array
    {
        return ['include_subdomains' => 'boolean', 'permanent' => 'boolean', 'is_enabled' => 'boolean', 'expires_at' => 'datetime'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
