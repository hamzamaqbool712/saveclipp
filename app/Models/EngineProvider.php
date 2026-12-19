<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class EngineProvider extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'provider_type', 'base_url', 'api_key', 'api_secret', 'api_host', 'auth_method', 'request_headers', 'analysis_endpoint', 'download_endpoint', 'http_method', 'timeout_seconds', 'retry_limit', 'daily_request_limit', 'monthly_request_limit', 'estimated_cost_per_request', 'monthly_spending_limit', 'request_mapping', 'response_mapping', 'supported_platforms', 'is_enabled', 'priority', 'health_status', 'last_health_check_at'];

    protected $hidden = ['api_key', 'api_secret', 'request_headers'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'api_secret' => 'encrypted', 'request_headers' => 'encrypted:array', 'request_mapping' => 'array', 'response_mapping' => 'array', 'supported_platforms' => 'array', 'is_enabled' => 'boolean', 'estimated_cost_per_request' => 'decimal:6', 'monthly_spending_limit' => 'decimal:2', 'last_health_check_at' => 'datetime'];
    }

    public function usage(): HasMany
    {
        return $this->hasMany(EngineProviderUsage::class);
    }

    public function maskedApiKey(): string
    {
        return $this->api_key ? str_repeat('•', 12) : '';
    }
}
