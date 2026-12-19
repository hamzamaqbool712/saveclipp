<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EngineProviderUsage extends Model
{
    use HasFactory;

    protected $table = 'engine_provider_usage';

    protected $fillable = ['engine_provider_id', 'operation', 'status', 'response_time_ms', 'estimated_cost', 'error_code'];

    protected function casts(): array
    {
        return ['estimated_cost' => 'decimal:6'];
    }

    public function provider(): BelongsTo
    {
        return $this->belongsTo(EngineProvider::class, 'engine_provider_id');
    }
}
