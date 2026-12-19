<?php

namespace App\Models;

use App\Services\PlatformLogoService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class SupportedSite extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'domain', 'domain_aliases', 'website_url', 'icon', 'logo_path', 'tone', 'category', 'backend_key', 'extractor_key', 'is_enabled', 'is_verified', 'public_visible', 'is_featured', 'description', 'compatibility_note', 'sort_order', 'engine_mode', 'engine_provider_id', 'fallback_provider_id', 'fallback_enabled', 'archived_at', 'verified_at'];

    protected function casts(): array
    {
        return ['domain_aliases' => 'array', 'is_enabled' => 'boolean', 'is_verified' => 'boolean', 'public_visible' => 'boolean', 'is_featured' => 'boolean', 'fallback_enabled' => 'boolean', 'archived_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function engineProvider(): BelongsTo
    {
        return $this->belongsTo(EngineProvider::class, 'engine_provider_id');
    }

    public function fallbackProvider(): BelongsTo
    {
        return $this->belongsTo(EngineProvider::class, 'fallback_provider_id');
    }

    public function getLogoPathAttribute(?string $value): ?string
    {
        $path = trim((string) $value);

        return $path !== '' && ! Str::startsWith($path, ['/images/platforms/', 'images/platforms/'])
            ? $value
            : app(PlatformLogoService::class)->defaultFor($this);
    }

    public function matchesHost(string $host): bool
    {
        $host = strtolower(trim($host, '.'));
        $domains = array_merge([$this->domain], $this->domain_aliases ?: []);

        foreach ($domains as $domain) {
            $domain = strtolower(trim((string) $domain, '.'));
            if ($host === $domain || str_ends_with($host, '.'.$domain)) {
                return true;
            }
        }

        return $this->domain === 'youtube.com' && $host === 'youtu.be';
    }
}
