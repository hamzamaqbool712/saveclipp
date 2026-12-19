<?php

namespace App\Services;

use App\Models\SiteSetting;
use Illuminate\Support\Facades\Schema;

class SiteBrandingService
{
    /**
     * @var array{name: string, logo_url: string, favicon_url: string, website_name_configured: bool, website_logo_configured: bool}|null
     */
    private ?array $cachedSettings = null;

    /**
     * @return array{name: string, logo_url: string, favicon_url: string, website_name_configured: bool, website_logo_configured: bool}
     */
    public function settings(): array
    {
        if ($this->cachedSettings !== null) {
            return $this->cachedSettings;
        }

        $fallbackName = trim((string) config('app.name', 'VidDownloader')) ?: 'VidDownloader';
        $values = Schema::hasTable('site_settings')
            ? SiteSetting::query()->whereIn('key', ['website_name', 'website_logo_url', 'favicon_url'])->pluck('value', 'key')
            : collect();

        $configuredName = trim((string) ($values->get('website_name') ?: ''));
        $configuredLogo = trim((string) ($values->get('website_logo_url') ?: ''));

        return $this->cachedSettings = [
            'name' => $configuredName ?: $fallbackName,
            'logo_url' => $configuredLogo,
            'favicon_url' => trim((string) ($values->get('favicon_url') ?: '')),
            'website_name_configured' => $configuredName !== '',
            'website_logo_configured' => $configuredLogo !== '',
        ];
    }

    public function name(): string
    {
        return $this->settings()['name'];
    }

    public function logoUrl(): ?string
    {
        return $this->settings()['logo_url'] ?: null;
    }

    public function replaceLegacyBrandName(?string $value): string
    {
        $value ??= '';
        $name = $this->name();

        return $name === 'VidDownloader' ? $value : str_replace('VidDownloader', $name, $value);
    }
}
