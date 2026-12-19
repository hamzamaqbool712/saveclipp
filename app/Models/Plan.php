<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'icon', 'slug', 'description', 'monthly_price', 'annual_price', 'currency', 'stripe_monthly_price_id', 'stripe_annual_price_id', 'is_free', 'premium_eligible', 'download_limit', 'max_video_duration', 'max_file_size', 'concurrent_downloads', 'batch_download_limit', 'preview_duration', 'file_retention_minutes', 'processing_priority', 'max_quality', 'formats', 'allow_upscaling', 'processing_timeout_seconds', 'processing_memory_limit_mb', 'processing_cpu_limit_percent', 'queue_concurrency', 'ad_free', 'priority_processing', 'bulk_downloads', 'team_access', 'max_team_members', 'is_active', 'archived_at', 'is_featured', 'sort_order', 'include_lower_package_features'];

    protected function casts(): array
    {
        return ['monthly_price' => 'decimal:2', 'annual_price' => 'decimal:2', 'formats' => 'array', 'is_free' => 'boolean', 'premium_eligible' => 'boolean', 'allow_upscaling' => 'boolean', 'ad_free' => 'boolean', 'priority_processing' => 'boolean', 'bulk_downloads' => 'boolean', 'team_access' => 'boolean', 'is_active' => 'boolean', 'archived_at' => 'datetime', 'is_featured' => 'boolean', 'include_lower_package_features' => 'boolean'];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function downloadFeatures(): BelongsToMany
    {
        return $this->belongsToMany(DownloadFeature::class, 'download_experience_feature_plan', 'plan_id', 'download_experience_feature_id')->withPivot('is_enabled');
    }
}
