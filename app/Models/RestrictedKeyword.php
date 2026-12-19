<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['keyword', 'match_type', 'reason', 'is_enabled', 'created_by'])]
class RestrictedKeyword extends Model
{
    protected function casts(): array
    {
        return ['is_enabled' => 'boolean'];
    }
}
