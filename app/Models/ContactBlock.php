<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ContactBlock extends Model
{
    protected $fillable = ['type', 'value', 'is_active', 'created_by'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
