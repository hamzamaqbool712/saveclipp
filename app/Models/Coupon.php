<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    use HasFactory;

    protected $fillable = ['code', 'discount_type', 'discount_value', 'is_active', 'max_redemptions', 'redemptions', 'starts_at', 'ends_at'];

    protected function casts(): array
    {
        return ['discount_value' => 'decimal:2', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
