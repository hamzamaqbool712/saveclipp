<?php

namespace App\Services;

use App\Models\DownloadFeature;

class ResolutionLabelService
{
    /** @var array<int, string> */
    private const KNOWN_BADGES = [
        1440 => '2K',
        2160 => '4K',
        2880 => '5K',
        3240 => '6K',
        3780 => '7K',
        4320 => '8K',
        4860 => '9K',
        5400 => '10K',
        6480 => '12K',
        7560 => '14K',
        8640 => '16K',
        9720 => '18K',
        10800 => '20K',
        12960 => '24K',
        17280 => '32K',
    ];

    public function badgeForHeight(?int $height): ?string
    {
        if (! $height || $height < 720) {
            return null;
        }

        if ($height < 1080) {
            return 'HD';
        }

        if ($height < 1440) {
            return 'FHD';
        }

        if (isset(self::KNOWN_BADGES[$height])) {
            return self::KNOWN_BADGES[$height];
        }

        return max(2, (int) round($height / 540)).'K';
    }

    public function labelFor(?int $height, ?int $width = null): string
    {
        if ($height && $height > 0) {
            return $height.'p';
        }

        if ($width && $width > 0) {
            return $width.'px';
        }

        return 'Source quality';
    }

    public function identifierFor(?int $height, ?int $width = null): ?string
    {
        if (! $height || $height < 1) {
            return $width && $width > 0 ? $width.'w' : null;
        }

        return $height.'p';
    }

    /** @return array{width: int, height: int} */
    public function defaultDimensions(int $height): array
    {
        $widths = [
            144 => 256,
            240 => 426,
            360 => 640,
            480 => 854,
        ];

        return ['width' => $widths[$height] ?? (int) round($height * 16 / 9), 'height' => $height];
    }

    public function featureBadge(DownloadFeature $feature): ?string
    {
        if (isset($feature->quality_badge) && trim((string) $feature->quality_badge) !== '') {
            return trim((string) $feature->quality_badge);
        }

        return $this->badgeForHeight((int) $feature->pixel_height);
    }
}
